<?php

namespace App\Livewire\Concerns;

use App\Enums\CreativeStatus;
use App\Models\Creative;
use App\Services\CreativeWorkflow;
use Livewire\Attributes\Locked;

/**
 * Lead's approve / request-edits actions, shared by the approvals inbox and the creative
 * modal on the client page. The component says which creative is under review and what
 * happens after a decision.
 */
trait ReviewsCreatives
{
    public string $reason = '';

    public bool $rejecting = false;

    /** CreativeWorkflow::version() when the review opened, so a decision on stale content is refused. */
    #[Locked]
    public ?int $reviewVersion = null;

    abstract protected function reviewTarget(): ?Creative;

    abstract protected function afterReview(Creative $creative, string $decision): void;

    protected function startReview(Creative $creative): void
    {
        $this->reset('reason', 'rejecting');
        $this->reviewVersion = app(CreativeWorkflow::class)->version($creative);
    }

    public function canReview(): bool
    {
        $creative = $this->reviewTarget();

        return $creative !== null && auth()->user()->isLead() && $creative->status === CreativeStatus::AwaitingApproval;
    }

    public function approveCreative(CreativeWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        $creative = $this->reviewTarget();
        abort_unless($creative, 404);

        $creative = $workflow->approve($creative, auth()->user(), $this->reviewVersion);
        $this->afterReview($creative, 'approved');
    }

    public function rejectCreative(CreativeWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        $creative = $this->reviewTarget();
        abort_unless($creative, 404);

        $this->validate(
            ['reason' => ['required', 'string', 'max:2000']],
            ['reason.required' => 'اكتب سبب طلب التعديل، عشان الأدمن يعرف يعدّل إيه.'],
            ['reason' => 'السبب'],
        );

        $creative = $workflow->reject($creative, auth()->user(), $this->reason, $this->reviewVersion);
        $this->afterReview($creative, 'rejected');
    }
}
