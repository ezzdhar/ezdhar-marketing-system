<?php

namespace App\Livewire\Designs;

use App\Enums\ContentStatus;
use App\Enums\DesignStatus as S;
use App\Enums\Role;
use App\Models\Client;
use App\Models\Content;
use App\Models\Design;
use App\Services\ContentWorkflow;
use App\Services\DesignWorkflow;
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
 * Designs.
 *  Designer: a calendar of the contents the Lead gave them; upload the image / video for each
 *            day's content, fix what comes back.
 *  Lead:     review each design with its content (approve → the day's creative goes to the
 *            final look, or ask for edits with a reason), one after another.
 */
class Index extends Component
{
    private const LEAD_TABS = ['awaiting' => 'مستني موافقتك', 'needs_edits' => 'رجع للتعديل', 'approved' => 'اتوافق عليه'];

    #[Url]
    public string $tab = '';

    #[Url(as: 'client')]
    public int|string $clientFilter = '';

    #[Url]
    public string $month = '';

    // Lead: review modal
    public bool $showItem = false;

    #[Locked]
    public ?int $openId = null;

    #[Locked]
    public ?int $seenVersion = null;

    public bool $rejecting = false;

    public string $reason = '';

    // Designer: a content and its design
    public bool $showContent = false;

    #[Locked]
    public ?int $contentId = null;

    public string $title = '';

    public string $link = '';

    public string $notes = '';

