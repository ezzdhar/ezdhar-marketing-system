<?php

namespace App\Livewire\Approvals;

use App\Enums\CreativeStatus as S;
use App\Livewire\Concerns\ReviewsCreatives;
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
 * Lead: the approvals inbox. Reviews one creative at a time (design, caption, TOV, history),
 * approves or asks for edits with a reason, and moves on to the next one.
 * Admin: where their clients' creatives stand — sent back for edits, waiting, approved.
 */
class Index extends Component
{
    use ReviewsCreatives;

    /** Tabs per role, in display order. The first is the default. */
    private const TABS = [
        'lead' => ['awaiting' => 'مستني موافقتك', 'needs_edits' => 'رجع للتعديل', 'approved' => 'اتوافق عليه'],
        'admin' => ['needs_edits' => 'محتاج تعديل', 'awaiting' => 'مستني الموافقة', 'approved' => 'اتوافق عليه'],
    ];

    private const STATUS_OF = ['awaiting' => S::AwaitingApproval, 'needs_edits' => S::NeedsEdits, 'approved' => S::Approved];

    #[Url]
    public string $tab = '';

    #[Url(as: 'client')]
    public int|string $clientFilter = '';

    public bool $showReview = false;

    #[Locked]
    public ?int $reviewingId = null;

    public function boot(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->isLead() || $user->isAdmin()), 403);
    }

    public function mount(): void
    {
        $this->tab = array_key_exists($this->tab, $this->tabs()) ? $this->tab : array_key_first($this->tabs());
        $this->clientFilter = $this->clientOptions()->has((int) $this->clientFilter) ? (int) $this->clientFilter : '';

        // Links from "submitted" notifications open the review straight away.
        if (auth()->user()->isLead() && ($id = (int) request()->query('creative'))) {
            $this->review($id);
        }
    }

    /** @return array<string, string> */
    public function tabs(): array
    {
        return self::TABS[auth()->user()->isLead() ? 'lead' : 'admin'];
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

    /** Clients whose creatives this user may see here: all for the Lead, their own for an Admin. */
    private function scoped(): Builder
    {
        return Creative::query()
            ->whereHas('client', fn ($q) => $this->clientsHere($q))
            ->when($this->clientFilter !== '', fn ($q) => $q->where('client_id', (int) $this->clientFilter));
    }

    /** Lead: every client. Admin: the clients they are Admin on. */
    private function clientsHere(Builder $query): Builder
    {
        $user = auth()->user();

        return $user->isLead() ? $query->visibleTo($user) : $query->assignedTo($user, \App\Enums\Role::Admin);
    }

    private function forTab(string $tab): Builder
    {
        $query = $this->scoped()->where('status', self::STATUS_OF[$tab]->value);

        // Approved ones stay here until published; older approved days are the Moderators' late queue.
        return $query->orderBy('date')->orderBy('submitted_at')->orderBy('id');
    }

    #[Computed]
    public function items(): Collection
    {
        return $this->forTab($this->tab)->with(['client:id,name', 'admin:id,name', 'slot:id'])->limit(200)->get();
    }

    /** @return array<string, int> */
    #[Computed]
    public function counts(): array
    {
        $rows = $this->scoped()
            ->whereIn('status', array_map(fn ($s) => $s->value, self::STATUS_OF))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return array_map(fn (S $s) => (int) ($rows[$s->value] ?? 0), self::STATUS_OF);
    }

    /** @return Collection<int, string> id => name */
    #[Computed]
    public function clientOptions(): Collection
    {
        return $this->clientsHere(Client::query())->whereNull('archived_at')->orderBy('name')->pluck('name', 'id');
    }

    // ---- Review (Lead) -----------------------------------------------------

    #[Computed]
    public function reviewing(): ?Creative
    {
        return $this->reviewingId
            ? Creative::with(['client:id,name', 'admin:id,name', 'events.user:id,name'])->find($this->reviewingId)
            : null;
    }

    public function review(int $id): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        $creative = Creative::find($id);
        if (! $creative) {
            $this->dispatch('toast', message: 'الكرييتف ده مش موجود. يمكن اتمسح.', type: 'error');

            return;
        }

        $this->resetValidation();
        $this->reviewingId = $creative->id;
        unset($this->reviewing);
        $this->startReview($creative);
        $this->showReview = true;
    }

    protected function reviewTarget(): ?Creative
    {
        return $this->reviewing;
    }

    /** After a decision, open the next creative waiting in the same list, so the Lead can go through the inbox in one go. */
    protected function afterReview(Creative $creative, string $decision): void
    {
        unset($this->items, $this->counts);
        $message = $decision === 'approved' ? 'اتوافق عليه وراح لقايمة النشر' : 'اتبعت طلب التعديل للأدمن';

        $next = $this->forTab('awaiting')->whereKeyNot($creative->id)->first();
        if ($next && $this->showReview) {
            $this->review($next->id);
            $this->dispatch('toast', message: $message.'. ده اللي بعده.');

            return;
        }

        $this->showReview = false;
        $this->reviewingId = null;
        $this->dispatch('toast', message: $message.($next ? '' : '. خلّصت كل اللي مستني موافقتك 🎉'));
    }

    public function closeReview(): void
    {
        $this->showReview = false;
        $this->reviewingId = null;
    }

    public function render()
    {
        return view('livewire.approvals.index', [
            'isLead' => auth()->user()->isLead(),
            'today' => PlanScheduler::today(),
        ])->layout('layouts.app')->title(auth()->user()->isLead() ? 'الكرييتفز' : 'الموافقات');
    }
}
