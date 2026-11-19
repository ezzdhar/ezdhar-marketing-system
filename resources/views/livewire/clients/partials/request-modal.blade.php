{{-- Lead: ask a writer (and a Designer) for a content on a day. --}}
<x-modal wire:model="showRequest" :title="$requestSlotId ? 'اطلب كونتنت لبوست الخطة' : 'اطلب كونتنت إضافي'" maxWidth="max-w-xl">
    @if ($showRequest)
        @php($writers = $this->requestWriters())
        <form wire:submit="saveRequest" class="space-y-6" novalidate>
            @if ($requestSlotId)
                <p class="inline-flex items-center gap-1.5 text-sm"><x-lucide-calendar-days class="size-4 text-ink-dark" /> بوست الخطة · <b>{{ \Carbon\CarbonImmutable::parse($requestDate)->translatedFormat('l j F') }}</b></p>
            @else
                <x-input label="اليوم" type="date" wire:model="requestDate" :min="$today->toDateString()" />
                @error('date')<p class="-mt-4 text-xs text-danger-dark">{{ $message }}</p>@enderror
            @endif
            <x-input label="العنوان / المناسبة" wire:model="requestTitle" maxlength="150" />
            <x-textarea label="المطلوب" wire:model="requestBrief" rows="3" hint="اكتب الفكرة أو المناسبة، والكونتنت كرييتور هيكتب الكونتنت على أساسها." />
            @error('title')<p class="-mt-4 text-xs text-danger-dark">{{ $message }}</p>@enderror
            @error('brief')<p class="-mt-4 text-xs text-danger-dark">{{ $message }}</p>@enderror
            <fieldset>
                <legend class="mb-3 text-sm font-semibold text-ink">محتاج إيه؟</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Enums\Specialty::cases() as $sp)
                        <label @class(['inline-flex cursor-pointer items-center gap-2 rounded-full border px-4 py-1.5 text-sm transition', 'border-brand bg-brand-light text-brand-dark' => $requestType === $sp->value, 'border-ink-light-active bg-white text-ink-dark-active hover:bg-ink-light' => $requestType !== $sp->value])>
                            <input type="radio" wire:model.live="requestType" value="{{ $sp->value }}" class="sr-only">
                            <x-dynamic-component :component="'lucide-'.$sp->icon()" class="size-4" /> {{ $sp->label() }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="grid gap-6 sm:grid-cols-2">
                <div>
                    <x-select label="الكونتنت كرييتور" wire:model="requestWriterId">
                        <option value="">اختار…</option>
                        @foreach ($writers as $w)
                            <option value="{{ $w->id }}">{{ $w->name }}</option>
                        @endforeach
                    </x-select>
                    @error('writer_id')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
                    @if ($writers->isEmpty())<p class="mt-1.5 text-xs text-danger-dark">مفيش كونتنت كرييتور على البراند ده.</p>@endif
                </div>
                <div>
                    <x-select label="الديزاينر (اختياري دلوقتي)" wire:model="requestDesignerId">
                        <option value="">أختاره بعد الموافقة</option>
                        @foreach ($this->requestDesigners() as $d)
                            <option value="{{ $d->id }}">{{ $d->name }}</option>
                        @endforeach
                    </x-select>
                    @error('designer_id')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="flex gap-3">
                <x-button type="submit" icon="send" loading="saveRequest">إرسال الطلب</x-button>
                <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
            </div>
        </form>
    @endif
</x-modal>
