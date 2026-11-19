<?php

namespace App\Livewire\Concerns;

use App\Enums\CreativeStatus;
use App\Models\Creative;
use App\Services\CreativeWorkflow;
use Livewire\Attributes\Locked;

/**
 * Lead's final look: approve, or send back to the writer or the Designer, shared by the approvals inbox and the creative
 * modal on the client page. The component says which creative is under review and what
 * happens after a decision.
 */
trait ReviewsCreatives
{
    public string $reason = '';

    public bool $rejecting = false;

    /** Final look: send it back to the 'writer' or the 'designer'. */
    public string $returnTo = '';

    /** CreativeWorkflow::version() when the review opened, so a decision on stale content is refused. */
    #[Locked]
    public ?int $reviewVersion = null;

    abstract protected function reviewTarget(): ?Creative;

    abstract protected function afterReview(Creative $creative, string $decision): void;

    protected function startReview(Creative $creative): void
    {
        $this->reset('reason', 'rejecting', 'returnTo');
        $this->reviewVersion = app(CreativeWorkflow::class)->version($creative);
    }

    public function canReview(): bool
    {
        $creative = $this->reviewTarget();

        if ($creative === null || ! auth()->user()->isLead()) {
            return false;
        }

        // Legacy creatives (no content) can be finished by the Lead from any unfinished state.
        return $creative->content_id
            ? $creative->status === CreativeStatus::AwaitingApproval
            : $creative->hasStatus(CreativeStatus::Draft, CreativeStatus::AwaitingApproval, CreativeStatus::NeedsEdits);
    }

    /** Can the Lead send it back (to the writer / Designer)? Only a content's creative in the final look. */
    public function canSendBack(): bool
    {
        $creative = $this->reviewTarget();

        return $this->canReview() && $creative->content_id !== null;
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
            ['reason' => ['required', 'string', 'max:2000'], 'returnTo' => ['required', 'in:writer,designer']],
            ['reason.required' => 'اكتب سبب طلب التعديل، عشان يعرفوا يعدّلوا إيه.', 'returnTo.required' => 'اختار يرجع لمين.'],
            ['reason' => 'السبب', 'returnTo' => 'يرجع لمين'],
        );

        $creative = $workflow->reject($creative, auth()->user(), $this->reason, $this->returnTo, $this->reviewVersion);
        $this->afterReview($creative, 'rejected');
    }
}
