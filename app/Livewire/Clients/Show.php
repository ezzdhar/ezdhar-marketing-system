<?php

namespace App\Livewire\Clients;

use App\Enums\CreativeStatus;
use App\Models\Client;
use App\Models\Creative;
use App\Models\Slot;
use App\Services\ClientProgress;
use App\Services\CreativeWorkflow;
use App\Services\Notifier;
use App\Services\PlanScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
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

    // Delete (Lead, archived clients only)
    public bool $showDelete = false;

    public string $deleteConfirm = '';

    /** Designers work from the designs bank only (Livewire actions bypass route middleware). */
    public function boot(): void
    {
        abort_unless(auth()->user()?->hasRole('lead', 'admin', 'moderator'), 403);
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
        unset($this->calendar, $this->progress, $this->rows);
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
        $month = $this->monthDate();
        app(PlanScheduler::class)->ensureMonth($this->client, $month);

        $slots = Slot::where('client_id', $this->clientId)->where('month', $month->toDateString())
            ->with('creative.admin')->orderBy('date')->get()->keyBy(fn ($s) => $s->date->toDateString());
        $extras = Creative::where('client_id', $this->clientId)->whereNull('slot_id')->forMonth($month)
            ->with('admin')->orderBy('id')->get()->groupBy(fn ($c) => $c->date->toDateString());

        // Week starts on Saturday: pad the grid to whole weeks on both ends.
        $last = $month->endOfMonth()->startOfDay();
        $from = $month->subDays(($month->dayOfWeek - CarbonImmutable::SATURDAY + 7) % 7);
        $to = $last->addDays(6 - ($last->dayOfWeek - CarbonImmutable::SATURDAY + 7) % 7);

        $weeks = [];
        $days = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $key = $day->toDateString();
            $cell = [
                'date' => $day,
                'inMonth' => $day->month === $month->month,
                'slot' => $slots->get($key),
                'extras' => $extras->get($key, collect()),
            ];
            $weeks[intdiv((int) round($from->diffInDays($day)), 7)][] = $cell;
            if ($cell['inMonth'] && ($cell['slot'] || $cell['extras']->isNotEmpty())) {
                $days[] = $cell;
            }
        }

        return ['weeks' => $weeks, 'slots' => $slots->values(), 'days' => $days];
    }

    /** List view: every plan day and extra of the month, in date order. */
    #[Computed]
    public function rows(): array
    {
        $rows = [];
        foreach ($this->calendar['days'] as $cell) {
            if ($cell['slot']) {
                $rows[] = ['date' => $cell['date'], 'slot' => $cell['slot'], 'creative' => $cell['slot']->creative];
            }
            foreach ($cell['extras'] as $extra) {
                $rows[] = ['date' => $cell['date'], 'slot' => null, 'creative' => $extra];
            }
        }

        return array_values(array_filter($rows, fn ($r) => match ($this->listStatus) {
            '' => true,
            'empty' => $r['creative'] === null,
            'late' => $r['creative'] ? $r['creative']->isLate() : $r['date']->lt(PlanScheduler::today()),
            default => $r['creative']?->status->value === $this->listStatus,
        }));
    }

    public function setView(string $view): void
    {
        $this->view = in_array($view, ['calendar', 'list'], true) ? $view : 'calendar';
    }

    public function setListStatus(string $status): void
    {
        $allowed = ['', 'empty', 'late', ...array_map(fn ($c) => $c->value, CreativeStatus::cases())];
        $this->listStatus = in_array($status, $allowed, true) ? $status : '';
        unset($this->rows);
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
                ->delete();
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
            'canCreate' => app(CreativeWorkflow::class)->canCreate(auth()->user(), $client),
        ])->layout('layouts.app', ['heading' => $client->name, 'back' => route('clients.index')])
            ->title($client->name);
    }
}