    public bool $confirmDelete = false;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole(Role::Lead, Role::Designer), 403);
    }

    public function mount(): void
    {
        $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : '';
        $this->tab = array_key_exists($this->tab, self::LEAD_TABS) ? $this->tab : 'awaiting';

        if ($this->isLead()) {
            if ($id = (int) request()->query('design')) {
                $this->open($id);
            }

            return;
        }

        $content = ($id = (int) request()->query('content')) ? $this->myContents()->find($id) : null;
        $this->month = MonthBoard::parseMonth($content ? $content->date->format('Y-m') : $this->month, $this->monthOptions())->format('Y-m');
        if ($content) {
            $this->openContent($content->id);
        }
    }

    private function isLead(): bool
    {
        return auth()->user()->isLead();
    }

    private function clientsHere(Builder $query): Builder
    {
        $user = auth()->user();

        return $this->isLead() ? $query->visibleTo($user) : $query->assignedTo($user, Role::Designer);
    }

    #[Computed]
    public function clientOptions(): Collection
    {
        return $this->clientsHere(Client::query())->whereNull('archived_at')->orderBy('name')->pluck('name', 'id');
    }

    public function updatedClientFilter(): void
    {
        $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : '';
        unset($this->items, $this->counts, $this->board, $this->todo);
    }

    // ---- Lead lists --------------------------------------------------------------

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

    private function scoped(): Builder
    {
        return Design::query()
            ->whereHas('client', fn ($q) => $this->clientsHere($q))
            ->when(! $this->isLead(), fn ($q) => $q->where('designer_id', auth()->id()))
            ->when($this->clientFilter !== '', fn ($q) => $q->where('client_id', (int) $this->clientFilter));
    }

    private function forTab(string $tab): Builder
    {
        return match ($tab) {
            'awaiting' => $this->scoped()->where('status', S::AwaitingApproval->value)->orderBy('submitted_at')->orderBy('id'),
            'needs_edits' => $this->scoped()->where('status', S::NeedsEdits->value)->latest('updated_at'),
            'approved' => $this->scoped()->where('status', S::Approved->value)->latest('approved_at')->latest('id'),
        };
    }

    #[Computed]
    public function items(): Collection
    {
        return $this->forTab($this->tab)
            ->with(['client:id,name', 'designer:id,name,specialty', 'content:id,title,date,slot_id'])
            ->limit(200)->get();
    }

    /** @return array<string, int> */
    #[Computed]
    public function counts(): array
    {
        return collect(self::LEAD_TABS)->map(fn ($label, $tab) => $this->forTab($tab)->count())->all();
    }

    #[Computed]
    public function opened(): ?Design
    {
        return $this->openId
            ? $this->scoped()->with(['client', 'designer:id,name,specialty', 'content.writer:id,name', 'content.requester:id,name', 'creative', 'events.user:id,name'])->find($this->openId)
            : null;
    }

    public function open(int $id): void
    {
        $design = $this->scoped()->find($id);
        if (! $design) {
            $this->dispatch('toast', message: 'الديزاين ده مش موجود أو مش متاح ليك.', type: 'error');

            return;
        }
        if (! $this->isLead()) {
            $this->openContent($design->content_id);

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
        return $this->isLead() && $this->opened?->status === S::AwaitingApproval;
    }

    public function approve(DesignWorkflow $workflow): void
    {
        abort_unless($this->isLead() && $this->opened, 403);
        $design = $workflow->approve($this->opened, auth()->user(), $this->seenVersion);
        $message = $design->content?->status === ContentStatus::Approved
            ? 'اتوافق عليه، والكرييتف بقى في البصة الأخيرة'
            : 'اتوافق على الديزاين، ومستني تعديل الكونتنت';
        $this->afterReview($design, $message);
    }

    public function reject(DesignWorkflow $workflow): void
    {
        abort_unless($this->isLead() && $this->opened, 403);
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

    // ---- Designer's calendar --------------------------------------------------------

    /** Contents the Lead gave this Designer. */
    private function myContents(): Builder
    {
        return Content::query()
            ->where('designer_id', auth()->id())
            ->where('status', ContentStatus::Approved->value)
            ->whereHas('client', fn ($q) => $this->clientsHere($q));
    }

    /** @return list<CarbonImmutable> */
    public function monthOptions(): array
    {
        return MonthBoard::monthOptions();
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
    public function board(): array
    {
        return app(MonthBoard::class)->forDesigner(auth()->user(), $this->monthDate(), $this->clientFilter !== '' ? (int) $this->clientFilter : null);
    }

    /** What's on the Designer now: no design yet, or a design sent back. Soonest first. */
    #[Computed]
    public function todo(): Collection
    {
        return $this->myContents()
            ->designWorkOf(auth()->user())
            ->where(fn ($q) => $q->whereDoesntHave('design')->orWhereHas('design', fn ($d) => $d->where('status', S::NeedsEdits->value)))
            ->when($this->clientFilter !== '', fn ($q) => $q->where('client_id', (int) $this->clientFilter))
            ->with(['client:id,name', 'design:id,content_id,status,rejection_reason'])
            ->orderBy('date')->orderBy('id')->limit(100)->get()
            ->sortBy(fn ($c) => $this->queueKeys()->search('design:'.$c->id) === false ? PHP_INT_MAX : $this->queueKeys()->search('design:'.$c->id))->values();
    }

    /** Their brands with the file links (brief, strategy, branding). */
    #[Computed]
    public function brands(): Collection
    {
        return $this->isLead() ? collect() : $this->clientsHere(Client::query())->whereNull('archived_at')->orderBy('name')->get(['id', 'name', 'field', ...array_keys(Client::LINKS)]);
    }

    #[Computed]
    public function content(): ?Content
    {
        return $this->contentId
            ? $this->myContents()->with(['client', 'writer:id,name', 'requester:id,name', 'design.events.user:id,name', 'creative'])->find($this->contentId)
            : null;
    }

    public function openContent(int $id): void
    {
        $content = $this->myContents()->with('design')->find($id);
        if (! $content) {
            $this->dispatch('toast', message: 'الكونتنت ده مش متاح ليك.', type: 'error');

            return;
        }
        $this->resetValidation();
        $this->reset('confirmDelete');
        $this->contentId = $content->id;
        $this->title = $content->design->title ?? $content->title;
        $this->link = (string) ($content->design->link ?? '');
        $this->notes = (string) ($content->design->notes ?? '');
        unset($this->content);
        $this->showContent = true;
    }

    /** May the Designer upload or change the design of the open content? */
    public function canSave(): bool
    {
        $content = $this->content;
        if (! $content) {
            return false;
        }

        $allowed = $content->design
            ? app(DesignWorkflow::class)->canEdit(auth()->user(), $content->design)
            : app(DesignWorkflow::class)->canDesign(auth()->user(), $content);

        return $allowed && ! $this->locked();
    }

    /** In the Designer's queue but not first. */
    public function locked(): bool
    {
        return $this->content !== null && ! app(\App\Services\TaskQueue::class)->isNext(auth()->user(), 'design:'.$this->content->id);
    }

    public function save(DesignWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isDesigner() && $this->content && $this->canSave(), 403);
        $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'link' => ['required', 'url:https,http', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['title' => 'العنوان', 'link' => 'اللينك', 'notes' => 'الملاحظات']);

        $data = $this->only('title', 'link', 'notes');
        $content = $this->content;
        if ($content->design) {
            $before = $content->design->status;
            $workflow->update($content->design, auth()->user(), $data);
            $message = $before === S::NeedsEdits ? 'اتعدّل واتبعت للموافقة تاني' : 'اتحفظ';
        } else {
            $workflow->create($content->client, auth()->user(), $data, $content);
            $message = 'اترفع، والكونتنت والديزاين اتبعتوا للـ Team Leader مع بعض';
        }

        $this->showContent = false;
        unset($this->board, $this->todo, $this->content);
        $this->dispatch('toast', message: $message);
    }

    public function deleteDesign(DesignWorkflow $workflow): void
    {
        abort_unless($this->content?->design, 404);
        $workflow->delete($this->content->design, auth()->user());
        $this->showContent = false;
        unset($this->board, $this->todo, $this->content);
        $this->dispatch('toast', message: 'اتمسح الديزاين');
    }

    /** The user's queue order (keys), for numbering and locking the lists here. */
    #[Computed]
    public function queueKeys(): \Illuminate\Support\Collection
    {
        return app(\App\Services\TaskQueue::class)->items(auth()->user())->pluck('key');
    }

    public function render()
    {
        return view('livewire.designs.index', [
            'role' => $this->isLead() ? 'lead' : 'designer',
            'today' => PlanScheduler::today(),
        ])->layout('layouts.app')->title('الديزاينات');
    }
}
