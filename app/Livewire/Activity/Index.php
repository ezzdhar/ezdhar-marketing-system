<?php

namespace App\Livewire\Activity;

use App\Models\Client;
use App\Models\CreativeEvent;
use App\Models\User;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Lead-only: the full history of every creative, newest first, filterable. */
class Index extends Component
{
    use WithPagination;

    public const PER_PAGE = 30;

    /** Filter groups shown to the Lead → event types. */
    public const TYPES = [
        'submitted' => ['إرسال للموافقة', ['submitted', 'resubmitted', 'edited_after_approval']],
        'approved' => ['موافقة', ['approved']],
        'rejected' => ['طلب تعديل', ['rejected']],
        'published' => ['نشر وإلغاء نشر', ['published', 'unpublished']],
        'edits' => ['إنشاء وتعديل', ['created', 'updated', 'reassigned']],
    ];

    #[Url(as: 'client')]
    public int|string $clientFilter = '';

    #[Url(as: 'user')]
    public int|string $userFilter = '';

    #[Url]
    public string $type = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->isLead(), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['clientFilter', 'userFilter', 'type'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function clientOptions()
    {
        return Client::orderBy('name')->pluck('name', 'id');
    }

    #[Computed]
    public function userOptions()
    {
        return User::orderBy('name')->pluck('name', 'id');
    }

    public function render()
    {
        $events = CreativeEvent::query()
            ->with(['user:id,name', 'creative:id,client_id,title,date', 'creative.client:id,name'])
            ->whereHas('creative')
            ->when($this->clientFilter !== '', fn ($q) => $q->whereHas('creative', fn ($c) => $c->where('client_id', (int) $this->clientFilter)))
            ->when($this->userFilter !== '', fn ($q) => $q->where('user_id', (int) $this->userFilter))
            ->when(isset(self::TYPES[$this->type]), fn ($q) => $q->whereIn('type', self::TYPES[$this->type][1]))
            ->orderByDesc('id')
            ->simplePaginate(self::PER_PAGE);

        return view('livewire.activity.index', ['events' => $events])
            ->layout('layouts.app', ['heading' => 'السجل', 'back' => route('dashboard')])
            ->title('السجل');
    }
}
