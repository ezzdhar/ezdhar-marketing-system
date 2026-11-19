<?php

namespace App\Livewire\Designs;

use App\Enums\DesignStatus as S;
use App\Models\Client;
use App\Models\Design;
use App\Services\DesignWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The designs bank.
 *  Designer: upload designs for their brands (not tied to a day), fix the ones sent back.
 *  Lead:     approve or request edits (reason required), one after another.
 *  Admin:    see the approved designs of their brands that are ready to use in a creative.
 */
class Index extends Component
{
    /** Tabs per role, in display order. */
    private const TABS = [
        'designer' => ['contents' => 'كونتنت مستنيك', 'needs_edits' => 'محتاج تعديل', 'awaiting' => 'مستني الموافقة', 'available' => 'جاهز', 'used' => 'اتستخدم'],
        'lead' => ['awaiting' => 'مستني موافقتك', 'needs_edits' => 'رجع للتعديل', 'available' => 'جاهز', 'used' => 'اتستخدم'],
        'admin' => ['available' => 'جاهز للاستخدام', 'used' => 'اتستخدم'],
    ];

    #[Url]
    public string $tab = '';

    #[Url(as: 'client')]
    public int|string $clientFilter = '';

    // Detail / review modal
    public bool $showItem = false;

    #[Locked]
    public ?int $openId = null;

    #[Locked]
    public ?int $seenVersion = null;

    public bool $rejecting = false;

    public string $reason = '';

    // Designer's form
    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public int|string $formClient = '';

    /** The content this design is made for, when uploading from "content waiting for you". */
    #[Locked]
    public ?int $contentId = null;

    public string $title = '';

    public string $link = '';

    public string $notes = '';

