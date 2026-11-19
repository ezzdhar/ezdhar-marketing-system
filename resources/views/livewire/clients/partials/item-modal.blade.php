{{-- Lead: one day's content, where it stands, and what can be done with it. --}}
@php($it = $this->item)
<x-modal wire:model="showItem" title="كونتنت اليوم" maxWidth="max-w-2xl">
    @if ($showItem && $it)
        @php([$stageLabel, $stageTone, $stageIcon] = $it->stageInfo())
        @php($stage = $it->stage())
        <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
            <span class="chip"><x-dynamic-component :component="'lucide-'.$it->type->icon()" class="me-1 size-3.5" /> {{ $it->type->label() }}</span>
            <x-badge :tone="$stageTone" :icon="$stageIcon">{{ $stageLabel }}</x-badge>
            @if ($it->isLate())<x-badge tone="danger" icon="clock-alert">متأخر</x-badge>@endif
        </div>
        <dl class="mb-6 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
            <div class="rounded-xl bg-ink-light/60 p-3"><dt class="text-xs text-ink-dark">الكونتنت كرييتور</dt><dd class="mt-0.5 font-semibold">{{ $it->writer?->name ?? '—' }}</dd></div>
            <div class="rounded-xl bg-ink-light/60 p-3"><dt class="text-xs text-ink-dark">الديزاينر</dt><dd class="mt-0.5 font-semibold">{{ $it->designer?->name ?? 'لسه' }}</dd></div>
            @if ($it->design)
                <div class="col-span-2 rounded-xl bg-ink-light/60 p-3 sm:col-span-1"><dt class="text-xs text-ink-dark">الديزاين</dt><dd class="mt-0.5"><a href="{{ $it->design->link }}" target="_blank" rel="noopener noreferrer" class="link inline-flex items-center gap-1 font-semibold">فتح <x-lucide-external-link class="size-3.5" /></a> <span class="text-xs text-ink-soft">· {{ $it->design->status->label() }}</span></dd></div>
            @endif
        </dl>

        @include('livewire.contents.partials.text', ['content' => $it])

        @error('move')<p class="mt-4 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror
        @error('designer_id')<p class="mt-4 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror

        {{-- Designer (until the design is uploaded) --}}
        @if ($it->status === \App\Enums\ContentStatus::Approved && ! $it->design)
            <form wire:submit="saveItemDesigner" class="mt-6 flex flex-wrap items-end gap-3 rounded-2xl border border-ink-light-active p-4">
                <div class="w-full max-w-xs">
                    <x-select label="الديزاينر" wire:model="itemDesignerId">
                        <option value="">اختار…</option>
                        @foreach ($this->itemDesigners() as $d)
                            <option value="{{ $d->id }}">{{ $d->name }}</option>
                        @endforeach
                    </x-select>
                </div>
                <x-button type="submit" variant="secondary" icon="user-round-cog" loading="saveItemDesigner">{{ $it->designer ? 'غيّر الديزاينر' : 'إدّيه للديزاينر' }}</x-button>
            </form>
        @endif

        {{-- Move / swap --}}
        @if ($moving)
            <form wire:submit="moveItem" class="mt-6 space-y-4 rounded-2xl border border-ink-light-active bg-cream/60 p-4" novalidate>
                <p class="text-sm font-semibold text-ink">انقله ليوم تاني</p>
                <x-select label="اليوم" wire:model.live="moveTarget">
                    <option value="">اختار…</option>
                    @foreach ($this->moveOptions() as $opt)
                        <option value="{{ $opt['value'] }}" @disabled($opt['disabled'])>{{ $opt['label'] }}</option>
                    @endforeach
                    <option value="extra">يوم إضافي (برا الخطة)…</option>
                </x-select>
                @error('moveTarget')<p class="text-xs text-danger-dark">{{ $message }}</p>@enderror
                @if ($moveTarget === 'extra')
                    <x-input label="اليوم الإضافي" type="date" wire:model="moveDate" :min="$today->toDateString()" />
                @endif
                <p class="text-xs text-ink-soft">لو اليوم عليه كونتنت، الاتنين هيتبدلوا. الكونتنت كرييتور والديزاينر هيوصلهم إشعار.</p>
                <div class="flex flex-wrap gap-3">
                    <x-button type="submit" icon="arrow-left-right" loading="moveItem">نقل</x-button>
                    <button type="button" wire:click="$set('moving', false)" class="link text-sm">رجوع</button>
                </div>
            </form>
        @endif

        <div class="mt-6 flex flex-wrap gap-3">
            @if (in_array($stage, ['final_look', 'to_publish', 'published'], true) && $it->creative)
                <x-button icon="scan-eye" wire:click="openItemCreative">{{ $stage === 'final_look' ? 'البصة الأخيرة' : 'افتح الكرييتف' }}</x-button>
            @elseif ($stage === 'final_look')
                <x-button icon="scan-eye" wire:click="makeItemCreative" loading="makeItemCreative">البصة الأخيرة</x-button>
            @elseif ($stage === 'awaiting_approval')
                <x-button icon="eye" :href="route('contents.index', ['content' => $it->id])">راجع الكونتنت</x-button>
            @elseif ($stage === 'design_review')
                <x-button icon="eye" :href="route('designs.index', ['design' => $it->design->id])">راجع الكونتنت والديزاين</x-button>
            @endif
            @if (! $moving && $stage !== 'published' && ! $client->isArchived())
                <x-button variant="secondary" icon="arrow-left-right" wire:click="$set('moving', true)">غيّر اليوم / بدّل</x-button>
            @endif
            @if ($it->status === \App\Enums\ContentStatus::Requested)
                <x-button variant="danger-outline" icon="x" wire:click="cancelItemRequest" loading="cancelItemRequest" wire:confirm="تلغي طلب الكونتنت ده؟">إلغاء الطلب</x-button>
            @endif
            <x-button variant="neutral" x-on:click="open = false">قفل</x-button>
        </div>

        @include('livewire.contents.partials.history', ['events' => $it->events])
    @endif
</x-modal>
