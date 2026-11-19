<?php

namespace App\Livewire\Clients;

use App\Enums\CreativeStatus;
use App\Models\Client;
use App\Models\Content;
use App\Models\Slot;
use App\Services\ClientProgress;
use App\Services\ContentWorkflow;
use App\Services\MonthBoard;
use App\Services\Notifier;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class Show extends Component
{
    /** How far ahead the calendar can be opened. */
    public const MONTHS_AHEAD = 2;

    #[Locked]
    public int $clientId;

    #[Url]
    public string $month = '';

    /** calendar | list */
    #[Url]
    public string $view = 'calendar';

    /** List view status filter ('' = all, 'empty' = plan days without a creative). */
    #[Url(as: 'status')]
    public string $listStatus = '';

    // File links (Lead)
    public ?string $editingLink = null;

    public string $linkValue = '';

    // Plan (Lead)
    public bool $showPlan = false;

    public int|string $planCount = '';

    public string $planStart = '';

    // Social pages (Lead + the client's Moderators)
    /** @var array<int, string> */
    public array $pageUrls = [];

    public bool $showArchive = false;

    // Day item (Lead)
    public bool $showItem = false;

    #[Locked]
    public ?int $itemId = null;

    public int|string $itemDesignerId = '';

    public bool $moving = false;

    public string $moveTarget = '';

    public string $moveDate = '';

    // Request a content (Lead)
    public bool $showRequest = false;

    #[Locked]
    public ?int $requestSlotId = null;

    public string $requestDate = '';

    public string $requestTitle = '';

    public string $requestBrief = '';

    public string $requestType = 'graphic';

    public int|string $requestWriterId = '';

    public int|string $requestDesignerId = '';

    // Delete (Lead, archived clients only)
    public bool $showDelete = false;

    public string $deleteConfirm = '';

    /** Designers work from the designs bank only (Livewire actions bypass route middleware). */
    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('lead', 'moderator'), 403);
    }

    public function mount(Client $client): void
    {
        abort_unless($client->isVisibleTo(auth()->user()), 403);
        $this->clientId = $client->id;
        $this->month = $this->clampMonth($this->month)->format('Y-m');
        $this->view = in_array($this->view, ['calendar', 'list'], true) ? $this->view : 'calendar';
        $this->loadPageUrls();

        // Links from notifications open the creative straight away.
        if ($id = (int) request()->query('creative')) {
            $this->dispatch('open-creative', id: $id);
        }
    }

    #[On('creative-saved')]
    public function refreshCreatives(): void
    {
        unset($this->calendar, $this->progress, $this->rows, $this->item);
    }

    #[On('client-saved')]
    public function refreshClient(): void
    {
        unset($this->client);
        $this->loadPageUrls();
    }

    #[Computed]
    public function client(): Client
    {
        $client = Client::with(['plans', 'platforms', 'members'])->findOrFail($this->clientId);
        abort_unless($client->isVisibleTo(auth()->user()), 403);

        return $client;
    }

    public function monthDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $this->month, config('app.timezone'));
    }

    private function clampMonth(string $value): CarbonImmutable
    {
        $current = PlanScheduler::currentMonth();
        $first = $this->client->firstMonth() ?? $current;
        $min = $first->min($current);
        $max = $current->addMonths(self::MONTHS_AHEAD)->max($first);

        try {
            $month = $value ? CarbonImmutable::createFromFormat('!Y-m', $value, config('app.timezone')) : $first->max($current);
        } catch (\Throwable) {
            $month = $current;
        }

        return $month->max($min)->min($max);
    }

    public function goToMonth(string $value): void
    {
        $this->month = $this->clampMonth($value)->format('Y-m');
        unset($this->calendar, $this->progress, $this->rows);
    }

    /** @return list<CarbonImmutable> */
    public function monthOptions(): array
    {
        $current = PlanScheduler::currentMonth();
        $first = $this->client->firstMonth() ?? $current;
        $start = $first->min($current);
        $end = $current->addMonths(self::MONTHS_AHEAD)->max($first);
        $months = [];
        for ($m = $start; $m->lte($end); $m = $m->addMonth()) {
            $months[] = $m;
        }

        return $months;
    }

    #[Computed]
    public function calendar(): array
    {
        return app(MonthBoard::class)->forClient($this->client, $this->monthDate());
    }

    /** List view filters: stage groups of a day's content. */
    public const LIST_FILTERS = [
        '' => 'الكل',
        'empty' => 'فاضي',
        'late' => 'متأخر',
        'writing' => 'في الكونتنت',
        'design' => 'في الديزاين',
        'final_look' => 'البصة الأخيرة',
        'to_publish' => 'جاهز للنشر',
        'published' => 'اتنشر',
    ];

    private const STAGE_GROUPS = [
        'requested' => 'writing', 'awaiting_approval' => 'writing', 'needs_edits' => 'writing',
        'unassigned' => 'design', 'in_design' => 'design', 'design_review' => 'design', 'design_edits' => 'design',
        'final_look' => 'final_look', 'to_publish' => 'to_publish', 'published' => 'published',
    ];

    /** List view: every plan day and extra of the month, in date order. */
    #[Computed]
    public function rows(): array
    {
        $rows = [];
        foreach ($this->calendar['days'] as $cell) {
            if ($cell['slot']) {
                $rows[] = ['date' => $cell['date'], 'slot' => $cell['slot'], 'content' => $cell['slot']->content, 'creative' => $cell['slot']->content ? null : $cell['slot']->creative];
            }
            foreach ($cell['contents'] as $content) {
                $rows[] = ['date' => $cell['date'], 'slot' => null, 'content' => $content, 'creative' => null];
            }
            foreach ($cell['legacy'] as $extra) {
                $rows[] = ['date' => $cell['date'], 'slot' => null, 'content' => null, 'creative' => $extra];
            }
        }

        $today = PlanScheduler::today();

        return array_values(array_filter($rows, function ($r) use ($today) {
            $empty = $r['content'] === null && $r['creative'] === null;
            $group = $r['content'] ? self::STAGE_GROUPS[$r['content']->stage()] : match ($r['creative']?->status) {
                CreativeStatus::Published => 'published',
                CreativeStatus::Approved => 'to_publish',
                null => null,
                default => 'final_look',
            };

            return match ($this->listStatus) {
                '' => true,
                'empty' => $empty,
                'late' => $group !== 'published' && $r['date']->lt($today),
                default => $group === $this->listStatus,
            };
        }));
    }

    public function setView(string $view): void
    {
        $this->view = in_array($view, ['calendar', 'list'], true) ? $view : 'calendar';
    }

    public function setListStatus(string $status): void
    {
        $this->listStatus = array_key_exists($status, self::LIST_FILTERS) ? $status : '';
        unset($this->rows);
    }

    // ---- Day items (Lead; Moderators open creatives) ----------------------------

    public function canPlan(): bool
    {
        return auth()->user()->isLead() && ! $this->client->isArchived();
    }

    /** Moderators only open what is theirs: creatives ready to publish or published. */
    public function itemClickable(Content $content): bool
    {
        return auth()->user()->isLead() || in_array($content->stage(), ['to_publish', 'published'], true);
    }

    #[Computed]
    public function item(): ?Content
    {
        return $this->itemId
            ? Content::where('client_id', $this->clientId)->with(['writer:id,name', 'designer:id,name', 'requester:id,name', 'design', 'creative', 'slot', 'events.user:id,name'])->find($this->itemId)
            : null;
    }

    public function openContent(int $id): void
    {
        $content = Content::where('client_id', $this->clientId)->with('creative')->find($id);
        if (! $content) {
            $this->dispatch('toast', message: 'الكونتنت ده مش موجود. يمكن اتمسح.', type: 'error');

            return;
        }
        if (! auth()->user()->isLead()) {
            abort_unless($this->itemClickable($content), 403);
            $this->dispatch('open-creative', id: $content->creative->id);

            return;
        }

        $this->resetValidation();
        $this->reset('moving', 'moveTarget', 'moveDate');
        $this->itemId = $content->id;
        $this->itemDesignerId = $content->designer_id ?? '';
        unset($this->item);
        $this->showItem = true;
    }

    /** The Lead opens the creative modal from a day item. */
    public function openItemCreative(): void
    {
        abort_unless($this->item?->creative, 404);
        $this->showItem = false;
        $this->dispatch('open-creative', id: $this->item->creative->id);
    }

    /** Older data: content and design approved before creatives were made automatically. */
    public function makeItemCreative(\App\Services\CreativeWorkflow $workflow): void
    {
        $item = $this->item;
        abort_unless(auth()->user()->isLead() && $item && ! $item->creative && $item->design?->status === \App\Enums\DesignStatus::Approved && $item->status === \App\Enums\ContentStatus::Approved, 403);
        $creative = $workflow->fromContent($item, $item->design, auth()->user());
        $this->showItem = false;
        unset($this->item, $this->calendar, $this->rows, $this->progress);
        $this->dispatch('open-creative', id: $creative->id);
    }

    public function itemDesigners(): Collection
    {
        return $this->item ? app(ContentWorkflow::class)->designersFor($this->client, $this->item->type) : collect();
    }

    public function saveItemDesigner(ContentWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead() && $this->item, 403);
        $workflow->assignDesigner($this->item, auth()->user(), (int) $this->itemDesignerId);
        unset($this->item, $this->calendar, $this->rows);
        $this->dispatch('toast', message: 'اتغير الديزاينر');
    }

    public function cancelItemRequest(ContentWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead() && $this->item, 403);
        $workflow->delete($this->item, auth()->user());
        $this->showItem = false;
        $this->itemId = null;
        unset($this->calendar, $this->rows, $this->progress);
        $this->dispatch('toast', message: 'اتلغى الطلب');
    }

    /** Plan days of the item's month (and the next), to move it to or swap with. */
    public function moveOptions(): array
    {
        $item = $this->item;
        if (! $item) {
            return [];
        }
        $scheduler = app(PlanScheduler::class);
        $from = $item->date->startOfMonth()->max(PlanScheduler::currentMonth());
        $options = [];
        foreach ([$from, $from->addMonth()] as $month) {
            $scheduler->ensureMonth($this->client, $month);
            $slots = Slot::where('client_id', $this->clientId)->where('month', $month->toDateString())
                ->where('date', '>=', PlanScheduler::today()->toDateString())
                ->with(['content:id,slot_id,title', 'creative:id,slot_id,content_id,status'])->orderBy('date')->get();
            foreach ($slots as $slot) {
                if ($slot->id === $item->slot_id) {
                    continue;
                }
                $locked = $slot->creative && ($slot->creative->content_id === null || $slot->creative->status === CreativeStatus::Published);
                $options[] = [
                    'value' => 'slot:'.$slot->id,
                    'label' => $slot->date->translatedFormat('l j F').' — '.($slot->content ? 'بدّل مع "'.Str::limit($slot->content->title, 40).'"' : 'فاضي'),
                    'disabled' => $locked,
                ];
            }
        }

        return $options;
    }

    public function moveItem(ContentWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead() && $this->item, 403);
        $slot = null;
        $date = null;
        if (str_starts_with($this->moveTarget, 'slot:')) {
            $slot = Slot::where('client_id', $this->clientId)->findOrFail((int) substr($this->moveTarget, 5));
        } elseif ($this->moveTarget === 'extra') {
            $date = MonthBoard::parseDay($this->moveDate);
            if (! $date || $date->lt(PlanScheduler::today())) {
                $this->addError('moveDate', 'اختار يوم من النهارده أو بعده.');

                return;
            }
        } else {
            $this->addError('moveTarget', 'اختار اليوم.');

            return;
        }

        $content = $workflow->move($this->item, auth()->user(), $slot, $date);
        $this->reset('moving', 'moveTarget', 'moveDate');
        $this->showItem = false;
        unset($this->item, $this->calendar, $this->rows, $this->progress);
        $this->dispatch('toast', message: 'اتنقل لـ '.$workflow->dayLabel($content));
    }

    // ---- Requests (Lead) -----------------------------------------------------------

    /** An empty plan day: ask a writer for its content. */
    public function emptySlot(int $slotId): void
    {
        abort_unless($this->canPlan(), 403);
        $slot = Slot::where('client_id', $this->clientId)->findOrFail($slotId);
        $this->startRequest();
        $this->requestSlotId = $slot->id;
        $this->requestDate = $slot->date->toDateString();
        $this->showRequest = true;
    }

    /** An extra day: ask a writer (and a Designer) for it. */
    public function addOnDay(?string $date = null): void
    {
        abort_unless($this->canPlan(), 403);
        $this->startRequest();
        $day = MonthBoard::parseDay($date);
        $this->requestDate = ($day && $day->gte(PlanScheduler::today()) ? $day : PlanScheduler::today()->max($this->monthDate()))->toDateString();
        $this->showRequest = true;
    }

    private function startRequest(): void
    {
        $this->resetValidation();
        $this->reset('requestSlotId', 'requestDate', 'requestTitle', 'requestBrief', 'requestDesignerId');
        $this->requestType = 'graphic';
        $writers = $this->client->contentCreators()->where('active', true)->get();
        $this->requestWriterId = $writers->count() === 1 ? $writers->first()->id : '';
    }

    public function requestWriters(): Collection
    {
        return $this->client->contentCreators()->where('active', true)->orderBy('name')->get();
    }

    public function requestDesigners(): Collection
    {
        $type = \App\Enums\Specialty::tryFrom($this->requestType) ?? \App\Enums\Specialty::Graphic;

        return app(ContentWorkflow::class)->designersFor($this->client, $type);
    }

    public function saveRequest(ContentWorkflow $workflow): void
    {
        abort_unless($this->canPlan(), 403);
        $slot = $this->requestSlotId ? Slot::where('client_id', $this->clientId)->findOrFail($this->requestSlotId) : null;
        $date = $slot ? null : MonthBoard::parseDay($this->requestDate);
        if (! $slot && ! $date) {
            $this->addError('date', 'اختار اليوم.');

            return;
        }

        $workflow->request($this->client, auth()->user(), [
            'title' => $this->requestTitle,
            'brief' => $this->requestBrief,
            'type' => $this->requestType,
            'writer_id' => $this->requestWriterId,
            'designer_id' => $this->requestDesignerId,
        ], $slot, $date);

        $this->showRequest = false;
        unset($this->calendar, $this->rows);
        $this->dispatch('toast', message: 'اتبعت الطلب للكونتنت كرييتور');
    }

    #[Computed]
    public function progress(): array
    {
        return app(ClientProgress::class)->forMonth($this->client, $this->monthDate());
    }

    // ---- File links ------------------------------------------------------

    public function editLink(string $key): void
    {
        $this->authorizeLead();
        abort_unless(array_key_exists($key, Client::LINKS), 400);
        $this->resetValidation();
        $this->editingLink = $key;
        $this->linkValue = (string) $this->client->{$key};
    }

    public function saveLink(): void
    {
        $this->authorizeLead();
        abort_unless(array_key_exists((string) $this->editingLink, Client::LINKS), 400);
        $this->validate(['linkValue' => ['nullable', 'url:https,http', 'max:500']], [], ['linkValue' => 'اللينك']);

        $this->client->update([$this->editingLink => trim($this->linkValue) ?: null]);
        $this->editingLink = null;
        unset($this->client);
        $this->dispatch('toast', message: 'تم حفظ اللينك');
    }

    // ---- Plan --------------------------------------------------------------

    public function openPlan(PlanScheduler $scheduler): void
    {
        $this->authorizeLead();
        $this->resetValidation();
        $applies = $scheduler->changeAppliesFrom($this->client);
        $plan = $this->client->planFor($applies) ?? $this->client->plans->last();
        $this->planCount = $plan->monthly_count;
        $first = $this->client->plans->first();
        $this->planStart = $first->effective_month->addDays($first->start_day - 1)->toDateString();
        $this->showPlan = true;
    }

    public function savePlan(PlanScheduler $scheduler): void
    {
        $this->authorizeLead();
        $client = $this->client;
        $started = $scheduler->hasStarted($client);

        $rules = ['planCount' => ['required', 'integer', 'between:1,31']];
        if (! $started) {
            $rules['planStart'] = ['required', 'date', 'after_or_equal:'.PlanScheduler::currentMonth()->toDateString()];
        }
        $this->validate($rules, [
            'planStart.after_or_equal' => 'تاريخ البدء لازم يكون في الشهر الحالي أو بعده.',
        ], ['planCount' => 'عدد الكرييتفز', 'planStart' => 'تاريخ البدء']);

        $start = $started ? null : CarbonImmutable::parse($this->planStart)->startOfDay();
        $targetMonth = $start?->startOfMonth() ?? PlanScheduler::currentMonth()->addMonth();
        $available = PlanScheduler::availableDays($targetMonth, $start?->day ?? 1);

        if ((int) $this->planCount > $available) {
            $this->addError('planCount', "الشهر ده فيه {$available} يوم متاح بس، ومينفعش أكتر من بوست واحد من الخطة في اليوم.");

            return;
        }

        $scheduler->changePlan($client, (int) $this->planCount, $start, auth()->user());

        $this->showPlan = false;
        unset($this->client, $this->calendar, $this->progress, $this->rows);
        $this->dispatch('toast', message: $started
            ? 'تم. الخطة الجديدة هتبدأ من شهر '.$targetMonth->translatedFormat('F')
            : 'تم تعديل الخطة');
    }

    // ---- Social pages -----------------------------------------------------

    public function canManagePages(): bool
    {
        $user = auth()->user();

        return $user->isLead() || $this->client->hasMember($user, \App\Enums\Role::Moderator);
    }

    private function loadPageUrls(): void
    {
        $this->pageUrls = $this->client->platforms->mapWithKeys(fn ($p) => [$p->id => (string) $p->pivot->page_url])->all();
    }

    public function savePage(int $platformId, bool $ready, Notifier $notifier): void
    {
        abort_unless($this->canManagePages(), 403);
        $client = $this->client;
        abort_unless($client->platforms->contains('id', $platformId), 404);

        $this->validate(["pageUrls.$platformId" => ['nullable', 'url:https,http', 'max:500']], [], ["pageUrls.$platformId" => 'لينك الصفحة']);

        if ($ready && blank($this->pageUrls[$platformId] ?? null)) {
            $this->addError("pageUrls.$platformId", 'حط لينك الصفحة الأول.');

            return;
        }

        $wasAllReady = $client->pagesAllReady();

        DB::table('client_platform')->where('client_id', $client->id)->where('platform_id', $platformId)->update([
            'page_url' => trim($this->pageUrls[$platformId] ?? '') ?: null,
            'ready_at' => $ready ? now() : null,
            'ready_by' => $ready ? auth()->id() : null,
        ]);

        unset($this->client);

        if (! $wasAllReady && $this->client->pagesAllReady() && ! auth()->user()->isLead()) {
            $notifier->send(
                $notifier->leads(),
                'pages_ready',
                auth()->user()->name.' أكد إن كل صفحات السوشيال للعميل '.$client->name.' جاهزة',
                route('clients.show', $client),
            );
        }

        $this->dispatch('toast', message: $ready ? 'تم تعليم الصفحة جاهزة' : 'تم الحفظ');
    }

    // ---- Archive ----------------------------------------------------------

    public function toggleArchive(): void
    {
        $this->authorizeLead();
        $client = $this->client;
        $client->update(['archived_at' => $client->isArchived() ? null : now()]);
        $this->showArchive = false;
        unset($this->client);
        $this->dispatch('toast', message: $client->isArchived() ? 'تم أرشفة العميل' : 'تم إرجاع العميل');
    }

    /**
     * Permanently delete an archived client with everything it has: plans, slots, creatives,
     * designs, their history, and the notifications that link to it. The Lead types the
     * client's name to confirm.
     */
    public function deleteClient()
    {
        $this->authorizeLead();
        $client = $this->client;
        abort_unless($client->isArchived(), 403);

        if (trim($this->deleteConfirm) !== trim($client->name)) {
            $this->addError('deleteConfirm', 'اكتب اسم العميل زي ما هو بالظبط عشان تأكد المسح.');

            return null;
        }

        DB::transaction(function () use ($client) {
            \App\Models\UserNotification::where('url', 'like', '%/clients/'.$client->id)
                ->orWhere('url', 'like', '%/clients/'.$client->id.'?%')
                ->orWhere('url', 'like', '%/clients/'.$client->id.'/%')
                ->orWhere('url', 'like', '%client='.$client->id)
                ->orWhere('url', 'like', '%client='.$client->id.'&%')
                ->delete();
            // Links to its contents, designs and creatives from the other pages.
            $refs = collect()
                ->concat($client->contents()->pluck('id')->map(fn ($id) => 'content='.$id))
                ->concat($client->designs()->pluck('id')->map(fn ($id) => 'design='.$id))
                ->concat($client->creatives()->pluck('id')->map(fn ($id) => 'creative='.$id));
            foreach ($refs->chunk(50) as $chunk) {
                \App\Models\UserNotification::where(function ($q) use ($chunk) {
                    foreach ($chunk as $ref) {
                        $q->orWhere('url', 'like', '%'.$ref)->orWhere('url', 'like', '%'.$ref.'&%');
                    }
                })->delete();
            }
            $client->delete(); // plans, slots, creatives, designs and their history cascade
        });

        session()->flash('toast', 'اتمسح العميل '.$client->name.' نهائيًا');

        return $this->redirectRoute('clients.index', ['archived' => 1], navigate: true);
    }

    private function authorizeLead(): void
    {
        abort_unless(auth()->user()->isLead(), 403);
    }

    public function render(PlanScheduler $scheduler)
    {
        $client = $this->client;
        $current = PlanScheduler::currentMonth();

        return view('livewire.clients.show', [
            'client' => $client,
            'monthDate' => $this->monthDate(),
            'today' => PlanScheduler::today(),
            'thisMonthPlan' => $scheduler->summaryFor($client, $current),
            'nextMonthPlan' => $scheduler->summaryFor($client, $current->addMonth()),
            'started' => $scheduler->hasStarted($client),
            'appliesFrom' => $scheduler->changeAppliesFrom($client),
            'canManagePages' => $this->canManagePages(),
            'canPlan' => $this->canPlan(),
        ])->layout('layouts.app', ['heading' => $client->name, 'back' => route('clients.index')])
            ->title($client->name);
    }
}
