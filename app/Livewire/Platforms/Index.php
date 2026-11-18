<?php

namespace App\Livewire\Platforms;

use App\Models\Platform;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Lead-only: the social platforms the agency works on. Clients pick from the active ones.
 * Platforms are switched off rather than deleted, so past clients and creatives keep their history.
 */
class Index extends Component
{
    public string $newName = '';

    public ?int $editingId = null;

    public string $editingName = '';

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
