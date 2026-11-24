<?php

namespace App\Livewire\Suggestions;

use App\Enums\Role;
use App\Models\Suggestion;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Suggestions for the system.
 *  Everyone:  send one (text + optional screenshot) and follow their own.
 *  Developer: the only one who sees all of them; marks each one's status and can reply.
 */
class Index extends Component
{
    use WithFileUploads;

    public string $body = '';

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $image = null;

    #[Url]
    public string $status = '';

    // Developer: one suggestion
    public bool $showItem = false;

    #[Locked]
    public ?int $openId = null;

    public string $newStatus = 'seen';

    public string $reply = '';

    private function isDeveloper(): bool
    {
        return auth()->user()->hasRole(Role::Developer);
    }

    public function mount(): void
    {
        $this->status = array_key_exists($this->status, Suggestion::STATUSES) ? $this->status : '';
        if ($this->isDeveloper() && ($id = (int) request()->query('suggestion'))) {
            $this->open($id);
        }
    }

    // ---- Everyone ---------------------------------------------------------------

    public function send(Notifier $notifier): void
    {
        abort_if($this->isDeveloper(), 403);
        $this->validate([
            'body' => ['required', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'max:5120'],
        ], [
            'body.required' => 'اكتب اقتراحك.',
            'image.image' => 'الملف لازم يكون صورة.',
            'image.max' => 'الصورة أكبر من 5 ميجا.',
        ]);

        $path = $this->image?->store('suggestions', 'local');
        $suggestion = Suggestion::create(['user_id' => auth()->id(), 'body' => trim($this->body), 'image_path' => $path, 'status' => 'new']);

        $notifier->send(
            User::withRole(Role::Developer)->active()->get(),
            'suggestion_new',
            auth()->user()->name.' بعت اقتراح: '.\Illuminate\Support\Str::limit($suggestion->body, 100),
            route('suggestions.index', ['suggestion' => $suggestion->id]),
        );

        $this->reset('body', 'image');
        unset($this->mine);
        $this->dispatch('toast', message: 'اتبعت الاقتراح، شكرًا 💡');
    }

    public function removeImage(): void
    {
        $this->image = null;
        $this->resetValidation('image');
    }

    #[Computed]
    public function mine(): Collection
    {
        return Suggestion::where('user_id', auth()->id())->latest()->limit(50)->get();
    }

    // ---- Developer ------------------------------------------------------------------

    #[Computed]
    public function suggestions(): Collection
    {
        abort_unless($this->isDeveloper(), 403);

        return Suggestion::with('user:id,name')
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest()->limit(300)->get();
    }

    /** @return array<string, int> */
    #[Computed]
    public function counts(): array
    {
        $rows = Suggestion::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

        return ['' => (int) $rows->sum()] + collect(Suggestion::STATUSES)->map(fn ($s, $key) => (int) ($rows[$key] ?? 0))->all();
    }

    public function setStatus(string $status): void
    {
        $this->status = array_key_exists($status, Suggestion::STATUSES) ? $status : '';
        unset($this->suggestions);
    }

    #[Computed]
    public function opened(): ?Suggestion
    {
        return $this->openId ? Suggestion::with('user')->find($this->openId) : null;
    }

    public function open(int $id): void
    {
        abort_unless($this->isDeveloper(), 403);
        $s = Suggestion::findOrFail($id);
        if ($s->status === 'new') {
            $s->update(['status' => 'seen']);
            unset($this->suggestions, $this->counts);
        }
        $this->openId = $s->id;
        $this->newStatus = $s->status;
        $this->reply = (string) $s->reply;
        $this->resetValidation();
        unset($this->opened);
        $this->showItem = true;
    }

    public function saveReply(Notifier $notifier): void
    {
        abort_unless($this->isDeveloper() && $this->opened, 403);
        $this->validate([
            'newStatus' => ['required', Rule::in(array_keys(Suggestion::STATUSES))],
            'reply' => ['nullable', 'string', 'max:3000'],
        ]);
        $s = $this->opened;
        $changed = $s->status !== $this->newStatus || (string) $s->reply !== trim($this->reply);
        $s->update(['status' => $this->newStatus, 'reply' => trim($this->reply) ?: null, 'replied_by' => auth()->id()]);

        if ($changed && $s->user) {
            $notifier->send($s->user, 'suggestion_reply', 'اقتراحك بقى "'.$s->statusInfo()[0].'"'.($s->reply ? ': '.\Illuminate\Support\Str::limit($s->reply, 100) : ''), route('suggestions.index'));
        }

        $this->showItem = false;
        unset($this->suggestions, $this->counts);
        $this->dispatch('toast', message: 'اتحفظ');
    }

    public function deleteSuggestion(): void
    {
        abort_unless($this->isDeveloper() && $this->opened, 403);
        if ($this->opened->image_path) {
            Storage::disk('local')->delete($this->opened->image_path);
        }
        $this->opened->delete();
        $this->showItem = false;
        unset($this->suggestions, $this->counts);
        $this->dispatch('toast', message: 'اتمسح الاقتراح');
    }

    public function render()
    {
        return view('livewire.suggestions.index', ['isDeveloper' => $this->isDeveloper()])
            ->layout('layouts.app')->title($this->isDeveloper() ? 'الاقتراحات' : 'اقتراح للسيستم');
    }
}
