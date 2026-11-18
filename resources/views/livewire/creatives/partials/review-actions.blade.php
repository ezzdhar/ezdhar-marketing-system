{{-- Lead's decision on a creative awaiting approval. Used inside components with ReviewsCreatives. --}}
<div class="rounded-2xl border border-ink-light-active bg-cream/60 p-4 sm:p-5">
    @error('status')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror

    @if (! $rejecting)
        <p class="mb-3 text-sm font-semibold text-ink">قرارك</p>
        <div class="flex flex-wrap items-center gap-3">
            <x-button wire:click="approveCreative" loading="approveCreative" icon="badge-check">موافقة</x-button>
            <x-button variant="danger-outline" wire:click="$set('rejecting', true)" icon="message-square-warning">طلب تعديل</x-button>
        </div>
        <p class="mt-3 text-xs text-ink-soft">بعد الموافقة بيروح على طول لقايمة النشر عند المودريتور.</p>
    @else
        <form wire:submit="rejectCreative" class="space-y-4" novalidate>
            <x-textarea label="محتاج يتعدّل إيه؟" wire:model="reason" rows="3" maxlength="2000" hint="السبب بيوصل للأدمن وبيظهر له فوق الفورم." x-init="$nextTick(() => $el.focus())" />
            <div class="flex flex-wrap items-center gap-3">
                <x-button type="submit" variant="danger" loading="rejectCreative" icon="send">إرسال طلب التعديل</x-button>
                <button type="button" wire:click="$set('rejecting', false)" class="link text-sm">رجوع</button>
            </div>
        </form>
    @endif
</div>
