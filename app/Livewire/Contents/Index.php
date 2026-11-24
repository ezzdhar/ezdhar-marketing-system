<?php

namespace App\Livewire\Contents;

use App\Enums\ContentStatus as S;
use App\Enums\Role;
use App\Enums\Specialty;
use App\Models\Client;
use App\Models\Content;
use App\Models\Slot;
use App\Services\ContentWorkflow;
use App\Services\MonthBoard;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Content.
 *  Content Creator: the brand's month calendar. Write the post of each plan day, add extra
 *                   days (occasions / ads), answer the Lead's requests and fix what comes back.
 *  Lead:            review lists: approve and pick the Designer, or ask for edits.
 */
class Index extends Component
{
    private const LEAD_TABS = [
        'awaiting' => 'مستني موافقتك',
        'requested' => 'طلبات لسه ما اتكتبتش',
        'needs_edits' => 'رجع للتعديل',
        'design' => 'في الديزاين',
        'done' => 'خلص',
    ];

    #[Url]
    public string $tab = '';

    /** Lead: list filter. Writer: the brand whose calendar is open. */
    #[Url(as: 'client')]
    public int|string $clientFilter = '';

    #[Url]
    public string $month = '';

    // Details / review
    public bool $showItem = false;

    #[Locked]
    public ?int $openId = null;

    #[Locked]
    public ?int $seenVersion = null;

    public bool $rejecting = false;

    public string $reason = '';

    public int|string $designerId = '';

    // Writer's form
    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $slotId = null;

    public string $date = '';

    public string $title = '';

    public string $type = 'graphic';

    public string $body = '';

    public string $tov = '';

    /** @var list<string> */
    public array $references = [];

    public string $notes = '';

