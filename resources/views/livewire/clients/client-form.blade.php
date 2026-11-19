<div>
    <x-modal wire:model="show" :title="$clientId ? 'تعديل العميل' : 'عميل جديد'" maxWidth="max-w-3xl">
        @if ($show)
        <form wire:submit="save" class="space-y-7" novalidate>
            <div class="grid gap-7 sm:grid-cols-2">
                <x-input label="اسم العميل" wire:model="name" />
                <x-input label="اسم المجال" wire:model="field" placeholder="مثال: الحج والعمرة" />
            </div>

            @foreach (\App\Models\Client::LINKS as $key => $label)
                <x-input :label="$label" type="url" wire:model="{{ $key }}" placeholder="https://" />
            @endforeach

            @unless ($clientId)
                <div class="grid gap-7 sm:grid-cols-2">
                    <x-input label="عدد الكرييتفز في الشهر" type="number" min="1" max="31" wire:model="monthly_count" />
                    <x-input label="تاريخ البدء" type="date" wire:model="start_date" hint="لو بدأت من نص الشهر، العدد كله هيتوزع على الأيام الباقية." />
                </div>
            @endunless

            <fieldset>
                <legend class="mb-3 text-sm font-semibold text-ink">المنصات</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($this->platforms as $platform)
                        @php($on = in_array($platform->id, $platformIds, true))
                        <button type="button" wire:click="toggle('platformIds', {{ $platform->id }})" aria-pressed="{{ $on ? 'true' : 'false' }}"
                            @class(['rounded-full border px-3.5 py-1.5 text-sm transition', 'border-brand bg-brand-light text-brand-dark' => $on, 'border-ink-light-active bg-white text-ink-dark-active hover:bg-ink-light' => ! $on])>
                            @if ($on)<x-lucide-check class="-mr-1 inline size-4" />@endif {{ $platform->name }}
                        </button>
                    @endforeach
                </div>
                @error('platformIds')<p class="mt-2 text-xs text-danger-dark">{{ $message }}</p>@enderror
            </fieldset>

            <div class="grid gap-7 sm:grid-cols-2">
                @foreach (['adminIds' => ['الأدمنز', $this->admins], 'moderatorIds' => ['المودريتورز', $this->moderators], 'contentCreatorIds' => ['الكونتنت كرييتورز (اختياري)', $this->contentCreators], 'designerIds' => ['الديزاينرز (اختياري)', $this->designers]] as $list => [$label, $people])
                    <fieldset>
                        <legend class="mb-3 text-sm font-semibold text-ink">{{ $label }}</legend>
                        @if ($people->isEmpty())
                            <p class="text-xs text-ink-soft">مفيش {{ str_replace(' (اختياري)', '', $label) }} لسه. ضيفهم من صفحة الموظفين.</p>
                        @else
                            <div class="flex flex-wrap gap-2">
                                @foreach ($people as $person)
                                    @php($on = in_array($person->id, $this->{$list}, true))
                                    <button type="button" wire:click="toggle('{{ $list }}', {{ $person->id }})" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                        @class(['rounded-full border px-3.5 py-1.5 text-sm transition', 'border-brand bg-brand-light text-brand-dark' => $on, 'border-ink-light-active bg-white text-ink-dark-active hover:bg-ink-light' => ! $on])>
                                        @if ($on)<x-lucide-check class="-mr-1 inline size-4" />@endif {{ $person->name }}@if ($person->specialty)<span class="text-xs opacity-70"> · {{ $person->specialty->label() }}</span>@endif
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </fieldset>
                @endforeach
            </div>

            <div class="relative">
                <label for="tov" class="absolute -top-2.5 right-4 bg-white px-1.5 text-xs text-ink-dark">الـ TOV الافتراضي (اختياري)</label>
                <textarea id="tov" wire:model="default_tov" rows="3" class="block w-full rounded-xl border border-ink-light-active px-4 py-3 text-sm focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand-light" placeholder="أسلوب الكلام مع جمهور العميل. هيظهر تلقائيًا في كل كرييتف جديد."></textarea>
            </div>

            <div class="flex gap-3">
                <x-button type="submit" class="min-w-44" loading="save">{{ $clientId ? 'حفظ' : 'إضافة العميل' }}</x-button>
                <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
            </div>
        </form>
        @endif
    </x-modal>
</div>
