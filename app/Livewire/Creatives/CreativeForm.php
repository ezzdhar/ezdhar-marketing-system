<?php

namespace App\Livewire\Creatives;

use App\Enums\CreativeStatus;
use App\Livewire\Concerns\PublishesCreatives;
use App\Livewire\Concerns\ReviewsCreatives;
use App\Models\Client;
use App\Models\Creative;
use App\Models\Slot;
use App\Services\CreativeWorkflow;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal to add, edit, submit or delete a creative of one client. Opens read-only for
 * anyone who can see the client but may not edit (Lead, Moderators, published creatives).
 * The Lead can approve or request edits from here too; a Moderator can confirm publishing
 * and the Lead can undo it.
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

    #[Locked]
    public ?int $slotId = null;

    public string $date = '';

    public string $title = '';

    public string $design_link = '';

    public string $caption = '';

    public string $tov = '';

    public string $notes = '';

    /** A Designer's approved design picked for this creative ('' = the Admin's own link). */
    public int|string $design_id = '';

    public bool $confirmDelete = false;

    public function boot(): void
    {
        abort_unless(auth()->user()->hasRole('lead', 'admin', 'moderator'), 403);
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
            ? Creative::with(['events.user', 'admin', 'publisher', 'slot', 'client.platforms'])->where('client_id', $this->clientId)->findOrFail($this->creativeId)
            : null;
    }

    #[On('open-creative')]
    public function open(?int $id = null, ?int $slotId = null, ?string $date = null): void
    {
        $this->resetValidation();
        $this->reset('creativeId', 'slotId', 'date', 'title', 'design_link', 'caption', 'tov', 'notes', 'design_id', 'confirmDelete', 'reason', 'rejecting', 'reviewVersion', 'unpublishNote', 'unpublishing', 'publishVersion');
        unset($this->creative);
        $workflow = app(CreativeWorkflow::class);

        if ($id) {
            $creative = Creative::where('client_id', $this->clientId)->find($id);
            if (! $creative) {
                $this->dispatch('toast', message: 'الكرييتف ده مش موجود. يمكن اتمسح.', type: 'error');

                return;
            }
            $this->creativeId = $creative->id;
            $this->slotId = $creative->slot_id;
            $this->startReview($creative);
            $this->startPublish($creative);
            $this->date = $creative->date->toDateString();
            foreach (CreativeWorkflow::FIELDS as $key) {
                $this->{$key} = (string) $creative->{$key};
            }
            $this->design_id = $creative->design_id ?? '';
        } else {
            abort_unless($workflow->canCreate(auth()->user(), $this->client), 403);

            if ($slotId) {
                $slot = Slot::where('client_id', $this->clientId)->findOrFail($slotId);
                if ($slot->creative()->exists()) {
                    $this->open($slot->creative->id);

                    return;
                }
                $this->slotId = $slot->id;
                $this->date = $slot->date->toDateString();
            } else {
                $this->date = $this->safeDate($date)?->toDateString() ?? $this->defaultExtraDate();
            }
            $this->tov = (string) $this->client->default_tov;
        }

        $this->show = true;
    }

    public function canEdit(): bool
    {
        $workflow = app(CreativeWorkflow::class);

        return $this->creative
            ? $workflow->canEdit(auth()->user(), $this->creative)
            : $workflow->canCreate(auth()->user(), $this->client);
    }

    /** Approved designs of this client nobody used yet, plus the one this creative uses. */
    #[Computed]
    public function designs()
    {
        return app(CreativeWorkflow::class)->availableDesigns($this->client, $this->creative?->design_id);
    }

    /** Picking a design fills the design link (and the title, if empty). */
    public function updatedDesignId(): void
    {
        $design = $this->design_id !== '' ? $this->designs->firstWhere('id', (int) $this->design_id) : null;
        if (! $design) {
            $this->design_id = '';
            $this->design_link = '';

            return;
        }
        $this->design_link = $design->link;
        if (trim($this->title) === '') {
            $this->title = $design->title;
        }
        if (trim($this->caption) === '' && $design->content) {
            $this->caption = $design->content->body;
        }
        $this->resetValidation('design_link');
    }

    public function isExtra(): bool
    {
        return $this->slotId === null;
    }

    protected function rules(bool $submit = false): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'design_link' => [$submit ? 'required' : 'nullable', 'url:https,http', 'max:500'],
            'caption' => ['nullable', 'string', 'max:5000'],
            'tov' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'design_id' => ['nullable', 'integer'],
            'date' => $this->isExtra() ? ['required', 'date'] : ['nullable'],
        ];
    }

    protected function messages(): array
    {
        return ['design_link.required' => 'لينك الديزاين مطلوب قبل الإرسال، هو ده الكرييتف نفسه.'];
    }

    protected function validationAttributes(): array
    {
        return ['title' => 'العنوان', 'design_link' => 'لينك الديزاين', 'caption' => 'الكابشن', 'tov' => 'الـ TOV', 'notes' => 'الملاحظات', 'date' => 'اليوم'];
    }

    /** Save as is (draft stays draft; an approved creative goes back to approval). */
    public function save(CreativeWorkflow $workflow): void
    {
        $this->persist($workflow, submit: false);
    }

    /** Save and send to the Lead. */
    public function submit(CreativeWorkflow $workflow): void
    {
        $this->persist($workflow, submit: true);
    }

    private function persist(CreativeWorkflow $workflow, bool $submit): void
    {
        abort_unless($this->canEdit(), 403);
        $this->validate($this->rules($submit));

        $user = auth()->user();
        $data = $this->only(CreativeWorkflow::FIELDS) + ['design_id' => $this->design_id !== '' ? (int) $this->design_id : null];
        $date = $this->isExtra() ? CarbonImmutable::parse($this->date)->startOfDay() : null;
        $wasApproved = $this->creative?->status === CreativeStatus::Approved;

        $creative = $this->creative
            ? $workflow->update($this->creative, $user, $data, $date)
            : $workflow->create($this->client, $user, $data, $this->slotId ? Slot::findOrFail($this->slotId) : null, $date);

        if ($submit && $creative->hasStatus(CreativeStatus::Draft, CreativeStatus::NeedsEdits)) {
            $creative = $workflow->submit($creative, $user);
        }

        $this->show = false;
        $this->dispatch('creative-saved', id: $creative->id);
        $this->dispatch('toast', message: match (true) {
            $wasApproved && $creative->status === CreativeStatus::AwaitingApproval => 'اتحفظ ورجع للموافقة تاني، واتشال من قايمة النشر.',
            $submit => 'اتبعت للموافقة',
            default => 'اتحفظ',
        });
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
        $this->dispatch('toast', message: $decision === 'approved' ? 'اتوافق عليه وراح لقايمة النشر' : 'اتبعت طلب التعديل للأدمن');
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

    private function safeDate(?string $value): ?CarbonImmutable
    {
        try {
            return $value ? CarbonImmutable::createFromFormat('!Y-m-d', $value, config('app.timezone')) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function defaultExtraDate(): string
    {
        return \App\Services\PlanScheduler::today()->toDateString();
    }

    public function render()
    {
        return view('livewire.creatives.creative-form', [
            'editable' => $this->show && $this->canEdit(),
            'canDelete' => $this->creative && app(CreativeWorkflow::class)->canDelete(auth()->user(), $this->creative),
        ]);
    }
}