    public bool $confirmDelete = false;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole(Role::Lead, Role::ContentCreator), 403);
    }

    public function mount(): void
    {
        if ($this->isLead()) {
            $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : '';
            $this->tab = array_key_exists($this->tab, self::LEAD_TABS) ? $this->tab : 'awaiting';
        } else {
            $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : ($this->clientOptions()->keys()->first() ?? '');
            $this->month = MonthBoard::parseMonth($this->month, $this->monthOptions())->format('Y-m');
        }

        if ($id = (int) request()->query('content')) {
            $content = $this->scoped()->find($id);
            if ($content && ! $this->isLead()) {
                $this->clientFilter = $content->client_id;
                $this->month = MonthBoard::parseMonth($content->date->format('Y-m'), $this->monthOptions())->format('Y-m');
            }
            $this->open($id);
        }
    }

    private function isLead(): bool
    {
        return auth()->user()->isLead();
    }

    private function clientsHere(Builder $query): Builder
    {
        $user = auth()->user();

        return $user->isLead() ? $query->visibleTo($user) : $query->assignedTo($user, Role::ContentCreator);
    }

    /** Contents this user may see: all for the Lead, the brands they write for otherwise. */
    private function scoped(): Builder
    {
        return Content::query()->whereHas('client', fn ($q) => $this->clientsHere($q));
    }

    #[Computed]
    public function clientOptions(): Collection
    {
        return $this->clientsHere(Client::query())->whereNull('archived_at')->orderBy('name')->pluck('name', 'id');
    }

    // ---- Lead lists ------------------------------------------------------------

    /** @return array<string, string> */
    public function tabs(): array
    {
        return self::LEAD_TABS;
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::LEAD_TABS) ? $tab : 'awaiting';
        unset($this->items);
    }

    public function updatedClientFilter(): void
    {
        $valid = $this->clientOptions()->has((int) $this->clientFilter);
        $this->clientFilter = $valid ? (int) $this->clientFilter : ($this->isLead() ? '' : ($this->clientOptions()->keys()->first() ?? ''));
        unset($this->items, $this->counts, $this->board, $this->client);
    }

    private function forTab(string $tab): Builder
    {
        $q = $this->scoped()->when($this->clientFilter !== '', fn ($q) => $q->where('client_id', (int) $this->clientFilter));

        return match ($tab) {
            'awaiting' => $q->where('status', S::AwaitingApproval->value)->orderBy('date')->orderBy('id'),
            'requested' => $q->where('status', S::Requested->value)->orderBy('date'),
            'needs_edits' => $q->where('status', S::NeedsEdits->value)->orderBy('date'),
            'design' => $q->where('status', S::Approved->value)->whereDoesntHave('creative')->orderBy('date'),
            'done' => $q->where('status', S::Approved->value)->whereHas('creative')->latest('date'),
        };
    }

    #[Computed]
    public function items(): Collection
    {
        return $this->forTab($this->tab)
            ->with(['client:id,name', 'writer:id,name', 'designer:id,name', 'design:id,content_id,status', 'creative:id,content_id,status'])
            ->limit(200)->get();
    }

    /** @return array<string, int> */
    #[Computed]
    public function counts(): array
    {
        return collect(self::LEAD_TABS)->map(fn ($label, $tab) => $this->forTab($tab)->count())->all();
    }

    // ---- Writer's calendar -------------------------------------------------------

    #[Computed]
    public function client(): ?Client
    {
        return $this->clientFilter !== '' ? Client::with('plans')->find((int) $this->clientFilter) : null;
    }

    /** @return list<CarbonImmutable> */
    public function monthOptions(): array
    {
        return MonthBoard::monthOptions($this->client?->firstMonth());
    }

    public function monthDate(): CarbonImmutable
    {
        return MonthBoard::parseMonth($this->month, $this->monthOptions());
    }

    public function goToMonth(string $value): void
    {
        $this->month = MonthBoard::parseMonth($value, $this->monthOptions())->format('Y-m');
        unset($this->board);
    }

    #[Computed]
    public function board(): ?array
    {
        return $this->client ? app(MonthBoard::class)->forClient($this->client, $this->monthDate()) : null;
    }

    /** What waits for this writer across their brands: requests and texts sent back. */
    #[Computed]
    public function todo(): Collection
    {
        return $this->scoped()->where('writer_id', auth()->id())
            ->whereIn('status', [S::Requested->value, S::NeedsEdits->value])
            ->with('client:id,name')->orderBy('date')->limit(50)->get()
            ->sortBy(fn ($c) => $this->queueKeys()->search('write:'.$c->id) === false ? PHP_INT_MAX : $this->queueKeys()->search('write:'.$c->id))->values();
    }

    // ---- One content -------------------------------------------------------

    #[Computed]
    public function opened(): ?Content
    {
        return $this->openId
            ? $this->scoped()->with(['client', 'writer:id,name', 'designer:id,name', 'requester:id,name', 'design', 'creative', 'events.user:id,name'])->find($this->openId)
            : null;
    }

    public function open(int $id): void
    {
        $content = $this->scoped()->find($id);
        if (! $content) {
            $this->dispatch('toast', message: 'الكونتنت ده مش موجود أو مش متاح ليك.', type: 'error');

            return;
        }

        if (app(ContentWorkflow::class)->canEdit(auth()->user(), $content)) {
            $this->edit($content->id);

            return;
        }

        $this->resetValidation();
        $this->reset('rejecting', 'reason');
        $this->openId = $content->id;
        $this->seenVersion = app(ContentWorkflow::class)->version($content);
        $designers = $this->designerOptions($content);
        $this->designerId = $content->designer_id ?? ($designers->count() === 1 ? $designers->first()->id : '');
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
        return $this->isLead() && $this->opened?->status === S::AwaitingApproval;
    }

    public function designerOptions(Content $content): Collection
    {
        return app(ContentWorkflow::class)->designersFor($content->client, $content->type);
    }

    public function approve(ContentWorkflow $workflow): void
    {
        abort_unless($this->isLead() && $this->opened, 403);
        $content = $workflow->approve($this->opened, auth()->user(), $this->designerId !== '' ? (int) $this->designerId : null, $this->seenVersion);
        $this->afterReview($content, $content->creative()->exists() ? 'اتوافق عليه ورجع للبصة الأخيرة' : 'اتوافق عليه وراح للديزاينر');
    }

    public function reject(ContentWorkflow $workflow): void
    {
        abort_unless($this->isLead() && $this->opened, 403);
        $this->validate(
            ['reason' => ['required', 'string', 'max:2000']],
            ['reason.required' => 'اكتب سبب طلب التعديل، عشان الكونتنت كرييتور يعرف يعدّل إيه.'],
            ['reason' => 'السبب'],
        );
        $content = $workflow->reject($this->opened, auth()->user(), $this->reason, $this->seenVersion);
        $this->afterReview($content, 'اتبعت طلب التعديل للكونتنت كرييتور');
    }

    /** Lead: change the Designer of an approved content that has no design yet. */
    public function reassignDesigner(ContentWorkflow $workflow): void
    {
        abort_unless($this->isLead() && $this->opened, 403);
        $workflow->assignDesigner($this->opened, auth()->user(), (int) $this->designerId);
        unset($this->opened, $this->items);
        $this->dispatch('toast', message: 'اتغير الديزاينر');
    }

    /** Lead: cancel a request nobody wrote yet. */
    public function cancelRequest(ContentWorkflow $workflow): void
    {
        abort_unless($this->isLead() && $this->opened?->status === S::Requested, 403);
        $workflow->delete($this->opened, auth()->user());
        $this->closeItem();
        unset($this->items, $this->counts);
        $this->dispatch('toast', message: 'اتلغى الطلب');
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

    /** A plan day with nothing on it yet. */
    public function writeOnSlot(int $slotId): void
    {
        abort_unless(auth()->user()->isContentCreator(), 403);
        $slot = Slot::whereIn('client_id', $this->clientOptions->keys())->findOrFail($slotId);
        if ($existing = Content::where('slot_id', $slot->id)->first()) {
            $this->open($existing->id);

            return;
        }
        $this->startForm();
        $this->clientFilter = $slot->client_id;
        $this->slotId = $slot->id;
        $this->date = $slot->date->toDateString();
        $this->showForm = true;
    }

    /** An extra day (occasion / ad), on $date or today. */
    public function writeExtra(?string $date = null): void
    {
        abort_unless(auth()->user()->isContentCreator() && $this->client, 403);
        $this->startForm();
        $day = MonthBoard::parseDay($date);
        $this->date = ($day && $day->gte(PlanScheduler::today()) ? $day : PlanScheduler::today()->max($this->monthDate()))->toDateString();
        $this->showForm = true;
    }

    // Calendar clicks (month-board partial)
    public function openContent(int $id): void
    {
        $this->open($id);
    }

    public function emptySlot(int $slotId): void
    {
        $this->writeOnSlot($slotId);
    }

    public function addOnDay(string $date): void
    {
        $this->writeExtra($date);
    }

    private function startForm(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'slotId', 'date', 'title', 'body', 'tov', 'notes', 'confirmDelete');
        $this->type = Specialty::Graphic->value;
        $this->references = [''];
        unset($this->editing);
    }

    public function edit(int $id): void
    {
        $content = $this->scoped()->findOrFail($id);
        abort_unless(app(ContentWorkflow::class)->canEdit(auth()->user(), $content), 403);

        $this->startForm();
        $this->showItem = false;
        $this->editingId = $content->id;
        $this->slotId = $content->slot_id;
        $this->date = $content->date->toDateString();
        $this->title = $content->title;
        $this->type = $content->type->value;
        $this->body = (string) $content->body;
        $this->tov = (string) $content->tov;
        $this->references = $content->referenceList() ?: [''];
        $this->notes = (string) $content->notes;
        $this->showForm = true;
    }

    public function addReference(): void
    {
        if (count($this->references) < ContentWorkflow::MAX_REFERENCES) {
            $this->references[] = '';
        }
    }

    public function removeReference(int $index): void
    {
        unset($this->references[$index]);
        $this->references = array_values($this->references) ?: [''];
        $this->resetValidation('references.*');
    }

    /** The open request / text sent back is in the writer's queue but not first. */
    public function locked(): bool
    {
        return $this->editingId !== null
            && ! app(\App\Services\TaskQueue::class)->isNext(auth()->user(), 'write:'.$this->editingId);
    }

    #[Computed]
    public function editing(): ?Content
    {
        return $this->editingId ? $this->scoped()->with(['client', 'requester:id,name', 'events.user:id,name'])->find($this->editingId) : null;
    }

    public function save(ContentWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isContentCreator(), 403);
        $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:graphic,video'],
            'body' => ['required', 'string', 'max:10000'],
            'tov' => ['nullable', 'string', 'max:2000'],
            'references' => ['array', 'max:'.ContentWorkflow::MAX_REFERENCES],
            'references.*' => ['nullable', 'url:https,http', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'date' => $this->editingId || $this->slotId ? ['nullable'] : ['required', 'date', 'after_or_equal:'.PlanScheduler::today()->toDateString()],
        ], [
            'references.*.url' => 'لينك الريفرنس لازم يبدأ بـ https://',
            'date.after_or_equal' => 'اليوم ده فات. اختار النهارده أو بعده.',
        ], [
            'title' => 'العنوان', 'type' => 'النوع', 'body' => 'الكونتنت', 'tov' => 'الـ TOV', 'notes' => 'الملاحظات', 'date' => 'اليوم',
        ]);

        $data = $this->only('title', 'type', 'body', 'tov', 'references', 'notes');
        if ($this->editingId) {
            $before = $this->editing->status;
            $workflow->update($this->editing, auth()->user(), $data);
            $message = match ($before) {
                S::NeedsEdits => 'اتعدّل واتبعت للموافقة تاني',
                S::Requested => 'اتبعت للـ Team Leader',
                default => 'اتحفظ',
            };
        } else {
            $client = Client::findOrFail((int) $this->clientFilter);
            $slot = $this->slotId ? Slot::where('client_id', $client->id)->findOrFail($this->slotId) : null;
            $workflow->create($client, auth()->user(), $data, $slot, $slot ? null : CarbonImmutable::parse($this->date)->startOfDay());
            $message = 'اتبعت للـ Team Leader';
        }

        $this->showForm = false;
        unset($this->board, $this->todo);
        $this->dispatch('toast', message: $message);
    }

    public function delete(ContentWorkflow $workflow): void
    {
        abort_unless($this->editing, 404);
        $workflow->delete($this->editing, auth()->user());
        $this->showForm = false;
        $this->editingId = null;
        unset($this->board, $this->todo);
        $this->dispatch('toast', message: 'اتمسح الكونتنت');
    }

    /** The user's queue order (keys), for numbering and locking the lists here. */
    #[Computed]
    public function queueKeys(): \Illuminate\Support\Collection
    {
        return app(\App\Services\TaskQueue::class)->items(auth()->user())->pluck('key');
    }

    public function render()
    {
        return view('livewire.contents.index', [
            'role' => $this->isLead() ? 'lead' : 'writer',
            'workflow' => app(ContentWorkflow::class),
            'today' => PlanScheduler::today(),
            'monthDate' => $this->isLead() ? null : $this->monthDate(),
        ])->layout('layouts.app')->title('الكونتنت');
    }
}
