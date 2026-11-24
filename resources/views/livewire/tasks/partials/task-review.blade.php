{{-- Lead: a standalone task — details, review what was delivered, history. --}}
@php($t = $this->openedTask)
<x-modal wire:model="showTask" title="التاسك" maxWidth="max-w-xl">
    @if ($showTask && $t)
        @php([$stLabel, $stTone, $stIcon] = $t->statusInfo())
        <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
            <span class="font-semibold text-ink">{{ $t->user?->name ?? 'حساب اتمسح' }}</span>
            @if ($t->client)<span class="text-ink-muted">·</span><span class="font-semibold text-brand-dark">{{ $t->client->name }}</span>@endif
            @if ($t->due_date)<span class="text-ink-muted">·</span><span>التسليم {{ $t->due_date->translatedFormat('l j F') }}</span>@endif
            <x-badge :tone="$stTone" :icon="$stIcon">{{ $stLabel }}</x-badge>
        </div>
        <p class="mb-1 text-xs text-ink-dark">العنوان</p>
        <p class="mb-4 font-semibold text-ink">{{ $t->title }}</p>
        <p class="mb-1 text-xs text-ink-dark">المطلوب</p>
        <p class="mb-6 whitespace-pre-line rounded-xl bg-ink-light p-3 text-sm leading-relaxed">{{ $t->description }}</p>

        @if ($t->status !== \App\Models\Task::OPEN && ($t->submission_note || $t->submission_link))
            <div class="mb-6 rounded-xl border border-brand-light-active bg-brand-light/40 p-4 text-sm">
                <p class="mb-2 font-semibold text-brand-darker">اللي اتسلّم {{ $t->submitted_at?->diffForHumans() }}</p>
                @if ($t->submission_note)<p class="whitespace-pre-line">{{ $t->submission_note }}</p>@endif
                @if ($t->submission_link)<a href="{{ $t->submission_link }}" target="_blank" rel="noopener noreferrer" class="link ltr mt-2 inline-flex max-w-full items-center gap-1 truncate"><x-lucide-external-link class="size-4 shrink-0" /> <span class="truncate">{{ $t->submission_link }}</span></a>@endif
            </div>
        @endif

        @error('status')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror
        @if ($t->status === \App\Models\Task::SUBMITTED)
            <div class="rounded-2xl border border-ink-light-active bg-cream/60 p-4">
                @if (! $returningTask)
                    <div class="flex flex-wrap gap-3">
                        <x-button icon="check-check" wire:click="closeTask" loading="closeTask">تمام، اقفله</x-button>
                        <x-button variant="danger-outline" icon="rotate-ccw" wire:click="$set('returningTask', true)">رجّعه بسبب</x-button>
                    </div>
                @else
                    <form wire:submit="returnTask" class="space-y-4" novalidate>
                        <x-textarea label="محتاج يتعدّل إيه؟" wire:model="taskReason" rows="3" hint="التاسك هيرجع أول تاسكات الموظف." />
                        @error('reason')<p class="text-xs text-danger-dark">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap items-center gap-3">
                            <x-button type="submit" variant="danger" icon="send" loading="returnTask">إرسال</x-button>
                            <button type="button" wire:click="$set('returningTask', false)" class="link text-sm">رجوع</button>
                        </div>
                    </form>
                @endif
            </div>
        @endif
        <div class="mt-6 flex flex-wrap gap-3">
            @if ($t->status !== \App\Models\Task::DONE)
                <x-button variant="secondary" icon="pencil" wire:click="editTask({{ $t->id }})">تعديل</x-button>
            @endif
            <x-button variant="neutral" x-on:click="open = false">قفل</x-button>
        </div>
        @include('livewire.tasks.partials.history', ['events' => $t->events])
    @endif
</x-modal>
