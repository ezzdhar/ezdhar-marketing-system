@php
    use App\Enums\CreativeStatus as S;
    $empty = [
        'awaiting' => $isLead ? ['inbox', 'مفيش حاجة مستنياك', 'أول ما أدمن يبعت كرييتف للموافقة هيظهر هنا، وهيوصلك إشعار.'] : ['hourglass', 'مفيش حاجة مستنية الموافقة', 'الكرييتفس اللي بتبعتها للموافقة بتظهر هنا لحد ما الـ Team Leader يرد.'],
        'needs_edits' => $isLead ? ['message-square-warning', 'مفيش كرييتفس راجعة للتعديل', 'لما تطلب تعديل على كرييتف هيفضل هنا لحد ما الأدمن يعدّله ويبعته تاني.'] : ['party-popper', 'مفيش تعديلات مطلوبة منك', 'لو الـ Team Leader طلب تعديل على أي كرييتف هيظهر هنا مع السبب.'],
        'approved' => ['badge-check', 'مفيش كرييتفس مستنية النشر', 'الكرييتفس اللي اتوافق عليها بتفضل هنا لحد ما المودريتور ينشرها.'],
    ][$tab];
@endphp
<div>
    <x-page-header :title="$isLead ? 'الكرييتفز' : 'الموافقات'" :subtitle="$isLead ? 'راجع الكرييتفس، ووافق أو اطلب تعديل بالسبب.' : 'حالة الكرييتفس اللي بعتّها للموافقة.'" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2" role="tablist">
            @foreach ($this->tabs() as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                    @class(['inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs transition', 'bg-brand text-white' => $tab === $key, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => $tab !== $key])>
                    {{ $label }}
                    <span @class(['min-w-5 rounded-full px-1.5 text-[11px] font-bold leading-5', 'bg-white/25' => $tab === $key, 'bg-white text-ink' => $tab !== $key])>{{ $this->counts[$key] }}</span>
                </button>
            @endforeach
        </div>
        @if ($this->clientOptions->count() > 1)
            <div class="w-full sm:w-60">
                <x-select label="العميل" wire:model.live="clientFilter">
                    <option value="">كل العملاء</option>
                    @foreach ($this->clientOptions as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </x-select>
            </div>
        @endif
    </div>

    @if ($this->items->isEmpty())
        <x-empty-state :icon="$empty[0]" :title="$empty[1]" :description="$clientFilter !== '' ? 'جرّب تشيل فلتر العميل.' : $empty[2]" />
    @else
        <ul class="space-y-3">
            @foreach ($this->items as $c)
                @php($url = route('clients.show', ['client' => $c->client_id, 'month' => $c->date->format('Y-m'), 'creative' => $c->id]))
                <li wire:key="a-{{ $c->id }}" class="card flex flex-wrap items-center gap-4 p-4 sm:flex-nowrap sm:p-5">
                    {{-- Day --}}
                    <div @class(['grid w-16 shrink-0 place-items-center rounded-xl py-2 text-center', 'bg-danger-light text-danger-darker' => $c->isLate(), 'bg-amber-50 text-amber-900' => ! $c->isLate() && $c->isAtRisk(), 'bg-ink-light text-ink' => ! $c->isLate() && ! $c->isAtRisk()])>
                        <span class="text-[11px] leading-4">{{ $c->date->translatedFormat('l') }}</span>
                        <span class="text-xl font-bold leading-6">{{ $c->date->day }}</span>
                        <span class="text-[11px] leading-4">{{ $c->date->translatedFormat('F') }}</span>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="mb-1 flex flex-wrap items-center gap-2 text-xs text-ink-soft">
                            <a href="{{ route('clients.show', $c->client_id) }}" wire:navigate.hover class="font-semibold text-brand-dark hover:underline">{{ $c->client->name }}</a>
                            <span>·</span>
                            <span>{{ $c->isExtra() ? 'إضافي' : 'بوست الخطة' }}</span>
                            @if ($c->admin)<span>·</span><span>{{ $c->admin->name }}</span>@endif
                        </div>
                        <p class="truncate text-base font-semibold text-ink">{{ $c->title }}</p>
                        @if ($tab === 'needs_edits' && $c->rejection_reason)
                            <p class="mt-1 line-clamp-2 text-sm text-danger-dark"><x-lucide-message-square-warning class="inline size-4" /> {{ $c->rejection_reason }}</p>
                        @elseif ($c->submitted_at && $tab === 'awaiting')
                            <p class="mt-1 text-xs text-ink-soft">اتبعت {{ $c->submitted_at->diffForHumans() }}</p>
                        @endif
                    </div>

                    <div class="flex w-full flex-wrap items-center justify-between gap-3 sm:w-auto sm:justify-end">
                        <x-creative-status :creative="$c" />
                        @if ($isLead && $c->status === S::AwaitingApproval)
                            <x-button size="sm" icon="eye" wire:click="review({{ $c->id }})">مراجعة</x-button>
                        @elseif ($isLead)
                            <x-button size="sm" variant="neutral" wire:click="review({{ $c->id }})">تفاصيل</x-button>
                        @else
                            <x-button size="sm" :variant="$tab === 'needs_edits' ? 'primary' : 'neutral'" :href="$url" :icon="$tab === 'needs_edits' ? 'pencil-line' : null">{{ $tab === 'needs_edits' ? 'تعديل' : 'فتح' }}</x-button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($this->items->count() >= 200)
            <p class="mt-4 text-center text-xs text-ink-soft">بيظهر أول 200 بس. استخدم فلتر العميل.</p>
        @endif
    @endif

    @if ($isLead)
        @php($r = $this->reviewing)
        <x-modal wire:model="showReview" :title="$r && $r->status === S::AwaitingApproval ? 'مراجعة الكرييتف' : 'تفاصيل الكرييتف'" maxWidth="max-w-2xl">
            @if ($showReview && $r)
                <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
                    <a href="{{ route('clients.show', ['client' => $r->client_id, 'month' => $r->date->format('Y-m')]) }}" wire:navigate.hover class="font-semibold text-brand-dark hover:underline">{{ $r->client->name }}</a>
                    <span class="text-ink-muted">·</span>
                    <span class="inline-flex items-center gap-1.5 text-ink"><x-lucide-calendar class="size-4 text-ink-dark" /> {{ $r->date->translatedFormat('l j F') }}</span>
                    <span class="text-ink-muted">·</span>
                    @if ($r->isExtra())
                        <span class="chip bg-cream"><x-lucide-sparkles class="me-1 size-3.5" /> إضافي</span>
                    @else
                        <span class="chip"><x-lucide-calendar-check class="me-1 size-3.5" /> بوست الخطة</span>
                    @endif
                    <x-creative-status :creative="$r" />
                </div>
                @if ($r->admin)
                    <p class="-mt-3 mb-6 text-xs text-ink-soft">عمله {{ $r->admin->name }}@if ($r->submitted_at)، واتبعت {{ $r->submitted_at->diffForHumans() }}@endif</p>
                @endif

                @if ($r->status === S::NeedsEdits && $r->rejection_reason)
                    <div class="mb-6 rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                        <p class="mb-1 font-semibold">طلبت تعديل:</p>
                        <p class="whitespace-pre-line">{{ $r->rejection_reason }}</p>
                    </div>
                @endif

                @include('livewire.creatives.partials.details', ['creative' => $r])

                <div class="mt-6">
                    @if ($this->canReview())
                        @include('livewire.creatives.partials.review-actions')
                        @if ($this->counts['awaiting'] > 1)
                            <p class="mt-3 text-xs text-ink-soft">فاضل {{ $this->counts['awaiting'] - 1 }} غيره مستني موافقتك. بعد القرار هيفتح اللي بعده.</p>
                        @endif
                    @else
                        <x-button variant="neutral" wire:click="closeReview">قفل</x-button>
                    @endif
                </div>

                @include('livewire.creatives.partials.history', ['events' => $r->events, 'open' => false])
            @elseif ($showReview)
                <x-empty-state icon="search-x" title="الكرييتف ده مش موجود" description="يمكن اتمسح." />
            @endif
        </x-modal>
    @endif
</div>
