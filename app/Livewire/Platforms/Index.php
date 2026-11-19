<?php

namespace App\Livewire\Platforms;

use App\Models\Platform;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Lead-only: the social platforms the agency works on. Clients pick from the active ones.
 * A platform can be switched off (clients keep it) or deleted: deleting removes it from every
 * client that uses it, with its page link there.
 */
class Index extends Component
{
    public string $newName = '';

    public ?int $editingId = null;

    public string $editingName = '';

    public ?int $deletingId = null;

    public bool $showDelete = false;

    public function boot(): void
    {
        abort_unless(auth()->user()?->isLead(), 403);
    }

    #[Computed]
    public function platforms()
    {
        return Platform::ordered()->get();
    }

    public function add(): void
    {
        $data = $this->validate(['newName' => ['required', 'string', 'max:60', Rule::unique('platforms', 'name')]], [], ['newName' => 'اسم المنصة']);

        Platform::create(['name' => trim($data['newName']), 'sort' => (Platform::max('sort') ?? 0) + 1]);
        $this->reset('newName');
        unset($this->platforms);
        $this->dispatch('toast', message: 'تم إضافة المنصة');
    }

    public function startEdit(int $id): void
    {
        $this->resetValidation();
        $this->editingId = $id;
        $this->editingName = Platform::findOrFail($id)->name;
    }

    public function saveEdit(): void
    {
        $this->validate(['editingName' => ['required', 'string', 'max:60', Rule::unique('platforms', 'name')->ignore($this->editingId)]], [], ['editingName' => 'اسم المنصة']);

        Platform::findOrFail($this->editingId)->update(['name' => trim($this->editingName)]);
        $this->reset('editingId', 'editingName');
        unset($this->platforms);
    }

    public function toggle(int $id): void
    {
        $platform = Platform::findOrFail($id);
        $platform->update(['active' => ! $platform->active]);
        unset($this->platforms);
        $this->dispatch('toast', message: $platform->active ? 'تم تفعيل '.$platform->name : 'تم إيقاف '.$platform->name);
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = Platform::findOrFail($id)->id;
        unset($this->deleting);
        $this->showDelete = true;
    }

    /** @return array{platform: Platform, clients: \Illuminate\Support\Collection}|null */
    #[Computed]
    public function deleting(): ?array
    {
        $platform = $this->deletingId ? Platform::find($this->deletingId) : null;

        return $platform ? [
            'platform' => $platform,
            'clients' => \App\Models\Client::whereHas('platforms', fn ($q) => $q->whereKey($platform->id))->orderBy('name')->pluck('name'),
        ] : null;
    }

    public function delete(): void
    {
        $platform = Platform::findOrFail($this->deletingId);
        \Illuminate\Support\Facades\DB::transaction(function () use ($platform) {
            \Illuminate\Support\Facades\DB::table('client_platform')->where('platform_id', $platform->id)->delete();
            $platform->delete();
        });

        $this->reset('deletingId', 'showDelete');
        unset($this->platforms, $this->deleting);
        $this->dispatch('toast', message: 'اتمسحت '.$platform->name);
    }

    public function move(int $id, string $direction): void
    {
        $list = Platform::ordered()->get()->values();
        $index = $list->search(fn ($p) => $p->id === $id);
        $swap = $direction === 'up' ? $index - 1 : $index + 1;

        if ($index === false || ! isset($list[$swap])) {
            return;
        }

        [$list[$index], $list[$swap]] = [$list[$swap], $list[$index]];
        $list->each(fn ($p, $i) => $p->update(['sort' => $i + 1]));
        unset($this->platforms);
    }

    public function render()
    {
        return view('livewire.platforms.index')
            ->layout('layouts.app')
            ->title('المنصات');
    }
}
