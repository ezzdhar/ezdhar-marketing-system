@php
    use App\Enums\CreativeStatus as S;
    $c = $this->creative;
    $status = $c?->status;
@endphp
<div>
<x-modal wire:model="show" :title="! $show || ! $c ? null : ($editable ? 'تعديل الكرييتف' : ($this->canReview() ? 'البصة الأخيرة' : 'تفاصيل الكرييتف'))" maxWidth="max-w-2xl">
    @if ($show && $c)
        {{-- Context --}}
        <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
            <span class="inline-flex items-center gap-1.5 font-semibold text-ink"><x-lucide-calendar class="size-4 text-ink-dark" /> {{ $c->date->translatedFormat('l j F Y') }}</span>
            <span class="text-ink-muted">·</span>
            @if ($c->slot_id)
                <span class="chip"><x-lucide-calendar-check class="me-1 size-3.5" /> بوست الخطة</span>
            @else
                <span class="chip bg-cream"><x-lucide-sparkles class="me-1 size-3.5" /> إضافي — مش بيتحسب في الخطة</span>
            @endif
            <x-creative-status :creative="$c" />
        </div>
        @if ($c->content)
            <p class="-mt-3 mb-6 text-xs text-ink-soft">
                الكونتنت: {{ $c->content->writer?->name ?? '—' }} · الديزاين: {{ ($c->content->designer ?? $c->design?->designer)?->name ?? '—' }}
            </p>
        @endif

        @if ($status === S::NeedsEdits && $c->rejection_reason)
            <div class="mb-6 rounded-xl bg-danger-light p-4 text-sm text-danger-darker" role="alert">
                <p class="mb-1 font-semibold">رجع للتعديل{{ $c->returned_to ? ' عند '.\App\Services\CreativeWorkflow::RETURN_TO[$c->returned_to] : '' }}:</p>
                <p class="whitespace-pre-line">{{ $c->rejection_reason }}</p>
                @if ($c->returned_to)<p class="mt-2 text-xs">أول ما التعديل يتوافق عليه، الكرييتف هيرجع للبصة الأخيرة لوحده.</p>@endif
            </div>
        @endif

        @if ($editable)
            @if ($status === S::Approved)
                <p class="mb-6 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">الكرييتف ده اتوافق عليه. لو عدّلت فيه هيرجع للبصة الأخيرة، ويتشال من قايمة النشر عند المودريتور لحد ما توافق تاني.</p>
            @endif
            <form wire:submit="save" class="space-y-6" novalidate>
                <x-input label="العنوان / الفكرة" wire:model="title" maxlength="150" />
                @if (! $c->content_id && ! $c->slot_id)
                    <x-input label="اليوم" type="date" wire:model="date" />
                @endif
                <x-input label="لينك الديزاين" type="url" wire:model="design_link" placeholder="https://" />
                <x-textarea label="الكابشن" wire:model="caption" rows="5" />
                <x-textarea label="الـ TOV" wire:model="tov" rows="2" />
                <x-textarea label="ملاحظات" wire:model="notes" rows="2" />
                @error('status')<p class="text-sm text-danger-dark">{{ $message }}</p>@enderror

                <div class="flex flex-wrap items-center gap-3">
                    <x-button type="submit" loading="save" :icon="$status === S::Approved ? 'rotate-ccw' : null">{{ $status === S::Approved ? 'حفظ وإرجاع للبصة الأخيرة' : 'حفظ التعديلات' }}</x-button>
                    <x-button variant="neutral" wire:click="$set('editing', false)">رجوع</x-button>
                    @if ($canDelete)
                        <button type="button" wire:click="$set('confirmDelete', true)" class="ms-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-danger-dark hover:bg-danger-light">
                            <x-lucide-trash-2 class="size-4" /> مسح المسودة
                        </button>
                    @endif
                </div>
                @if ($confirmDelete)
                    <div class="flex flex-wrap items-center gap-3 rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                        <span class="flex-1">متأكد؟ المسودة هتتمسح خالص.</span>
                        <x-button variant="danger" size="sm" wire:click="delete" loading="delete">مسح</x-button>
                        <button type="button" wire:click="$set('confirmDelete', false)" class="link text-sm">لا</button>
                    </div>
                @endif
            </form>
        @else
            @include('livewire.creatives.partials.details', ['creative' => $c])
            @if ($this->canReview())
                <div class="mt-6">@include('livewire.creatives.partials.review-actions')</div>
            @endif
            @if ($this->canPublish() || $this->canUnpublish())
                <div class="mt-6">@include('livewire.creatives.partials.publish-actions', ['creative' => $c])</div>
            @endif
            <div class="mt-6 flex flex-wrap gap-3">
                @if ($this->canEdit())
                    <x-button variant="secondary" icon="pencil-line" wire:click="startEditing">تعديل بسيط</x-button>
                @endif
                <x-button variant="neutral" x-on:click="open = false">قفل</x-button>
            </div>
        @endif

        {{-- History --}}
        @include('livewire.creatives.partials.history', ['events' => $c->events, 'open' => $status === S::NeedsEdits || ! $editable])
    @endif
</x-modal>
</div>
