@php
    $d = $this->data;
    $t = $d['totals'];
    $tones = [
        'danger' => 'bg-danger-light text-danger-dark',
        'warning' => 'bg-amber-50 text-amber-800',
        'info' => 'bg-blue-50 text-blue-900',
        'neutral' => 'bg-ink-light text-ink-dark-active',
    ];
@endphp
<div>
    <x-page-header :title="'أهلًا '.\Illuminate\Support\Str::before(auth()->user()->name, ' ')" :subtitle="'ملخص شهر '.$month->translatedFormat('F Y')" />

    {{-- Stat tiles --}}
    <div class="mb-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="card p-5">
            <p class="mb-2 text-xs text-ink-dark">نسبة النشر الشهر ده</p>
            <p class="text-3xl font-bold text-ink">{{ $t['percent'] }}<span class="text-lg">%</span></p>
            <div class="mt-3 flex h-1.5 overflow-hidden rounded-full bg-ink-light-active" role="progressbar" aria-valuenow="{{ $t['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="نسبة النشر">
                @if ($t['planned'])
                    <span class="bg-brand" style="width: {{ $t['published'] * 100 / $t['planned'] }}%"></span>
                    <span class="bg-blue-500" style="width: {{ $t['approved'] * 100 / $t['planned'] }}%"></span>
                    <span class="bg-amber-400" style="width: {{ $t['awaiting'] * 100 / $t['planned'] }}%"></span>
                @endif
            </div>
            <p class="mt-2 text-xs text-ink-soft">اتنشر {{ $t['published'] }} من {{ $t['planned'] }}</p>
        </div>
        <a href="{{ route('approvals.index') }}" wire:navigate.hover class="card block p-5 transition hover:border-amber-300">
            <p class="mb-2 flex items-center gap-1.5 text-xs text-ink-dark"><x-lucide-clipboard-check class="size-4 text-amber-600" /> مستني موافقتك</p>
            <p class="text-3xl font-bold text-ink">{{ $awaiting }}</p>
            <p class="mt-2 text-xs text-ink-soft">{{ $awaiting ? 'افتح صندوق الموافقات' : 'مفيش حاجة مستنياك' }}</p>
        </a>
        <div class="card p-5">
            <p class="mb-2 flex items-center gap-1.5 text-xs text-ink-dark"><x-lucide-clock-alert class="size-4 text-danger-dark" /> متأخر</p>
            <p @class(['text-3xl font-bold', 'text-danger-dark' => $d['late'], 'text-ink' => ! $d['late']])>{{ $d['late'] }}</p>
            <p class="mt-2 text-xs text-ink-soft">يوم فات ولسه ما اتنشرش</p>
        </div>
        <div class="card p-5">
            <p class="mb-2 flex items-center gap-1.5 text-xs text-ink-dark"><x-lucide-triangle-alert class="size-4 text-amber-600" /> قرّب ولسه</p>
            <p @class(['text-3xl font-bold', 'text-amber-700' => $d['atRisk'], 'text-ink' => ! $d['atRisk']])>{{ $d['atRisk'] }}</p>
            <p class="mt-2 text-xs text-ink-soft">خلال {{ \App\Models\Creative::AT_RISK_DAYS }} أيام ولسه ما اتوافقش</p>
        </div>
    </div>

    <div class="mb-8 grid gap-6 lg:grid-cols-5">
        {{-- Tasks --}}
        <section class="card p-5 sm:p-6 lg:col-span-3" aria-labelledby="tasks-h">
            <h2 id="tasks-h" class="mb-4 flex items-center gap-2 text-base font-bold text-ink">المهام @if(count($d['tasks']))<span class="rounded-full bg-ink-light px-2 text-xs font-semibold leading-5">{{ count($d['tasks']) }}</span>@endif</h2>
            @if (empty($d['tasks']))
                <div class="flex flex-col items-center py-10 text-center">
                    <div class="mb-3 grid size-12 place-items-center rounded-2xl bg-brand-light text-brand-dark"><x-lucide-circle-check-big class="size-6" /></div>
                    <p class="font-semibold text-ink">مفيش حاجة محتاجاك دلوقتي</p>
                    <p class="mt-1 text-sm text-ink-soft">كل حاجة ماشية في معادها.</p>
                </div>
            @else
                <ul class="-mx-2 space-y-1">
                    @foreach ($d['tasks'] as $i => $task)
                        <li wire:key="t-{{ $i }}">
                            <a href="{{ $task['url'] }}" wire:navigate.hover class="flex items-start gap-3 rounded-xl px-2 py-2.5 transition hover:bg-ink-light/70">
                                <span class="grid size-9 shrink-0 place-items-center rounded-lg {{ $tones[$task['tone']] }}"><x-dynamic-component :component="'lucide-'.$task['icon']" class="size-5" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold text-ink">{{ $task['title'] }}</span>
                                    @if ($task['detail'])<span class="mt-0.5 block text-xs text-ink-soft">{{ $task['detail'] }}</span>@endif
                                </span>
                                <x-lucide-chevron-left class="mt-2 size-4 shrink-0 text-ink-muted" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Latest activity --}}
        <section class="card p-5 sm:p-6 lg:col-span-2" aria-labelledby="act-h">
            <div class="mb-2 flex items-center justify-between">
                <h2 id="act-h" class="text-base font-bold text-ink">آخر النشاط</h2>
                <a href="{{ route('activity.index') }}" wire:navigate.hover class="link text-xs">السجل الكامل</a>
            </div>
            @if ($this->activity->isEmpty())
                <p class="py-10 text-center text-sm text-ink-soft">لسه مفيش نشاط.</p>
            @else
                <ul class="divide-y divide-ink-light">
                    @foreach ($this->activity as $event)
                        @include('livewire.activity.partials.event', ['event' => $event])
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    {{-- Clients this month --}}
    <section class="card overflow-hidden" aria-labelledby="cl-h">
        <div class="flex items-center justify-between px-5 pt-5 sm:px-6">
            <h2 id="cl-h" class="text-base font-bold text-ink">العملاء الشهر ده</h2>
            <a href="{{ route('clients.index') }}" wire:navigate.hover class="link text-xs">كل العملاء</a>
        </div>
        @if ($d['clients']->isEmpty())
            <p class="px-6 py-10 text-center text-sm text-ink-soft">لسه مفيش عملاء. <a href="{{ route('clients.index') }}" wire:navigate.hover class="link">ضيف أول عميل</a></p>
        @else
            <ul class="mt-3 divide-y divide-ink-light">
                @foreach ($d['clients'] as $client)
                    @php($p = $client->progress)
                    @php([$label, $tone] = \App\Services\ClientProgress::STATUSES[$p['status']])
                    <li wire:key="cl-{{ $client->id }}">
                        <a href="{{ route('clients.show', $client) }}" wire:navigate.hover class="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-2 px-5 py-3.5 transition hover:bg-ink-light/50 sm:grid-cols-[minmax(0,14rem)_1fr_auto_auto] sm:px-6">
                            <span class="flex min-w-0 items-center gap-3">
                                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-brand-light text-sm font-semibold text-brand-dark">{{ $client->initial() }}</span>
                                <span class="truncate text-sm font-semibold text-ink">{{ $client->name }}</span>
                            </span>
                            <x-badge :tone="$tone" class="justify-self-end sm:order-last">{{ $label }}</x-badge>
                            <span class="col-span-2 flex items-center gap-3 sm:col-span-1">
                                <span class="flex h-2 flex-1 overflow-hidden rounded-full bg-ink-light-active">
                                    @if ($p['planned'])
                                        <span class="bg-brand" style="width: {{ $p['published'] * 100 / $p['planned'] }}%"></span>
                                        <span class="bg-blue-500" style="width: {{ $p['approved'] * 100 / $p['planned'] }}%"></span>
                                        <span class="bg-amber-400" style="width: {{ $p['awaiting'] * 100 / $p['planned'] }}%"></span>
                                    @endif
                                </span>
                                <span class="w-10 text-left text-sm font-semibold text-ink">{{ $p['percent'] }}%</span>
                            </span>
                            <span class="col-span-2 text-xs text-ink-soft sm:col-span-1 sm:w-32">
                                @if ($p['planned'])
                                    {{ $p['published'] }} من {{ $p['planned'] }}@if ($p['awaiting']) · {{ $p['awaiting'] }} مستني@endif
                                @else
                                    بيبدأ {{ $client->firstMonth()?->translatedFormat('F') }}
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="flex flex-wrap gap-4 border-t border-ink-light px-6 py-3 text-xs text-ink-soft">
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-brand"></span> اتنشر</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-blue-500"></span> اتوافق عليه</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-amber-400"></span> مستني الموافقة</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-ink-light-active"></span> لسه</span>
            </div>
        @endif
    </section>
</div>
