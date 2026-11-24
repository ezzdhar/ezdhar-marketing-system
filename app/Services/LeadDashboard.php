<?php

namespace App\Services;

use App\Enums\CreativeStatus as S;
use App\Enums\Role;
use App\Models\Client;
use App\Models\Creative;
use App\Models\Design;
use App\Enums\DesignStatus;
use App\Models\Slot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything on the Lead's home page, computed on the fly (nothing stored):
 * month totals, what is late or at risk, and a task list of what needs the Lead.
 *
 * Late     = a day of this month that has passed and is not published (plan day or extra).
 * At risk  = a day from today to Creative::AT_RISK_DAYS ahead that is empty or not approved yet.
 */
class LeadDashboard
{
    public function __construct(
        private ClientProgress $progress,
        private PlanScheduler $scheduler,
        private MonthEndReminder $reminder,
    ) {}

    /** @return Collection<int, Client> active clients, each with ->progress for this month */
    public function clients(): Collection
    {
        $clients = Client::active()->with(['plans', 'platforms', 'members'])->orderBy('name')->get();
        $all = $this->progress->forClients($clients);

        return $clients->each(fn (Client $c) => $c->progress = $all[$c->id]);
    }

    /** @return array{planned:int, published:int, approved:int, awaiting:int, empty:int, percent:int} */
    public function totals(Collection $clients): array
    {
        $sum = fn (string $key) => (int) $clients->sum(fn ($c) => $c->progress[$key]);
        $planned = $sum('planned');
        $published = $sum('published');

        return [
            'planned' => $planned,
            'published' => $published,
            'approved' => $sum('approved'),
            'awaiting' => $sum('awaiting'),
            'empty' => $sum('empty'),
            'percent' => $planned ? (int) round($published * 100 / $planned) : 0,
        ];
    }

    /**
     * Late and at-risk days across the given clients, soonest first.
     *
     * @return list<array{client: Client, date: CarbonImmutable, creative: ?Creative, state: 'late'|'at_risk'}>
     */
    public function deadlines(Collection $clients): array
    {
        if ($clients->isEmpty()) {
            return [];
        }

        $today = PlanScheduler::today();
        $from = PlanScheduler::currentMonth();
        $to = $today->addDays(Creative::AT_RISK_DAYS);

        // The at-risk window may reach into next month: make sure its slots exist.
        if (! $to->isSameMonth($today)) {
            $clients->each(fn (Client $c) => $this->scheduler->ensureMonth($c, $to->startOfMonth()));
        }

        $byId = $clients->keyBy('id');
        $range = [$from->toDateString(), $to->toDateString()];
        $items = [];

        $slots = Slot::whereIn('client_id', $byId->keys())->whereBetween('date', $range)->with(['creative', 'content'])->get();
        foreach ($slots as $slot) {
            $state = $this->stateOf($slot->date, $slot->creative, $today);
            if ($state) {
                $items[] = ['client' => $byId[$slot->client_id], 'date' => $slot->date, 'creative' => $slot->creative, 'content' => $slot->content, 'state' => $state];
            }
        }

        // Extra days with a content whose creative isn't made yet.
        $contents = \App\Models\Content::whereIn('client_id', $byId->keys())->whereNull('slot_id')
            ->whereBetween('date', $range)->whereDoesntHave('creative')->get();
        foreach ($contents as $content) {
            $state = $this->stateOf($content->date, null, $today);
            if ($state) {
                $items[] = ['client' => $byId[$content->client_id], 'date' => $content->date, 'creative' => null, 'content' => $content, 'state' => $state];
            }
        }

        $extras = Creative::whereIn('client_id', $byId->keys())->whereNull('slot_id')
            ->whereBetween('date', $range)->where('status', '!=', S::Published->value)->get();
        foreach ($extras as $extra) {
            $state = $this->stateOf($extra->date, $extra, $today);
            if ($state) {
                $items[] = ['client' => $byId[$extra->client_id], 'date' => $extra->date, 'creative' => $extra, 'content' => null, 'state' => $state];
            }
        }

        usort($items, fn ($a, $b) => [$a['date'], $a['client']->name] <=> [$b['date'], $b['client']->name]);

        return $items;
    }

    private function stateOf(CarbonImmutable $date, ?Creative $creative, CarbonImmutable $today): ?string
    {
        if ($creative?->status === S::Published) {
            return null;
        }
        if ($date->lt($today)) {
            return 'late';
        }

        return $creative?->hasStatus(S::Approved) ? null : 'at_risk';
    }

