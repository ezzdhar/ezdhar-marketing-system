<?php

namespace App\Livewire\Contents;

use App\Enums\ContentStatus as S;
use App\Enums\Role;
use App\Enums\Specialty;
use App\Models\Client;
use App\Models\Content;
use App\Services\ContentWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Written content.
 *  Content Creator: write the text of a post for a brand and say whether it needs a graphic
 *                   or a video; fix what the Lead sends back; follow it through design.
 *  Lead:            approve (it goes to the brand's Designers of that type) or ask for edits.
 */
class Index extends Component
{
    private const TABS = [
        'writer' => ['needs_edits' => 'محتاج تعديل', 'awaiting' => 'مستني الموافقة', 'design' => 'في الديزاين', 'done' => 'جاهز للأدمن'],
        'lead' => ['awaiting' => 'مستني موافقتك', 'needs_edits' => 'رجع للتعديل', 'design' => 'في الديزاين', 'done' => 'جاهز للأدمن'],
    ];

    #[Url]
    public string $tab = '';

    #[Url(as: 'client')]
    public int|string $clientFilter = '';

    // Details / review
    public bool $showItem = false;

    #[Locked]
    public ?int $openId = null;

    #[Locked]
    public ?int $seenVersion = null;

    public bool $rejecting = false;

    public string $reason = '';

    // Writer's form
    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public int|string $formClient = '';

    public string $title = '';

    public string $type = 'graphic';

    public string $body = '';

    public string $notes = '';

    public bool $confirmDelete = false;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole(Role::Lead, Role::ContentCreator), 403);
    }

    public function mount(): void
    {
        $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : '';
        $this->tab = array_key_exists($this->tab, $this->tabs()) ? $this->tab : $this->defaultTab();

        if ($id = (int) request()->query('content')) {
            $this->open($id);
        }
    }

    private function roleKey(): string
    {
        return auth()->user()->isLead() ? 'lead' : 'writer';
    }

    /** @return array<string, string> */
    public function tabs(): array
    {
        return self::TABS[$this->roleKey()];
    }

    private function defaultTab(): string
    {
        return $this->roleKey() === 'writer' && $this->counts()['needs_edits'] === 0 ? 'awaiting' : array_key_first($this->tabs());
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, $this->tabs()) ? $tab : array_key_first($this->tabs());
        unset($this->items);
    }

    public function updatedClientFilter(): void
    {
        $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : '';
        unset($this->items, $this->counts);
    }

    private function clientsHere(Builder $query): Builder
    {
        $user = auth()->user();

        return $user->isLead() ? $query->visibleTo($user) : $query->assignedTo($user, Role::ContentCreator);
    }

    private function scoped(): Builder
    {
        $user = auth()->user();

        return Content::query()
            ->whereHas('client', fn ($q) => $this->clientsHere($q))
            ->when(! $user->isLead(), fn ($q) => $q->where('writer_id', $user->id))
            ->when($this->clientFilter !== '', fn ($q) => $q->where('client_id', (int) $this->clientFilter));
    }

    private function forTab(string $tab): Builder
    {
        $approvedDesign = fn ($q) => $q->where('status', \App\Enums\DesignStatus::Approved->value);

        return match ($tab) {
            'awaiting' => $this->scoped()->where('status', S::AwaitingApproval->value)->orderBy('submitted_at')->orderBy('id'),
            'needs_edits' => $this->scoped()->where('status', S::NeedsEdits->value)->latest('updated_at'),
            'design' => $this->scoped()->where('status', S::Approved->value)->whereDoesntHave('design', $approvedDesign)->latest('approved_at'),
            'done' => $this->scoped()->where('status', S::Approved->value)->whereHas('design', $approvedDesign)->latest('updated_at'),
        };
    }

    #[Computed]
    public function items(): Collection
    {
        return $this->forTab($this->tab)
            ->with(['client:id,name', 'writer:id,name', 'designer:id,name', 'design:id,content_id,status'])
            ->limit(200)->get();
    }

    /** @return array<string, int> */
    #[Computed]
    public function counts(): array
    {
        return collect($this->tabs())->map(fn ($label, $tab) => $this->forTab($tab)->count())->all();
    }

    #[Computed]
    public function clientOptions(): Collection
    {
        return $this->clientsHere(Client::query())->whereNull('archived_at')->orderBy('name')->pluck('name', 'id');
    }

    // ---- One content -------------------------------------------------------

    #[Computed]
    public function opened(): ?Content
    {
        return $this->openId
            ? $this->scoped()->with(['client', 'writer:id,name', 'designer:id,name', 'design', 'events.user:id,name'])->find($this->openId)
            : null;
    }

    public function open(int $id): void
    {
        $content = $this->scoped()->find($id);
        if (! $content) {
            $this->dispatch('toast', message: 'الكونتنت ده مش موجود أو مش متاح ليك.', type: 'error');

            return;
        }

        if ($content->status === S::NeedsEdits && app(ContentWorkflow::class)->canEdit(auth()->user(), $content)) {
            $this->edit($content->id);

            return;
        }

        $this->resetValidation();
        $this->reset('rejecting', 'reason');
        $this->openId = $content->id;
        $this->seenVersion = app(ContentWorkflow::class)->version($content);
        unset($this->opened);
        $this->showItem = true;
    }

    public function closeItem(): void
    {
        $this->showItem = false;
        $this->openId = null;
    }

    public function canReview(): bool
    {
        return auth()->user()->isLead() && $this->opened?->status === S::AwaitingApproval;
    }

    public function approve(ContentWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead() && $this->opened, 403);
        $content = $workflow->approve($this->opened, auth()->user(), $this->seenVersion);
        $this->afterReview($content, 'اتوافق عليه وراح للديزاينرز');
    }

    public function reject(ContentWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead() && $this->opened, 403);
        $this->validate(
            ['reason' => ['required', 'string', 'max:2000']],
            ['reason.required' => 'اكتب سبب طلب التعديل، عشان الكونتنت كرييتور يعرف يعدّل إيه.'],
            ['reason' => 'السبب'],
        );
        $content = $workflow->reject($this->opened, auth()->user(), $this->reason, $this->seenVersion);
        $this->afterReview($content, 'اتبعت طلب التعديل للكونتنت كرييتور');
    }

    private function afterReview(Content $content, string $message): void
    {
        unset($this->items, $this->counts);
        $next = $this->forTab('awaiting')->whereKeyNot($content->id)->first();
        if ($next) {
            $this->open($next->id);
            $this->dispatch('toast', message: $message.'. ده اللي بعده.');

            return;
        }

        $this->closeItem();
        $this->dispatch('toast', message: $message.'. خلّصت كل الكونتنت اللي مستنيك 🎉');
    }

    // ---- Writer's form ---------------------------------------------------------

    public function create(): void
    {
        abort_unless(auth()->user()->isContentCreator(), 403);
        $this->resetValidation();
        $this->reset('editingId', 'title', 'body', 'notes', 'confirmDelete');
        $this->type = Specialty::Graphic->value;
        $this->formClient = $this->clientFilter !== '' ? $this->clientFilter : ($this->clientOptions->count() === 1 ? $this->clientOptions->keys()->first() : '');
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $content = $this->scoped()->findOrFail($id);
        abort_unless(app(ContentWorkflow::class)->canEdit(auth()->user(), $content), 403);

        $this->resetValidation();
        $this->reset('confirmDelete');
        $this->showItem = false;
        $this->editingId = $content->id;
        $this->formClient = $content->client_id;
        $this->title = $content->title;
        $this->type = $content->type->value;
        $this->body = $content->body;
        $this->notes = (string) $content->notes;
        unset($this->editing);
        $this->showForm = true;
    }

    #[Computed]
    public function editing(): ?Content
    {
        return $this->editingId ? $this->scoped()->with(['client', 'events.user:id,name'])->find($this->editingId) : null;
    }

    public function save(ContentWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isContentCreator(), 403);
        $this->validate([
            'formClient' => $this->editingId ? ['nullable'] : ['required', 'integer', 'in:'.$this->clientOptions->keys()->implode(',')],
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:graphic,video'],
            'body' => ['required', 'string', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['formClient.required' => 'اختار البراند.', 'formClient.in' => 'اختار براند من البراندات اللي عليك.'], [
            'formClient' => 'البراند', 'title' => 'العنوان', 'type' => 'النوع', 'body' => 'الكونتنت', 'notes' => 'الملاحظات',
        ]);

        $data = $this->only('title', 'type', 'body', 'notes');
        if ($this->editingId) {
            $before = $this->editing->status;
            $workflow->update($this->editing, auth()->user(), $data);
            $message = $before === S::NeedsEdits ? 'اتعدّل واتبعت للموافقة تاني' : 'اتحفظ';
        } else {
            $workflow->create(Client::findOrFail((int) $this->formClient), auth()->user(), $data);
            $message = 'اتبعت للـ Team Leader';
        }

        $this->showForm = false;
        unset($this->items, $this->counts);
        if ($this->counts['needs_edits'] === 0) {
            $this->tab = 'awaiting';
        }
        $this->dispatch('toast', message: $message);
    }

    public function delete(ContentWorkflow $workflow): void
    {
        abort_unless($this->editing, 404);
        $workflow->delete($this->editing, auth()->user());
        $this->showForm = false;
        $this->editingId = null;
        unset($this->items, $this->counts);
        $this->dispatch('toast', message: 'اتمسح الكونتنت');
    }

    public function render()
    {
        return view('livewire.contents.index', [
            'role' => $this->roleKey(),
            'workflow' => app(ContentWorkflow::class),
        ])->layout('layouts.app')->title('الكونتنت');
    }
}
