@php($isLead = auth()->user()->isLead())
{{-- On phones the month plan (calendar / list) comes right after the title: it is what people open this page for. --}}
<div class="flex flex-col gap-10">
    {{-- Title row --}}
    <div class="flex flex-wrap items-start justify-between gap-4 lg:pl-16">
        <div class="flex items-center gap-3">
            <a href="{{ route('clients.index') }}" wire:navigate.hover class="hidden size-10 shrink-0 place-items-center rounded-full bg-ink-light text-ink-dark-active hover:bg-ink-light-active lg:grid" aria-label="رجوع للعملاء">
                <x-lucide-arrow-right class="size-5" />
            </a>
            <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-brand-light text-lg font-semibold text-brand-dark">{{ $client->initial() }}</span>
            <div>
                <h1 class="text-xl font-bold text-ink sm:text-2xl">{{ $client->name }}</h1>
                <p class="text-sm text-ink-soft">{{ $client->field ?: 'بدون مجال' }}</p>
            </div>
            @if ($client->isArchived())<x-badge icon="archive">مؤرشف</x-badge>@endif
        </div>
        @if ($isLead)
            <div class="flex flex-wrap gap-2">
                <x-button variant="secondary" icon="pencil" wire:click="$dispatch('open-client-form', { id: {{ $client->id }} })">تعديل العميل</x-button>
                <x-button variant="neutral" :icon="$client->isArchived() ? 'archive-restore' : 'archive'" wire:click="$set('showArchive', true)">{{ $client->isArchived() ? 'إرجاع من الأرشيف' : 'أرشفة' }}</x-button>
                @if ($client->isArchived())
                    <x-button variant="danger-outline" icon="trash-2" wire:click="$set('showDelete', true)">مسح نهائي</x-button>
                @endif
            </div>
        @endif
    </div>

    {{-- Client files --}}
    <section aria-labelledby="files-h" class="max-lg:order-2">
        <h2 id="files-h" class="mb-4 text-lg font-bold text-ink">ملفات العميل</h2>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            @foreach (\App\Models\Client::LINKS as $key => $label)
                <div class="card flex flex-col p-4 sm:p-5" wire:key="link-{{ $key }}">
                    <div class="mb-3 flex items-center gap-3">
                        <span class="grid size-9 place-items-center rounded-lg bg-brand-light text-brand-dark"><x-lucide-file-text class="size-5" /></span>
                        <p class="text-sm font-semibold sm:text-base">{{ $label }}</p>
                    </div>
                    @if ($editingLink === $key)
                        <form wire:submit="saveLink" class="space-y-3" novalidate>
                            <input type="url" wire:model="linkValue" placeholder="https://" autofocus aria-label="لينك {{ $label }}"
                                   class="h-11 w-full rounded-lg border border-ink-light-active px-3 text-xs focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand-light">
                            @error('linkValue')<p class="text-xs text-danger-dark">{{ $message }}</p>@enderror
                            <div class="flex items-center gap-3">
                                <x-button type="submit" size="sm" class="flex-1">حفظ</x-button>
                                <button type="button" wire:click="$set('editingLink', null)" class="link text-sm">إلغاء</button>
                            </div>
                        </form>
                    @else
                        @if ($client->{$key})
                            <p class="ltr mb-4 hidden truncate text-xs text-ink-dark sm:block" title="{{ $client->{$key} }}">{{ $client->{$key} }}</p>
                            <div class="mt-auto flex flex-wrap items-center gap-x-4 gap-y-2">
                                <a href="{{ $client->{$key} }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-lg bg-brand text-sm font-semibold text-white hover:bg-brand-hover">فتح <x-lucide-external-link class="size-4" /></a>
                                @if ($isLead)<button type="button" wire:click="editLink('{{ $key }}')" class="link text-sm">تعديل اللينك</button>@endif
                            </div>
                        @else
                            <p class="mb-4 text-xs text-danger-dark">لسه مفيش لينك</p>
                            @if ($isLead)
                                <x-button variant="secondary" size="sm" icon="plus" class="mt-auto" wire:click="editLink('{{ $key }}')">إضافة لينك</x-button>
                            @endif
                        @endif
                    @endif
                </div>
            @endforeach
        </div>
    </section>

    {{-- Plan, team, pages --}}
    <section class="grid gap-4 max-lg:order-2 lg:grid-cols-3">
        <div class="card p-5">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-base font-bold">الخطة الشهرية</h2>
                @if ($isLead && ! $client->isArchived())
                    <button type="button" wire:click="openPlan" class="link text-sm">تغيير الخطة</button>
                @endif
            </div>
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-3">
                    <dt class="text-ink-dark">الشهر ده</dt>
                    <dd class="font-semibold">
                        @if ($thisMonthPlan) {{ $thisMonthPlan['count'] }} بوست @if ($thisMonthPlan['start_day'] > 1)<span class="text-xs font-normal text-ink-soft">(من يوم {{ $thisMonthPlan['start_day'] }})</span>@endif
                        @else <span class="font-normal text-ink-soft">لسه ما بدأش</span> @endif
                    </dd>
                </div>
                <div class="flex justify-between gap-3">
                    <dt class="text-ink-dark">الشهر الجاي</dt>
                    <dd class="font-semibold">{{ $nextMonthPlan ? $nextMonthPlan['count'].' بوست' : '—' }}</dd>
                </div>
                @unless ($started)
                    <div class="flex justify-between gap-3">
                        <dt class="text-ink-dark">بيبدأ</dt>
                        @php($first = $client->plans->first())
                        <dd class="font-semibold">{{ $first?->effective_month->addDays($first->start_day - 1)->translatedFormat('j F Y') }}</dd>
                    </div>
                @endunless
            </dl>
        </div>

        <div class="card p-5">
            <h2 class="mb-4 text-base font-bold">الفريق</h2>
            @foreach (['admin' => 'الأدمنز', 'moderator' => 'المودريتورز', 'content_creator' => 'الكونتنت كرييتورز', 'designer' => 'الديزاينرز'] as $role => $label)
                @php($people = $client->members->filter(fn ($m) => $m->pivot->role === $role))
                @continue(in_array($role, ['designer', 'content_creator'], true) && $people->isEmpty())
                <p class="mb-2 text-xs text-ink-dark">{{ $label }}</p>
                <div class="mb-4 flex flex-wrap gap-2 last:mb-0">
                    @forelse ($people as $person)
                        <span @class(['inline-flex items-center gap-2 rounded-full bg-ink-light py-1 pr-1 pl-3 text-xs', 'opacity-50 line-through' => ! $person->active])>
                            <x-avatar :user="$person" size="size-6" class="text-[10px]" /> {{ $person->name }}
                        </span>
                    @empty
                        <span class="text-xs text-danger-dark">مفيش حد متعيّن</span>
                    @endforelse
                </div>
            @endforeach
        </div>

        <div class="card p-5">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-base font-bold">صفحات السوشيال</h2>
                @if ($client->pagesAllReady())
                    <x-badge tone="success" icon="check-check">كلها جاهزة</x-badge>
                @else
                    <x-badge tone="warning">{{ $client->platforms->filter(fn ($p) => $p->pivot->ready_at)->count() }} من {{ $client->platforms->count() }} جاهزة</x-badge>
                @endif
            </div>
            <ul class="space-y-3">
                @foreach ($client->platforms as $platform)
                    <li wire:key="pg-{{ $platform->id }}" class="text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold">{{ $platform->name }}</span>
                            @if ($platform->pivot->ready_at)
                                <span class="inline-flex items-center gap-1 text-xs text-brand-dark"><x-lucide-check class="size-4" /> جاهزة</span>
                            @else
                                <span class="text-xs text-ink-soft">لسه</span>
                            @endif
                        </div>
                        @if ($canManagePages && ! $client->isArchived())
                            <div class="mt-1.5 flex items-center gap-2">
                                <input type="url" wire:model="pageUrls.{{ $platform->id }}" placeholder="لينك الصفحة https://" aria-label="لينك صفحة {{ $platform->name }}"
                                       class="h-9 min-w-0 flex-1 rounded-lg border border-ink-light-active px-3 text-xs focus:border-brand focus:outline-none focus:ring-2 focus:ring-brand-light">
                                @if ($platform->pivot->ready_at)
                                    <button type="button" wire:click="savePage({{ $platform->id }}, false)" class="shrink-0 rounded-lg px-2 py-1.5 text-xs text-ink-dark hover:bg-ink-light" title="إلغاء الجاهزية">إلغاء</button>
                                @else
                                    <button type="button" wire:click="savePage({{ $platform->id }}, true)" class="shrink-0 rounded-lg bg-brand-light px-2.5 py-1.5 text-xs font-semibold text-brand-dark hover:bg-brand-light-active">جاهزة</button>
                                @endif
                            </div>
                            @error("pageUrls.{$platform->id}")<p class="mt-1 text-xs text-danger-dark">{{ $message }}</p>@enderror
                        @elseif ($platform->pivot->page_url)
                            <a href="{{ $platform->pivot->page_url }}" target="_blank" rel="noopener noreferrer" class="link ltr mt-0.5 block truncate text-xs">{{ $platform->pivot->page_url }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- Month plan --}}
    <section aria-labelledby="plan-h" class="max-lg:order-1">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h2 id="plan-h" class="text-lg font-bold text-ink">خطة الشهر</h2>
                <div class="flex items-center gap-1">
                    @php($options = $this->monthOptions())
                    @php($idx = collect($options)->search(fn ($m) => $m->format('Y-m') === $month))
                    <button type="button" data-page-loader wire:click="goToMonth('{{ ($options[$idx - 1] ?? null)?->format('Y-m') ?? $month }}')" @disabled($idx === 0) class="rounded-lg p-2 text-ink-dark hover:bg-ink-light disabled:opacity-30" aria-label="الشهر السابق"><x-lucide-chevron-right class="size-5" /></button>
                    <select wire:change="goToMonth($event.target.value)" class="h-10 rounded-lg border-0 bg-transparent pl-8 text-base font-bold text-brand-dark focus:ring-2 focus:ring-brand-light" aria-label="اختيار الشهر">
                        @foreach ($options as $opt)
                            <option value="{{ $opt->format('Y-m') }}" @selected($opt->format('Y-m') === $month)>{{ $opt->translatedFormat('F Y') }}</option>
                        @endforeach
                    </select>
                    <button type="button" data-page-loader wire:click="goToMonth('{{ ($options[$idx + 1] ?? null)?->format('Y-m') ?? $month }}')" @disabled($idx === count($options) - 1) class="rounded-lg p-2 text-ink-dark hover:bg-ink-light disabled:opacity-30" aria-label="الشهر التالي"><x-lucide-chevron-left class="size-5" /></button>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-lg bg-ink-light p-1" role="tablist" aria-label="طريقة العرض">
                    @foreach (['calendar' => ['التقويم', 'calendar-days'], 'list' => ['القايمة', 'list']] as $key => [$label, $icon])
                        <button type="button" wire:click="setView('{{ $key }}')" role="tab" aria-selected="{{ $view === $key ? 'true' : 'false' }}"
                            @class(['inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition', 'bg-white text-ink shadow-sm' => $view === $key, 'text-ink-dark hover:text-ink' => $view !== $key])>
                            <x-dynamic-component :component="'lucide-'.$icon" class="size-4" /> {{ $label }}
                        </button>
                    @endforeach
                </div>
                @if ($canCreate)
                    <x-button size="sm" variant="secondary" icon="sparkles" wire:click="$dispatch('open-creative', { date: '{{ $monthDate->max($today)->min($monthDate->endOfMonth()->startOfDay())->toDateString() }}' })">كرييتف إضافي</x-button>
                @endif
            </div>
        </div>

        @php($p = $this->progress)
        <div class="card mb-4 p-4">
            <div class="mb-3 flex items-center gap-3">
                <div class="flex h-2.5 flex-1 overflow-hidden rounded-full bg-ink-light-active" role="progressbar" aria-valuenow="{{ $p['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="نسبة النشر">
                    @if ($p['planned'])
                        <span class="bg-brand" style="width: {{ $p['published'] * 100 / $p['planned'] }}%"></span>
                        <span class="bg-blue-500" style="width: {{ $p['approved'] * 100 / $p['planned'] }}%"></span>
                        <span class="bg-amber-400" style="width: {{ $p['awaiting'] * 100 / $p['planned'] }}%"></span>
                    @endif
                </div>
                <span class="text-sm font-bold text-ink">{{ $p['published'] }}/{{ $p['planned'] }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-ink-dark">
                <span><b class="text-ink">{{ $p['planned'] }}</b> بوست في الخطة</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-brand"></span> اتنشر <b class="text-ink">{{ $p['published'] }}</b></span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-blue-500"></span> اتوافق عليه <b class="text-ink">{{ $p['approved'] }}</b></span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-amber-400"></span> مستني الموافقة <b class="text-ink">{{ $p['awaiting'] }}</b></span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-ink-light-active"></span> لسه <b class="text-ink">{{ $p['empty'] }}</b></span>
                @if ($p['late'])<span class="inline-flex items-center gap-1 text-danger-dark"><x-lucide-clock-alert class="size-3.5" /> متأخر <b>{{ $p['late'] }}</b></span>@endif
                @if ($p['extras'])<span class="inline-flex items-center gap-1"><x-lucide-sparkles class="size-3.5" /> إضافي <b class="text-ink">{{ $p['extras'] }}</b></span>@endif
            </div>
        </div>

        @if ($p['planned'] === 0 && empty($this->calendar['days']))
            <x-empty-state icon="calendar-off" title="مفيش بوستات في الشهر ده" :description="$client->isArchived() ? 'العميل مؤرشف.' : 'الخطة بتبدأ '.$client->firstMonth()?->translatedFormat('F Y').'.'" />
        @elseif ($view === 'list')
            @include('livewire.clients.partials.creatives-list')
        @else
            @include('livewire.clients.partials.creatives-calendar')
        @endif
    </section>

    {{-- Modals: kept last so they add no gap above the month plan on phones. --}}
    <div class="max-lg:order-last">
    <livewire:creatives.creative-form :client-id="$client->id" />

    @if ($isLead)
        <livewire:clients.client-form />

        <x-modal wire:model="showPlan" title="تغيير الخطة الشهرية" maxWidth="max-w-lg">
            <form wire:submit="savePlan" class="space-y-6" novalidate>
                @if ($started)
                    <p class="rounded-xl bg-brand-light p-3 text-sm text-brand-darker">التغيير هيتطبق من شهر <b>{{ $appliesFrom->translatedFormat('F Y') }}</b>. الشهر الحالي مش هيتغير.</p>
                @else
                    <p class="rounded-xl bg-brand-light p-3 text-sm text-brand-darker">العميل لسه ما بدأش، فتقدر تغيّر العدد وتاريخ البدء.</p>
                @endif
                <x-input label="عدد الكرييتفز في الشهر" type="number" min="1" max="31" wire:model="planCount" />
                @unless ($started)
                    <x-input label="تاريخ البدء" type="date" wire:model="planStart" />
                @endunless
                <div class="flex gap-3">
                    <x-button type="submit" loading="savePlan">حفظ الخطة</x-button>
                    <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                </div>
            </form>
        </x-modal>

        @if ($client->isArchived())
            <x-modal wire:model="showDelete" title="مسح العميل نهائيًا" maxWidth="max-w-lg">
                <form wire:submit="deleteClient" class="space-y-6" novalidate>
                    <div class="rounded-xl bg-danger-light p-4 text-sm leading-relaxed text-danger-darker">
                        هيتمسح <b>{{ $client->name }}</b> وكل حاجة بتاعته: الخطة، الكرييتفس، الديزاينات، السجل والإشعارات. <b>المسح ده مينفعش يرجع.</b>
                    </div>
                    <x-input label="اكتب اسم العميل للتأكيد" wire:model="deleteConfirm" autocomplete="off" :placeholder="$client->name" />
                    <div class="flex gap-3">
                        <x-button type="submit" variant="danger" icon="trash-2" loading="deleteClient">مسح نهائي</x-button>
                        <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                    </div>
                </form>
            </x-modal>
        @endif

        <x-modal wire:model="showArchive" :title="$client->isArchived() ? 'إرجاع العميل' : 'أرشفة العميل'" maxWidth="max-w-lg">
            <div class="space-y-6">
                <p class="text-sm leading-relaxed text-ink-dark">
                    @if ($client->isArchived())
                        العميل هيرجع يظهر للفريق، وخطته هتكمّل من الشهر الحالي.
                    @else
                        العميل مش هيظهر للأدمنز والمودريتورز، ومش هيتولّد له مواعيد جديدة. كل شغله القديم محفوظ وتقدر ترجّعه في أي وقت.
                    @endif
                </p>
                <div class="flex gap-3">
                    <x-button :variant="$client->isArchived() ? 'primary' : 'danger'" wire:click="toggleArchive" loading="toggleArchive">{{ $client->isArchived() ? 'إرجاع' : 'أرشفة' }}</x-button>
                    <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                </div>
            </div>
        </x-modal>
    @endif
    </div>
</div>
