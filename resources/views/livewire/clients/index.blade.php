<div>
    <x-page-header title="العملاء">
        <x-slot:actions>
            @if (auth()->user()->isLead())
                <x-button icon="plus" wire:click="$dispatch('open-client-form')">عميل جديد</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($showReminder)
        <div class="mb-6 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="status">
            <x-lucide-calendar-clock class="mt-0.5 size-5 shrink-0" />
            <p>فاضل <b>{{ $daysLeft }}</b> أيام على آخر الشهر. خطط شهر <b>{{ $nextMonth->translatedFormat('F') }}</b> هتفضل زي ما هي، إلا لو غيّرت خطة أي عميل من صفحته دلوقتي.</p>
        </div>
    @endif

    <div class="mb-6 flex flex-wrap items-center gap-3">
        <div class="relative w-full sm:w-72">
            <x-lucide-search class="pointer-events-none absolute right-3.5 top-3 size-5 text-ink-muted" />
            <input type="search" wire:model.live.debounce.300ms="q" placeholder="ابحث باسم العميل أو المجال"
                   class="h-11 w-full rounded-xl border border-ink-light-active bg-white pr-11 pl-4 text-sm placeholder:text-ink-muted focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand-light" aria-label="بحث">
        </div>
        <div class="flex flex-wrap gap-2" role="tablist">
            @foreach (['' => 'كل العملاء'] + array_map(fn ($s) => $s[0], \App\Services\ClientProgress::STATUSES) as $value => $label)
                <button type="button" wire:click="setStatus('{{ $value }}')" role="tab" aria-selected="{{ $status === $value && ! $archived ? 'true' : 'false' }}"
                    @class(['rounded-lg px-3.5 py-1.5 text-xs transition', 'bg-brand text-white' => $status === $value && ! $archived, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => $status !== $value || $archived])>{{ $label }}</button>
            @endforeach
            @if (auth()->user()->isLead())
                <button type="button" wire:click="toggleArchived" @class(['rounded-lg px-3.5 py-1.5 text-xs transition', 'bg-ink text-white' => $archived, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => ! $archived])>
                    <x-lucide-archive class="inline size-3.5" /> المؤرشفين
                </button>
            @endif
        </div>
    </div>

    @if ($this->clients->isEmpty())
        @if ($q !== '' || $status !== '' || $archived)
            <x-empty-state icon="search-x" title="مفيش عملاء بالشكل ده" description="جرّب تغيّر البحث أو الفلتر." />
        @elseif (auth()->user()->isLead())
            <x-empty-state icon="users-round" title="لسه مفيش عملاء" description="ضيف أول عميل، وحدد خطته الشهرية والفريق اللي هيشتغل عليه.">
                <x-button icon="plus" wire:click="$dispatch('open-client-form')">عميل جديد</x-button>
            </x-empty-state>
        @else
            <x-empty-state icon="users-round" title="لم يتم تعيينك على أي عميل بعد" description="تواصل مع الـ Team Leader عشان يضيفك على العملاء اللي هتشتغل عليهم." />
        @endif
    @else
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($this->clients as $client)
                <a href="{{ route('clients.show', $client) }}" wire:navigate.hover wire:key="c-{{ $client->id }}"
                   class="card group block p-5 transition hover:border-brand hover:shadow-[0_4px_24px_rgba(39,168,83,0.12)]">
                    <div class="mb-4 flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-brand-light text-sm font-semibold text-brand-dark">{{ $client->initial() }}</span>
                            <div class="min-w-0">
                                <p class="truncate text-base font-semibold text-ink">{{ $client->name }}</p>
                                @if ($client->field)<p class="truncate text-xs text-ink-soft">{{ $client->field }}</p>@endif
                            </div>
                        </div>
                        @if ($client->isArchived())
                            <x-badge icon="archive">مؤرشف</x-badge>
                        @else
                            @php([$label, $tone] = \App\Services\ClientProgress::STATUSES[$client->progress['status']])
                            <x-badge :tone="$tone">{{ $label }}</x-badge>
                        @endif
                    </div>
                    @if ($client->progress)
                        @php($p = $client->progress)
                        <div class="flex items-center gap-3">
                            <div class="flex h-2 flex-1 overflow-hidden rounded-full bg-ink-light-active" role="progressbar" aria-valuenow="{{ $p['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="نسبة النشر">
                                @if ($p['planned'])
                                    <span class="bg-brand" style="width: {{ $p['published'] * 100 / $p['planned'] }}%"></span>
                                    <span class="bg-blue-500" style="width: {{ $p['approved'] * 100 / $p['planned'] }}%"></span>
                                    <span class="bg-amber-400" style="width: {{ $p['awaiting'] * 100 / $p['planned'] }}%"></span>
                                @endif
                            </div>
                            <span class="text-sm font-semibold text-ink">{{ $p['percent'] }}%</span>
                        </div>
                        <p class="mt-2 text-xs text-ink-soft">
                            @if ($p['planned'])
                                اتنشر {{ $p['published'] }} من {{ $p['planned'] }} هذا الشهر
                            @else
                                الخطة بتبدأ {{ $client->firstMonth()?->translatedFormat('F Y') }}
                            @endif
                        </p>
                    @endif
                </a>
            @endforeach
        </div>
    @endif

    @if (auth()->user()->isLead())
        <livewire:clients.client-form />
    @endif
</div>
