<?php

namespace App\Livewire\Concerns;

use App\Enums\CreativeStatus;
use App\Models\Creative;
use App\Services\CreativeWorkflow;
use Livewire\Attributes\Locked;

/**
 * Moderator's "confirm publish" and the Lead's "undo publish", shared by the publishing
 * queue and the creative modal on the client page. The component says which creative is
 * open and what happens after the action.
 */
trait PublishesCreatives
{
    /** Lead's optional note when undoing a publish. */
    public string $unpublishNote = '';

    public bool $unpublishing = false;

    /** Link of the published post per platform: platform id => url. @var array<int|string, string> */
    public array $postUrls = [];

    /** CreativeWorkflow::version() when the creative was opened, so publishing stale content is refused. */
    #[Locked]
    public ?int $publishVersion = null;

    abstract protected function publishTarget(): ?Creative;

    abstract protected function afterPublish(Creative $creative, string $action): void;

    protected function startPublish(Creative $creative): void
    {
        $this->reset('unpublishNote', 'unpublishing');
        // Links given before (e.g. published, then undone) are filled in again.
        $this->postUrls = $creative->posts()->pluck('url', 'platform_id')->map(fn ($u) => (string) $u)->all();
        $this->publishVersion = app(CreativeWorkflow::class)->version($creative);
    }

    public function canPublish(): bool
    {
        $creative = $this->publishTarget();

        return $creative !== null && app(CreativeWorkflow::class)->canPublish(auth()->user(), $creative);
    }

    /** It's in the Moderator's queue but not first: publish the one before it first. */
    public function publishLocked(): bool
    {
        $creative = $this->publishTarget();

        return $creative !== null && $this->canPublish()
            && ! app(\App\Services\TaskQueue::class)->isNext(auth()->user(), 'publish:'.$creative->id);
    }

    public function canUnpublish(): bool
    {
        $creative = $this->publishTarget();

        return $creative !== null && auth()->user()->isLead() && $creative->status === CreativeStatus::Published;
    }

    public function publishCreative(CreativeWorkflow $workflow): void
    {
        $creative = $this->publishTarget();
        abort_unless($creative, 404);

        $this->resetValidation();
        $creative = $workflow->publish($creative, auth()->user(), $this->publishVersion, $this->postUrls);
        $this->afterPublish($creative, 'published');
    }

    public function unpublishCreative(CreativeWorkflow $workflow): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        $creative = $this->publishTarget();
        abort_unless($creative, 404);

        $this->validate(['unpublishNote' => ['nullable', 'string', 'max:2000']], [], ['unpublishNote' => 'السبب']);

        $creative = $workflow->unpublish($creative, auth()->user(), $this->unpublishNote);
        $this->afterPublish($creative, 'unpublished');
    }
}