    /**
     * What needs the Lead, most urgent first.
     *
     * @return list<array{tone: string, icon: string, title: string, detail: ?string, url: string}>
     */
    public function tasks(Collection $clients, array $deadlines): array
    {
        $tasks = [];

        // 1. Approvals waiting
        $awaiting = Creative::where('status', S::AwaitingApproval->value)->whereHas('client', fn ($q) => $q->active());
        if ($count = $awaiting->count()) {
            $first = (clone $awaiting)->orderBy('date')->first();
            $tasks[] = [
                'tone' => 'warning', 'icon' => 'clipboard-check',
                'title' => $count === 1 ? 'كرييتف واحد مستني بصتك الأخيرة' : "{$count} كرييتفس مستنية بصتك الأخيرة",
                'detail' => 'أقربهم يوم '.$first->date->translatedFormat('l j F'),
                'url' => route('approvals.index'),
            ];
        }

        // 1b. Designers' designs waiting
        $designs = Design::where('status', DesignStatus::AwaitingApproval->value)->whereHas('client', fn ($q) => $q->active())->count();
        if ($designs) {
            $tasks[] = [
                'tone' => 'warning', 'icon' => 'images',
                'title' => $designs === 1 ? 'ديزاين واحد مستني موافقتك' : "{$designs} ديزاينات مستنية موافقتك",
                'detail' => 'بتراجعها مع الكونتنت بتاعها، وبعدها الكرييتف بيروح للبصة الأخيرة',
                'url' => route('designs.index', ['tab' => 'awaiting']),
            ];
        }

        // 1c. Content Creators' texts waiting
        $contents = \App\Models\Content::where('status', \App\Enums\ContentStatus::AwaitingApproval->value)->whereHas('client', fn ($q) => $q->active())->count();
        if ($contents) {
            $tasks[] = [
                'tone' => 'warning', 'icon' => 'notebook-pen',
                'title' => $contents === 1 ? 'كونتنت واحد مستني موافقتك' : "{$contents} كونتنت مستنيين موافقتك",
                'detail' => 'بتوافق وتختار الديزاينر اللي هيشتغل عليه',
                'url' => route('contents.index', ['tab' => 'awaiting']),
            ];
        }

        // 1d. Standalone tasks delivered
        $delivered = \App\Models\Task::where('status', \App\Models\Task::SUBMITTED)->count();
        if ($delivered) {
            $tasks[] = [
                'tone' => 'warning', 'icon' => 'list-checks',
                'title' => $delivered === 1 ? 'تاسك واحد اتسلّم ومستني مراجعتك' : "{$delivered} تاسكات اتسلّمت ومستنية مراجعتك",
                'detail' => 'اقفلها أو رجّعها بسبب',
                'url' => route('tasks.index'),
            ];
        }

        // 2. Late, then at risk — one task per client
        $grouped = collect($deadlines)->groupBy(fn ($d) => $d['state'].':'.$d['client']->id);
        foreach (['late', 'at_risk'] as $state) {
            foreach ($grouped->filter(fn ($g, $key) => str_starts_with($key, $state.':')) as $items) {
                $client = $items[0]['client'];
                $empty = $items->filter(fn ($d) => $d['creative'] === null && $d['content'] === null)->count();
                $n = $items->count();
                $tasks[] = $state === 'late' ? [
                    'tone' => 'danger', 'icon' => 'clock-alert',
                    'title' => "{$client->name}: ".($n === 1 ? 'يوم متأخر' : "{$n} أيام متأخرة"),
                    'detail' => 'فاتت ولسه ما اتنشرتش'.($empty ? " ({$empty} من غير كونتنت خالص)" : ''),
                    'url' => route('clients.show', ['client' => $client->id, 'view' => 'list', 'status' => 'late']),
                ] : [
                    'tone' => 'warning', 'icon' => 'triangle-alert',
                    'title' => "{$client->name}: ".($n === 1 ? 'يوم قرّب ولسه' : "{$n} أيام قرّبت ولسه"),
                    'detail' => 'أقرب يوم '.$items[0]['date']->translatedFormat('l j F').' — '.($empty === $n ? 'مفيش كونتنت' : ($empty ? "{$empty} من غير كونتنت والباقي لسه ما اتوافقش" : 'لسه ما اتوافقش')),
                    'url' => route('clients.show', ['client' => $client->id, 'month' => $items[0]['date']->format('Y-m')]),
                ];
            }
        }

        // 3. Month end: next month's plans repeat unless changed
        if ($this->reminder->isDue() && $clients->isNotEmpty()) {
            $tasks[] = [
                'tone' => 'info', 'icon' => 'calendar-clock',
                'title' => 'راجع خطط شهر '.PlanScheduler::currentMonth()->addMonth()->translatedFormat('F'),
                'detail' => 'فاضل '.$this->reminder->daysLeft().' أيام على آخر الشهر. لو ما غيّرتش، الخطط هتتكرر زي ما هي.',
                'url' => route('clients.index'),
            ];
        }

        // 4. Client setup gaps
        foreach ($clients as $client) {
            $missing = [];
            $team = $client->members->where('active', true);
            if ($team->filter(fn ($m) => $m->pivot->role === Role::ContentCreator->value)->isEmpty()) {
                $missing[] = 'كونتنت كرييتور';
            }
            if ($team->filter(fn ($m) => $m->pivot->role === Role::Designer->value)->isEmpty()) {
                $missing[] = 'ديزاينر';
            }
            if ($team->filter(fn ($m) => $m->pivot->role === Role::Moderator->value)->isEmpty()) {
                $missing[] = 'مودريتور';
            }
            if ($client->platforms->isEmpty()) {
                $missing[] = 'منصات';
            } elseif (! $client->pagesAllReady()) {
                $missing[] = 'صفحات السوشيال';
            }
            if ($links = $client->missingLinks()) {
                $missing[] = count($links) === 1 ? 'لينك '.$links[0] : count($links).' لينكات ملفات';
            }
            if ($missing) {
                $tasks[] = [
                    'tone' => 'neutral', 'icon' => 'settings-2',
                    'title' => "{$client->name}: ناقصه ".implode('، ', $missing),
                    'detail' => null,
                    'url' => route('clients.show', $client),
                ];
            }
        }

        return $tasks;
    }
}