    public bool $confirmDelete = false;

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->isLead() || $user->isAdmin() || $user->isDesigner()), 403);
    }

    public function mount(): void
    {
        $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : '';
        $this->tab = array_key_exists($this->tab, $this->tabs()) ? $this->tab : $this->defaultTab();

        // Links from notifications open the design straight away.
        if ($id = (int) request()->query('design')) {
            $this->open($id);
        }
    }

    /** Which of the user's roles this page is shown for (someone who is Admin and Designer can switch). */
    #[Url(as: 'as')]
    public string $viewAs = '';

    /** @return array<string, string> role key => label, for the user's roles that use this page */
    public function views(): array
    {
        $user = auth()->user();

        return array_filter([
            'lead' => $user->isLead() ? 'Team Leader' : null,
            'designer' => $user->isDesigner() ? 'ديزاينر' : null,
            'admin' => $user->isAdmin() ? 'أدمن' : null,
        ]);
    }

    public function setView(string $view): void
    {
        if (array_key_exists($view, $this->views())) {
            $this->viewAs = $view;
            $this->tab = $this->defaultTab();
            $this->clientFilter = '';
            unset($this->items, $this->counts, $this->clientOptions, $this->brands);
        }
    }

    private function roleKey(): string
    {
        $views = $this->views();

        return array_key_exists($this->viewAs, $views) ? $this->viewAs : array_key_first($views);
    }

    /** @return array<string, string> */
    public function tabs(): array
    {
        return self::TABS[$this->roleKey()];
    }

    private function defaultTab(): string
    {
        $tabs = array_keys($this->tabs());

        // A Designer starts on what to fix, then on content waiting for them, then on what is waiting.
        if ($this->roleKey() === 'designer') {
            $counts = $this->counts();

            return $counts['needs_edits'] > 0 ? 'needs_edits' : ($counts['contents'] > 0 ? 'contents' : 'awaiting');
        }

        return $tabs[0];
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

    /** Lead: every design. Admin: their brands' approved designs. Designer: their own uploads. */
    private function scoped(): Builder
    {
        $user = auth()->user();

        return Design::query()
            ->whereHas('client', fn ($q) => $this->clientsHere($q))
            ->when($this->roleKey() === 'designer', fn ($q) => $q->where('designer_id', $user->id))
            ->when($this->roleKey() === 'admin', fn ($q) => $q->where('status', S::Approved->value))
            ->when($this->clientFilter !== '', fn ($q) => $q->where('client_id', (int) $this->clientFilter));
    }

    /** The clients this page covers for the user's role here (Lead: all). */
    private function clientsHere(Builder $query): Builder
    {
        $user = auth()->user();

        return match ($this->roleKey()) {
            'lead' => $query->visibleTo($user),
            'designer' => $query->assignedTo($user, \App\Enums\Role::Designer),
            default => $query->assignedTo($user, \App\Enums\Role::Admin),
        };
    }

    /** Approved content of the Designer's brands and type: free to take, or already taken by them, without a design yet. */
    private function contentsForMe(): Builder
    {
        $user = auth()->user();

        return \App\Models\Content::query()
            ->where('status', \App\Enums\ContentStatus::Approved->value)
            ->where('type', ($user->specialty ?? \App\Enums\Specialty::Graphic)->value)
            ->whereHas('client', fn ($q) => $q->assignedTo($user, \App\Enums\Role::Designer))
            ->where(fn ($q) => $q->whereNull('designer_id')->orWhere('designer_id', $user->id))
            ->whereDoesntHave('design')
            ->when($this->clientFilter !== '', fn ($q) => $q->where('client_id', (int) $this->clientFilter));
    }

    private function forTab(string $tab): Builder
    {
        if ($tab === 'contents') {
            return $this->contentsForMe()->orderByRaw('designer_id is null')->orderBy('approved_at');
        }

        return match ($tab) {
            'awaiting' => $this->scoped()->where('status', S::AwaitingApproval->value)->orderBy('submitted_at')->orderBy('id'),
            'needs_edits' => $this->scoped()->where('status', S::NeedsEdits->value)->latest('updated_at'),
            'available' => $this->scoped()->available()->latest('approved_at')->latest('id'),
            'used' => $this->scoped()->used()->latest('updated_at')->latest('id'),
        };
    }

    #[Computed]
    public function items(): Collection
    {
        if ($this->tab === 'contents') {
            return $this->forTab('contents')->with(['client:id,name', 'writer:id,name'])->limit(200)->get();
        }

        return $this->forTab($this->tab)
            ->with(['client:id,name', 'designer:id,name,specialty', 'content:id,title', 'creative:id,design_id,client_id,date,title,status'])
            ->limit(200)->get();
    }

    /** @return array<string, int> */
    #[Computed]
    public function counts(): array
    {
        return collect($this->tabs())->map(fn ($label, $tab) => $this->forTab($tab)->count())->all();
    }

    /** @return Collection<int, string> id => name of the brands this user works on here */
    #[Computed]
    public function clientOptions(): Collection
    {
        return $this->clientsHere(Client::query())->whereNull('archived_at')->orderBy('name')->pluck('name', 'id');
    }

    /** Designer: their brands with the file links (brief, strategy, branding). */
    #[Computed]
    public function brands(): Collection
    {
        return $this->roleKey() === 'designer'
            ? $this->clientsHere(Client::query())->orderBy('name')->get(['id', 'name', 'field', ...array_keys(Client::LINKS)])
            : collect();
    }

    // ---- One design --------------------------------------------------------

    #[Computed]
    public function opened(): ?Design
    {
        return $this->openId
            ? $this->scoped()->with(['client', 'designer:id,name,specialty', 'content.writer:id,name', 'creative', 'events.user:id,name'])->find($this->openId)
            : null;
    }

    public function open(int $id): void
    {
        $design = $this->scoped()->find($id);
        if (! $design) {
            $this->dispatch('toast', message: 'الديزاين ده مش موجود أو مش متاح ليك.', type: 'error');

            return;
        }

        // A Designer opening a design sent back for edits goes straight to the form.
        if (app(DesignWorkflow::class)->canEdit(auth()->user(), $design) && $design->status === S::NeedsEdits) {
            $this->edit($design->id);

            return;
        }

        $this->resetValidation();
        $this->reset('rejecting', 'reason');
        $this->openId = $design->id;
        $this->seenVersion = app(DesignWorkflow::class)->version($design);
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

    public function approve(DesignWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead() && $this->opened, 403);
        $design = $workflow->approve($this->opened, auth()->user(), $this->seenVersion);
        $this->afterReview($design, 'اتوافق عليه وبقى متاح للأدمنز');
    }

    public function reject(DesignWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead() && $this->opened, 403);
        $this->validate(
            ['reason' => ['required', 'string', 'max:2000']],
            ['reason.required' => 'اكتب سبب طلب التعديل، عشان الديزاينر يعرف يعدّل إيه.'],
            ['reason' => 'السبب'],
        );
        $design = $workflow->reject($this->opened, auth()->user(), $this->reason, $this->seenVersion);
        $this->afterReview($design, 'اتبعت طلب التعديل للديزاينر');
    }

    /** Open the next design waiting, so the Lead can go through them in one go. */
    private function afterReview(Design $design, string $message): void
    {
        unset($this->items, $this->counts);
        $next = $this->forTab('awaiting')->whereKeyNot($design->id)->first();
        if ($next) {
            $this->open($next->id);
            $this->dispatch('toast', message: $message.'. ده اللي بعده.');

            return;
        }

        $this->closeItem();
        $this->dispatch('toast', message: $message.'. خلّصت كل الديزاينات اللي مستنياك 🎉');
    }

    // ---- Designer's form ---------------------------------------------------

    public function create(): void
    {
        abort_unless(auth()->user()->isDesigner(), 403);
        $this->resetValidation();
        $this->reset('editingId', 'title', 'link', 'notes', 'confirmDelete', 'contentId');
        $this->formClient = $this->clientFilter !== '' ? $this->clientFilter : ($this->clientOptions->count() === 1 ? $this->clientOptions->keys()->first() : '');
        $this->showForm = true;
    }

    // ---- Content waiting for a design -------------------------------------------

    public function claimContent(int $id, \App\Services\ContentWorkflow $workflow): void
    {
        $content = $this->contentsForMe()->findOrFail($id);
        $workflow->claim($content, auth()->user());
        unset($this->items);
        $this->dispatch('toast', message: 'تمام، الكونتنت ده بقى عليك');
    }

    public function unclaimContent(int $id, \App\Services\ContentWorkflow $workflow): void
    {
        $content = $this->contentsForMe()->findOrFail($id);
        $workflow->unclaim($content, auth()->user());
        unset($this->items);
        $this->dispatch('toast', message: 'سبته، وبقى متاح لباقي الديزاينرز');
    }

    /** Upload the design for a content (takes it if nobody did yet). */
    public function designFor(int $id): void
    {
        $content = $this->contentsForMe()->findOrFail($id);
        $this->create();
        $this->contentId = $content->id;
        $this->formClient = $content->client_id;
        $this->title = $content->title;
        unset($this->formContent);
    }

    #[Computed]
    public function formContent(): ?\App\Models\Content
    {
        return $this->contentId ? \App\Models\Content::with('client:id,name')->find($this->contentId) : null;
    }

    public function edit(int $id): void
    {
        $design = $this->scoped()->findOrFail($id);
        abort_unless(app(DesignWorkflow::class)->canEdit(auth()->user(), $design), 403);

        $this->resetValidation();
        $this->reset('confirmDelete');
        $this->showItem = false;
        $this->editingId = $design->id;
        $this->contentId = $design->content_id;
        unset($this->formContent);
        $this->formClient = $design->client_id;
        $this->title = $design->title;
        $this->link = $design->link;
        $this->notes = (string) $design->notes;
        unset($this->editing);
        $this->showForm = true;
    }

    #[Computed]
    public function editing(): ?Design
    {
        return $this->editingId ? $this->scoped()->with('events.user:id,name')->find($this->editingId) : null;
    }

    public function save(DesignWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isDesigner(), 403);
        $this->validate([
            'formClient' => ($this->editingId || $this->contentId) ? ['nullable'] : ['required', 'integer', 'in:'.$this->clientOptions->keys()->implode(',')],
            'title' => ['required', 'string', 'max:150'],
            'link' => ['required', 'url:https,http', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['formClient.required' => 'اختار البراند.', 'formClient.in' => 'اختار براند من البراندات اللي عليك.'], [
            'formClient' => 'البراند', 'title' => 'العنوان', 'link' => 'اللينك', 'notes' => 'الملاحظات',
        ]);

        $data = $this->only('title', 'link', 'notes');
        $user = auth()->user();

        if ($this->editingId) {
            $before = $this->editing->status;
            $design = $workflow->update($this->editing, $user, $data);
            $message = $before === S::NeedsEdits ? 'اتعدّل واتبعت للموافقة تاني' : 'اتحفظ';
        } else {
            $content = $this->contentId ? $this->contentsForMe()->findOrFail($this->contentId) : null;
            $design = $workflow->create($content ? $content->client : Client::findOrFail((int) $this->formClient), $user, $data, $content);
            $message = $content ? 'اترفع، والكونتنت والديزاين اتبعتوا للـ Team Leader مع بعض' : 'اترفع واتبعت للـ Team Leader';
        }

        $this->showForm = false;
        unset($this->items, $this->counts);
        if (in_array($this->tab, ['contents', 'needs_edits', 'available', 'used'], true) && $design->status === S::AwaitingApproval && $this->counts['needs_edits'] === 0) {
            $this->tab = 'awaiting';
        }
        $this->dispatch('toast', message: $message);
    }

    public function delete(DesignWorkflow $workflow): void
    {
        abort_unless($this->editing, 404);
        $workflow->delete($this->editing, auth()->user());
        $this->showForm = false;
        $this->editingId = null;
        unset($this->items, $this->counts);
        $this->dispatch('toast', message: 'اتمسح الديزاين');
    }

    public function render()
    {
        $role = $this->roleKey();

        return view('livewire.designs.index', [
            'role' => $role,
            'workflow' => app(DesignWorkflow::class),
        ])->layout('layouts.app')->title('الديزاينات');
    }
}
