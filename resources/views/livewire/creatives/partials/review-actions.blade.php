{{-- Lead's final look. Used inside components with ReviewsCreatives. --}}
<div class="rounded-2xl border border-ink-light-active bg-cream/60 p-4 sm:p-5">
    @error('status')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror
    @error('design_link')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror

    @if (! $rejecting)
        <p class="mb-3 text-sm font-semibold text-ink">قرارك</p>
        <div class="flex flex-wrap items-center gap-3">
            <x-button wire:click="approveCreative" loading="approveCreative" icon="send">موافقة وإرسال للمودريتور</x-button>
            @if ($this->canSendBack())
                <x-button variant="danger-outline" wire:click="$set('rejecting', true)" icon="message-square-warning">رجّعه للتعديل</x-button>
            @endif
        </div>
        <p class="mt-3 text-xs text-ink-soft">بعد الموافقة بيروح على طول لقايمة النشر عند المودريتور.</p>
    @else
        <form wire:submit="rejectCreative" class="space-y-4" novalidate>
            <fieldset>
                <legend class="mb-2 text-sm font-semibold text-ink">يرجع لمين؟</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Services\CreativeWorkflow::RETURN_TO as $key => $label)
                        <label @class(['inline-flex cursor-pointer items-center gap-2 rounded-full border px-4 py-1.5 text-sm transition', 'border-danger bg-danger-light text-danger-darker' => $returnTo === $key, 'border-ink-light-active bg-white text-ink-dark-active hover:bg-ink-light' => $returnTo !== $key])>
                            <input type="radio" wire:model.live="returnTo" value="{{ $key }}" class="sr-only">
                            <x-dynamic-component :component="'lucide-'.($key === 'writer' ? 'notebook-pen' : 'palette')" class="size-4" /> {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('returnTo')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
            </fieldset>
            <x-textarea label="محتاج يتعدّل إيه؟" wire:model="reason" rows="3" maxlength="2000" hint="السبب بيوصل للي اخترته، وبعد ما يعدّل وتوافق، الكرييتف بيرجعلك هنا." />
            <div class="flex flex-wrap items-center gap-3">
                <x-button type="submit" variant="danger" loading="rejectCreative" icon="send">إرسال طلب التعديل</x-button>
                <button type="button" wire:click="$set('rejecting', false)" class="link text-sm">رجوع</button>
            </div>
        </form>
    @endif
</div>
