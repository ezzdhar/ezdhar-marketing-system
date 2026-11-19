<div class="max-w-3xl">
    <x-page-header title="المنصات" subtitle="المنصات اللي الشركة شغالة عليها. لما تضيف عميل هتختار منصاته من القائمة دي." />

    <form wire:submit="add" class="card mb-6 flex items-start gap-3 p-5" novalidate>
        <x-input class="flex-1" label="منصة جديدة" wire:model="newName" name="newName" placeholder="مثال: Telegram" />
        <x-button type="submit" icon="plus" size="lg" loading="add">إضافة</x-button>
    </form>

    <ul class="card divide-y divide-ink-light">
        @foreach ($this->platforms as $platform)
            <li wire:key="p-{{ $platform->id }}" class="flex items-center gap-3 px-4 py-3 sm:px-6">
                <div class="flex flex-col">
                    <button type="button" wire:click="move({{ $platform->id }}, 'up')" @disabled($loop->first) class="rounded p-0.5 text-ink-muted hover:text-ink disabled:opacity-30" aria-label="لفوق"><x-lucide-chevron-up class="size-4" /></button>
                    <button type="button" wire:click="move({{ $platform->id }}, 'down')" @disabled($loop->last) class="rounded p-0.5 text-ink-muted hover:text-ink disabled:opacity-30" aria-label="لتحت"><x-lucide-chevron-down class="size-4" /></button>
                </div>

                @if ($editingId === $platform->id)
                    <form wire:submit="saveEdit" class="flex flex-1 items-start gap-2" novalidate>
                        <x-input class="flex-1" label="اسم المنصة" wire:model="editingName" name="editingName" autofocus />
                        <x-button type="submit" size="sm" class="mt-2.5">حفظ</x-button>
                        <x-button variant="neutral" size="sm" class="mt-2.5" wire:click="$set('editingId', null)">إلغاء</x-button>
                    </form>
                @else
                    <p @class(['flex-1 text-sm font-semibold', 'text-ink' => $platform->active, 'text-ink-muted line-through' => ! $platform->active])>{{ $platform->name }}</p>
                    @unless ($platform->active)<x-badge>موقوفة</x-badge>@endunless
                    <x-button variant="ghost" size="sm" icon="pencil" wire:click="startEdit({{ $platform->id }})" aria-label="تعديل {{ $platform->name }}"><span class="hidden sm:inline">تعديل</span></x-button>
                    <button type="button" wire:click="confirmDelete({{ $platform->id }})" class="rounded-lg p-2 text-danger-dark hover:bg-danger-light" aria-label="مسح {{ $platform->name }}" title="مسح"><x-lucide-trash-2 class="size-4" /></button>
                    <button type="button" role="switch" aria-checked="{{ $platform->active ? 'true' : 'false' }}" aria-label="{{ $platform->active ? 'إيقاف' : 'تفعيل' }} {{ $platform->name }}"
                            wire:click="toggle({{ $platform->id }})"
                            @class(['relative h-6 w-11 shrink-0 rounded-full transition', 'bg-brand' => $platform->active, 'bg-ink-light-active' => ! $platform->active])>
                        <span @class(['absolute top-0.5 size-5 rounded-full bg-white shadow transition-all', 'left-0.5' => $platform->active, 'left-[1.375rem]' => ! $platform->active])></span>
                    </button>
                @endif
            </li>
        @endforeach
    </ul>

    <x-modal wire:model="showDelete" title="مسح المنصة" maxWidth="max-w-lg">
        @if ($showDelete && ($d = $this->deleting))
            <div class="space-y-5">
                <p class="text-sm leading-relaxed text-ink-dark">هتتمسح <b>{{ $d['platform']->name }}</b> من قايمة المنصات نهائيًا.</p>
                @if ($d['clients']->isNotEmpty())
                    <div class="rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                        <p class="mb-2 font-semibold">هتتشال كمان من {{ $d['clients']->count() }} عميل، مع لينك الصفحة بتاعتها عندهم:</p>
                        <p>{{ $d['clients']->implode('، ') }}</p>
                    </div>
                    <p class="text-xs text-ink-soft">لو عايز العملاء دول يفضلوا عليها، اعمل "إيقاف" بدل المسح.</p>
                @endif
                <div class="flex gap-3">
                    <x-button variant="danger" icon="trash-2" wire:click="delete" loading="delete">مسح نهائي</x-button>
                    <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                </div>
            </div>
        @endif
    </x-modal>
</div>
