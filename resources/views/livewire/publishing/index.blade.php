@php
    use App\Enums\CreativeStatus as S;
    $empty = [
        'today' => ['party-popper', 'مفيش حاجة تتنشر النهاردة', 'أول ما الـ Team Leader يوافق على كرييتف يومه النهاردة هيظهر هنا، وهيوصلك إشعار.'],
        'late' => ['circle-check-big', 'مفيش حاجة متأخرة', 'أي كرييتف اتوافق عليه وعدّى يومه من غير ما يتنشر هيظهر هنا.'],
        'upcoming' => ['calendar-clock', 'مفيش كرييتفس جاهزة للأيام الجاية', 'الكرييتفس اللي اتوافق عليها ويومها لسه ما جاش بتظهر هنا.'],
        'published' => ['send', 'لسه ما نشرتش حاجة', 'الكرييتفس اللي أكّدت نشرها بتظهر هنا.'],
    ][$tab];
@endphp
<div>
    <x-page-header title="المنشورات" :subtitle="'النهاردة '.$today->translatedFormat('l j F').' — انشر الكرييتفس اللي اتوافق عليها على كل منصات العميل.'" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2" role="tablist">
            @foreach (\App\Livewire\Publishing\Index::TABS as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                    @class(['inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs transition', 'bg-brand text-white' => $tab === $key, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => $tab !== $key])>
                    {{ $label }}
                    @if (array_key_exists($key, $this->counts))
                        <span @class([
                            'min-w-5 rounded-full px-1.5 text-[11px] font-bold leading-5',
                            'bg-white/25' => $tab === $key,
                            'bg-danger text-white' => $tab !== $key && $key === 'late' && $this->counts[$key] > 0,
                            'bg-white text-ink' => $tab !== $key && ! ($key === 'late' && $this->counts[$key] > 0),
                        ])>{{ $this->counts[$key] }}</span>
                    @endif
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

    @if ($tab === 'today' && $this->todayPending > 0)
        <p class="mb-4 flex items-center gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
            <x-lucide-hourglass class="size-4 shrink-0" />
            {{ $this->todayPending === 1 ? 'فيه كرييتف تاني يومه النهاردة لسه ما اتوافقش عليه.' : "فيه {$this->todayPending} كرييتفس تانية يومها النهاردة لسه ما اتوافقش عليها." }}
            هيظهر هنا أول ما يتوافق عليه.
        </p>
    @endif

    @if ($this->items->isEmpty())
        <x-empty-state :icon="$empty[0]" :title="$empty[1]" :description="$clientFilter !== '' ? 'جرّب تشيل فلتر العميل.' : $empty[2]" />
    @else
        <ul class="space-y-3">
            @foreach ($this->items as $c)
                <li wire:key="p-{{ $c->id }}" class="card flex flex-wrap items-center gap-4 p-4 sm:flex-nowrap sm:p-5">
                    {{-- Day --}}
                    <div @class(['grid w-16 shrink-0 place-items-center rounded-xl py-2 text-center', 'bg-danger-light text-danger-darker' => $c->isLate(), 'bg-brand-light text-brand-darker' => ! $c->isLate() && $c->date->isSameDay($today), 'bg-ink-light text-ink' => ! $c->isLate() && ! $c->date->isSameDay($today)])>
                        <span class="text-[11px] leading-4">{{ $c->date->translatedFormat('l') }}</span>
                        <span class="text-xl font-bold leading-6">{{ $c->date->day }}</span>
                        <span class="text-[11px] leading-4">{{ $c->date->translatedFormat('F') }}</span>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="mb-1 flex flex-wrap items-center gap-2 text-xs text-ink-soft">
                            <a href="{{ route('clients.show', ['client' => $c->client_id, 'month' => $c->date->format('Y-m')]) }}" wire:navigate.hover class="font-semibold text-brand-dark hover:underline">{{ $c->client->name }}</a>
                            <span>·</span>
                            <span>{{ $c->isExtra() ? 'إضافي' : 'بوست الخطة' }}</span>
                        </div>
                        <p class="truncate text-base font-semibold text-ink">{{ $c->title }}</p>
                        @if ($tab === 'published')
                            <p class="mt-1 text-xs text-ink-soft">
                                {{ $c->publisher?->name ?? 'المودريتور' }} نشره
                                @if ($c->published_at)<span title="{{ $c->published_at->timezone(config('app.timezone'))->format('Y-m-d H:i') }}">{{ $c->published_at->diffForHumans() }}</span>@endif
                            </p>
                        @elseif ($c->client->platforms->isNotEmpty())
                            <p class="mt-1 flex flex-wrap gap-1.5">
                                @foreach ($c->client->platforms as $platform)
                                    <span class="chip text-[11px]">{{ $platform->name }}</span>
                                @endforeach
                            </p>
                        @endif
                    </div>

                    <div class="flex w-full flex-wrap items-center justify-between gap-2 sm:w-auto sm:justify-end">
                        @if ($tab === 'published')
                            <x-creative-status :creative="$c" />
                            <x-button size="sm" variant="neutral" wire:click="open({{ $c->id }})">تفاصيل</x-button>
                        @else
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($c->design_link)
                                    <a href="{{ $c->design_link }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-ink-muted bg-white px-3 text-sm font-semibold text-ink-dark-active hover:bg-ink-light">
                                        <x-lucide-external-link class="size-4" /> الديزاين
                                    </a>
                                @endif
                                @if ($c->caption)
                                    <div x-data="{ copied: false }" class="contents">
                                        <template x-ref="caption">{{ $c->caption }}</template>
                                        <button type="button" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-ink-muted bg-white px-3 text-sm font-semibold text-ink-dark-active hover:bg-ink-light"
                                            x-on:click="navigator.clipboard.writeText($refs.caption.content.textContent); copied = true; setTimeout(() => copied = false, 2000)">
                                            <x-lucide-copy class="size-4" />
                                            <span x-show="!copied">نسخ الكابشن</span><span x-show="copied" x-cloak>اتنسخ ✓</span>
                                        </button>
                                    </div>
                                @endif
                            </div>
                            <x-button size="sm" icon="send" wire:click="open({{ $c->id }})">نشر</x-button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($tab === 'published' && $this->items->count() >= \App\Livewire\Publishing\Index::PUBLISHED_LIMIT)
            <p class="mt-4 text-center text-xs text-ink-soft">بيظهر آخر {{ \App\Livewire\Publishing\Index::PUBLISHED_LIMIT }} بس. الباقي موجود في صفحة كل عميل.</p>
        @elseif ($this->items->count() >= 200)
            <p class="mt-4 text-center text-xs text-ink-soft">بيظهر أول 200 بس. استخدم فلتر العميل.</p>
        @endif
    @endif

    @php($o = $this->opened)
    <x-modal wire:model="showItem" :title="$o && $o->status === S::Approved ? 'نشر الكرييتف' : 'تفاصيل الكرييتف'" maxWidth="max-w-2xl">
        @if ($showItem && $o)
            <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
                <a href="{{ route('clients.show', ['client' => $o->client_id, 'month' => $o->date->format('Y-m')]) }}" wire:navigate.hover class="font-semibold text-brand-dark hover:underline">{{ $o->client->name }}</a>
                <span class="text-ink-muted">·</span>
                <span class="inline-flex items-center gap-1.5 text-ink"><x-lucide-calendar class="size-4 text-ink-dark" /> {{ $o->date->translatedFormat('l j F') }}</span>
                <span class="text-ink-muted">·</span>
                @if ($o->isExtra())
                    <span class="chip bg-cream"><x-lucide-sparkles class="me-1 size-3.5" /> إضافي</span>
                @else
                    <span class="chip"><x-lucide-calendar-check class="me-1 size-3.5" /> بوست الخطة</span>
                @endif
                <x-creative-status :creative="$o" />
            </div>

            @include('livewire.creatives.partials.details', ['creative' => $o])

            <div class="mt-6">
                @if ($this->canPublish())
                    @include('livewire.creatives.partials.publish-actions', ['creative' => $o])
                @elseif ($o->status === S::Published)
                    <p class="rounded-xl bg-brand-light p-3 text-sm text-brand-darker">
                        <x-lucide-circle-check-big class="inline size-4" />
                        {{ $o->publisher?->name ?? 'المودريتور' }} أكّد النشر@if ($o->published_at) {{ $o->published_at->timezone(config('app.timezone'))->translatedFormat('j F، g:i a') }}@endif.
                        لو اتأكد غلط، كلّم الـ Team Leader يلغي النشر.
                    </p>
                @else
                    <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">الكرييتف ده مش في قايمة النشر دلوقتي ({{ $o->status->label() }}).</p>
                @endif
                <div class="mt-4"><x-button variant="neutral" wire:click="closeItem">قفل</x-button></div>
            </div>

            @include('livewire.creatives.partials.history', ['events' => $o->events, 'open' => false])
        @elseif ($showItem)
            <x-empty-state icon="search-x" title="الكرييتف ده مش موجود" description="يمكن اتمسح." />
        @endif
    </x-modal>
</div>
