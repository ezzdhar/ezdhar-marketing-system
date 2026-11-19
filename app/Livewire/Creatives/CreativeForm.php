<?php

namespace App\Livewire\Creatives;

use App\Enums\CreativeStatus;
use App\Livewire\Concerns\PublishesCreatives;
use App\Livewire\Concerns\ReviewsCreatives;
use App\Models\Client;
use App\Models\Creative;
use App\Services\CreativeWorkflow;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * A creative of one client, in a modal: the Lead's final look (approve, send back to the
 * writer or the Designer, or touch it up), the Moderator's publishing, and read-only details
 * for everyone who can see the client. Creatives are made from contents (no "new" here).
 */
class CreativeForm extends Component
{
    use PublishesCreatives;
    use ReviewsCreatives;

    #[Locked]
    public int $clientId;

    public bool $show = false;

    #[Locked]
    public ?int $creativeId = null;

    /** The Lead switched to touching up the fields. */
    public bool $editing = false;

    public string $date = '';

    public string $title = '';

    public string $design_link = '';

    public string $caption = '';

    public string $tov = '';

    public string $notes = '';

    public bool $confirmDelete = false;

    public function boot(): void
    {
        abort_unless(auth()->user()->hasRole('lead', 'moderator'), 403);
        abort_unless(Client::findOrFail($this->clientId)->isVisibleTo(auth()->user()), 403);
    }

    #[Computed]
    public function client(): Client
    {
        return Client::findOrFail($this->clientId);
    }

    #[Computed]
    public function creative(): ?Creative
    {
        return $this->creativeId
            ? Creative::with(['events.user', 'content.writer', 'content.designer', 'design.designer', 'publisher', 'slot', 'client.platforms'])->where('client_id', $this->clientId)->findOrFail($this->creativeId)
            : null;
    }

    #[On('open-creative')]
    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $this->reset('creativeId', 'editing', 'date', 'title', 'design_link', 'caption', 'tov', 'notes', 'confirmDelete', 'reason', 'rejecting', 'returnTo', 'reviewVersion', 'unpublishNote', 'unpublishing', 'publishVersion');
        unset($this->creative);

        $creative = $id ? Creative::where('client_id', $this->clientId)->find($id) : null;
        if (! $creative) {
            $this->dispatch('toast', message: 'الكرييتف ده مش موجود. يمكن اتمسح.', type: 'error');

            return;
        }
        $this->creativeId = $creative->id;
        $this->startReview($creative);
        $this->startPublish($creative);
        $this->fillFields($creative);
        $this->show = true;
    }

    private function fillFields(Creative $creative): void
    {
        $this->date = $creative->date->toDateString();
        foreach (CreativeWorkflow::FIELDS as $key) {
            $this->{$key} = (string) $creative->{$key};
        }
    }

    public function canEdit(): bool
    {
        return $this->creative !== null && app(CreativeWorkflow::class)->canEdit(auth()->user(), $this->creative);
    }

    public function startEditing(): void
    {
        abort_unless($this->canEdit(), 403);
        $this->resetValidation();
        $this->fillFields($this->creative);
        $this->editing = true;
    }

    protected function rules(): array
    {
        $legacyExtra = $this->creative?->content_id === null && $this->creative?->isExtra();

        return [
            'title' => ['required', 'string', 'max:150'],
            'design_link' => ['required', 'url:https,http', 'max:500'],
            'caption' => ['nullable', 'string', 'max:5000'],
            'tov' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'date' => $legacyExtra ? ['required', 'date'] : ['nullable'],
        ];
    }

    protected function validationAttributes(): array
    {
        return ['title' => 'العنوان', 'design_link' => 'لينك الديزاين', 'caption' => 'الكابشن', 'tov' => 'الـ TOV', 'notes' => 'الملاحظات', 'date' => 'اليوم'];
    }

    public function save(CreativeWorkflow $workflow): void
    {
        abort_unless($this->canEdit(), 403);
        $this->validate();

        $wasApproved = $this->creative->status === CreativeStatus::Approved;
        $date = $this->creative->content_id === null && $this->creative->isExtra() ? CarbonImmutable::parse($this->date)->startOfDay() : null;
        $creative = $workflow->update($this->creative, auth()->user(), $this->only(CreativeWorkflow::FIELDS), $date);

        $this->editing = false;
        unset($this->creative);
        $this->startReview($creative);
        $this->startPublish($creative);
        $this->dispatch('creative-saved', id: $creative->id);
        $this->dispatch('toast', message: $wasApproved && $creative->status === CreativeStatus::AwaitingApproval ? 'اتحفظ ورجع للبصة الأخيرة، واتشال من قايمة النشر.' : 'اتحفظ');
    }

    public function delete(CreativeWorkflow $workflow): void
    {
        abort_unless($this->creative, 404);
        $workflow->delete($this->creative, auth()->user());

        $this->show = false;
        $this->dispatch('creative-saved', id: null);
        $this->dispatch('toast', message: 'اتمسحت المسودة');
    }

    protected function reviewTarget(): ?Creative
    {
        return $this->creative;
    }

    protected function afterReview(Creative $creative, string $decision): void
    {
        $this->show = false;
        $this->dispatch('creative-saved', id: $creative->id);
        $this->dispatch('toast', message: $decision === 'approved' ? 'اتوافق عليه وراح لقايمة النشر' : 'رجع للتعديل');
    }

    protected function publishTarget(): ?Creative
    {
        return $this->creative;
    }

    protected function afterPublish(Creative $creative, string $action): void
    {
        $this->show = false;
        $this->dispatch('creative-saved', id: $creative->id);
        $this->dispatch('toast', message: $action === 'published' ? 'اتسجل إنه اتنشر' : 'اتلغى النشر ورجع لقايمة النشر');
    }

    public function render()
    {
        return view('livewire.creatives.creative-form', [
            'editable' => $this->show && $this->editing && $this->canEdit(),
            'canDelete' => $this->creative && app(CreativeWorkflow::class)->canDelete(auth()->user(), $this->creative),
        ]);
    }
}
