<?php

namespace App\Livewire\Publishing;

use App\Enums\CreativeStatus as S;
use App\Enums\Role;
use App\Livewire\Concerns\PublishesCreatives;
use App\Models\Client;
use App\Models\Creative;
use App\Services\PlanScheduler;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Moderator: the publishing queue of their clients. Approved creatives for today, the late
 * ones (their day passed), the coming ones, and what was already published. Each one opens
 * with the design, the caption to copy, the client's pages, and "confirm publish".
 */
class Index extends Component
{
    use PublishesCreatives;

    public const TABS = [
        'today' => 'النهاردة',
        'late' => 'متأخر',
        'upcoming' => 'الجاي',
        'published' => 'اتنشر',
    ];

    /** How many published creatives the "published" tab lists. */
    public const PUBLISHED_LIMIT = 100;

    #[Url]
    public string $tab = '';

    #[Url(as: 'client')]
    public int|string $clientFilter = '';

    public bool $showItem = false;

    #[Locked]
    public ?int $openId = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isModerator(), 403);
    }

    public function mount(): void
    {
        $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : '';
        $this->tab = array_key_exists($this->tab, self::TABS) ? $this->tab : $this->defaultTab();

        // Links from notifications open the creative straight away.
        if ($id = (int) request()->query('creative')) {
            $this->open($id);
        }
    }

    /** Late first if anything is late, otherwise today. */
    private function defaultTab(): string
    {
        return $this->counts()['late'] > 0 && $this->counts()['today'] === 0 ? 'late' : 'today';
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'today';
        unset($this->items);
    }

    public function updatedClientFilter(): void
    {
        $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : '';
        unset($this->items, $this->counts, $this->todayPending);
    }

    /** Creatives of the active clients this Moderator is assigned to. */
    private function scoped(): Builder
    {
        return Creative::query()
            ->whereHas('client', fn ($q) => $q->assignedTo(auth()->user(), Role::Moderator))
            ->when($this->clientFilter !== '', fn ($q) => $q->where('client_id', (int) $this->clientFilter));
    }

    private function forTab(string $tab): Builder
    {
        $today = PlanScheduler::today()->toDateString();

        return match ($tab) {
            'today' => $this->scoped()->toPublish()->where('date', $today)->orderBy('approved_at')->orderBy('id'),
            'late' => $this->scoped()->toPublish()->where('date', '<', $today)->orderBy('date')->orderBy('id'),
            'upcoming' => $this->scoped()->toPublish()->where('date', '>', $today)->orderBy('date')->orderBy('id'),
            'published' => $this->scoped()->where('status', S::Published->value)->orderByDesc('published_at')->orderByDesc('id'),
        };
    }

    #[Computed]
    public function items(): Collection
    {
        $limit = $this->tab === 'published' ? self::PUBLISHED_LIMIT : 200;

        return $this->forTab($this->tab)
            ->with(['client:id,name', 'client.platforms', 'content:id,writer_id', 'content.writer:id,name', 'publisher:id,name'])
            ->limit($limit)->get();
    }

    /** @return array<string, int> waiting creatives per tab (published is not counted) */
    #[Computed]
    public function counts(): array
    {
        return [
            'today' => $this->forTab('today')->count(),
            'late' => $this->forTab('late')->count(),
            'upcoming' => $this->forTab('upcoming')->count(),
        ];
    }

    /** Today's creatives that are not approved yet: not the Moderator's to publish, but worth knowing. */
    #[Computed]
    public function todayPending(): int
    {
        return $this->scoped()
            ->where('date', PlanScheduler::today()->toDateString())
            ->whereIn('status', S::unfinishedValues())
            ->count();
    }

    /** @return Collection<int, string> id => name */
    #[Computed]
    public function clientOptions(): Collection
    {
        return Client::assignedTo(auth()->user(), Role::Moderator)->orderBy('name')->pluck('name', 'id');
    }

    // ---- One creative ------------------------------------------------------

    #[Computed]
    public function opened(): ?Creative
    {
        return $this->openId
            ? $this->scoped()->with(['client.platforms', 'content.writer:id,name', 'content.designer:id,name', 'publisher:id,name', 'events.user:id,name'])->find($this->openId)
            : null;
    }

    public function open(int $id): void
    {
        $creative = $this->scoped()->find($id);
        if (! $creative) {
            $this->dispatch('toast', message: 'الكرييتف ده مش موجود أو مش في عملائك.', type: 'error');

            return;
        }

        $this->resetValidation();
        $this->openId = $creative->id;
        unset($this->opened);
        $this->startPublish($creative);
        $this->showItem = true;
    }

    public function closeItem(): void
    {
        $this->showItem = false;
        $this->openId = null;
    }

    protected function publishTarget(): ?Creative
    {
        return $this->opened;
    }

    protected function afterPublish(Creative $creative, string $action): void
    {
        unset($this->items, $this->counts);
        $this->showItem = false;
        $this->openId = null;

        $left = $this->counts['today'] + $this->counts['late'];
        $this->dispatch('toast', message: 'اتسجل إنه اتنشر'.($left === 0 ? '. خلّصت كل منشورات النهاردة 🎉' : ''));
    }

    public function render()
    {
        return view('livewire.publishing.index', [
            'today' => PlanScheduler::today(),
        ])->layout('layouts.app')->title('المنشورات');
    }
}
