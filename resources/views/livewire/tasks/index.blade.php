<div>
    @if ($isLead)
        <x-page-header title="التاسكات" subtitle="تاسكات كل موظف بالترتيب. الموظف مايقدرش يشتغل غير على التاسك اللي عليه الدور، والتعديل اللي بيرجع بيطلع أول القايمة لوحده.">
            <x-slot:actions>
                <x-button icon="plus" wire:click="newTask">تاسك جديد</x-button>
            </x-slot:actions>
        </x-page-header>

        @if ($this->toReview->isNotEmpty())
            <section class="mb-8" aria-labelledby="rev-h">
                <h2 id="rev-h" class="mb-3 text-base font-bold text-ink">اتسلّمت ومستنية مراجعتك</h2>
                <ul class="space-y-3">
                    @foreach ($this->toReview as $t)
                        <li wire:key="rv-{{ $t->id }}" class="card flex flex-wrap items-center gap-4 p-4 sm:flex-nowrap">
                            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-amber-50 text-amber-900"><x-lucide-hourglass class="size-5" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs text-ink-soft">{{ $t->user?->name }}{{ $t->client ? ' · '.$t->client->name : '' }} · {{ $t->submitted_at?->diffForHumans() }}</p>
                                <p class="truncate font-semibold text-ink">{{ $t->title }}</p>
                            </div>
                            <x-button size="sm" icon="eye" wire:click="openTask({{ $t->id }})">مراجعة</x-button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section aria-labelledby="team-h">
            <h2 id="team-h" class="mb-3 text-base font-bold text-ink">الفريق</h2>
            @if ($this->team->isEmpty())
                <x-empty-state icon="users" title="مفيش موظفين لسه" />
            @else
                <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($this->team as $row)
                        @php($first = $row['items']->first())
                        <li wire:key="tm-{{ $row['user']->id }}">
                            <a href="{{ route('users.tasks', $row['user']) }}" wire:navigate.hover class="card flex h-full flex-col gap-3 p-4 transition hover:border-brand">
                                <div class="flex items-center gap-3">
                                    <x-avatar :user="$row['user']" />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-semibold text-ink">{{ $row['user']->name }}</p>
                                        <p class="truncate text-xs text-ink-soft">{{ $row['user']->roleTitle() }}</p>
                                    </div>
                                    <span class="text-left">
                                        <span class="block text-lg font-bold text-ink">{{ $row['items']->count() }}</span>
                                        <span class="block text-[11px] text-ink-soft">تاسك</span>
                                    </span>
                                </div>
                                @if ($first)
                                    <p class="rounded-lg bg-ink-light/70 px-3 py-2 text-xs text-ink-dark">
                                        <span class="font-semibold text-brand-dark">عليه الدور:</span> {{ $first['title'] }}{{ $first['client'] ? ' · '.$first['client'] : '' }}
                                    </p>
                                @else
                                    <p class="rounded-lg bg-ink-light/70 px-3 py-2 text-xs text-ink-soft">مفيش تاسكات عليه دلوقتي</p>
                                @endif
                                @if ($row['submitted'])
                                    <p class="text-xs text-amber-900"><x-lucide-hourglass class="inline size-3.5" /> {{ $row['submitted'] }} مستني مراجعتك</p>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @include('livewire.tasks.partials.task-form')
        @include('livewire.tasks.partials.task-review')
    @else
        <x-page-header title="تاسكاتي" subtitle="اشتغل بالترتيب: التاسك اللي عليه الدور بس هو اللي مفتوح، والباقي بيفتح لما تخلّص اللي قبله. الترتيب بيحدده الـ Team Leader." />

        @if ($this->queue->isEmpty())
            <x-empty-state icon="party-popper" title="مفيش تاسكات عليك دلوقتي" description="أول ما يوصلك شغل جديد هيظهر هنا بالترتيب." />
        @else
            <ul class="space-y-3">
                @foreach ($this->queue as $i => $item)
                    @include('livewire.tasks.partials.item', ['item' => $item, 'n' => $i + 1, 'count' => $this->queue->count(), 'locked' => $i > 0])
                @endforeach
            </ul>
        @endif

        @if ($this->waiting->isNotEmpty())
            <section class="mt-8">
                <h2 class="mb-3 text-base font-bold text-ink">سلّمتها ومستنية المراجعة</h2>
                <ul class="space-y-2">
                    @foreach ($this->waiting as $t)
                        <li wire:key="w-{{ $t->id }}" class="card flex items-center gap-3 p-3 text-sm">
                            <x-lucide-hourglass class="size-4 text-amber-700" />
                            <span class="flex-1 truncate">{{ $t->title }}{{ $t->client ? ' · '.$t->client->name : '' }}</span>
                            <button type="button" wire:click="openMine({{ $t->id }})" class="link text-xs">تفاصيل</button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- A standalone task --}}
        @php($m = $this->mine)
        <x-modal wire:model="showMine" title="التاسك" maxWidth="max-w-xl">
            @if ($showMine && $m)
                @php([$stLabel, $stTone, $stIcon] = $m->statusInfo())
                <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
                    @if ($m->client)<span class="font-semibold text-brand-dark">{{ $m->client->name }}</span><span class="text-ink-muted">·</span>@endif
                    @if ($m->due_date)<span>التسليم {{ $m->due_date->translatedFormat('l j F') }}</span><span class="text-ink-muted">·</span>@endif
                    <x-badge :tone="$stTone" :icon="$stIcon">{{ $stLabel }}</x-badge>
                </div>
                @if ($m->status === \App\Models\Task::OPEN && $m->return_reason)
                    <div class="mb-6 rounded-xl bg-danger-light p-4 text-sm text-danger-darker" role="alert">
                        <p class="mb-1 font-semibold">رجعلك من الـ Team Leader:</p>
                        <p class="whitespace-pre-line">{{ $m->return_reason }}</p>
                    </div>
                @endif
                <p class="mb-1 text-xs text-ink-dark">العنوان</p>
                <p class="mb-4 font-semibold text-ink">{{ $m->title }}</p>
                <p class="mb-1 text-xs text-ink-dark">المطلوب</p>
                <p class="mb-6 whitespace-pre-line rounded-xl bg-ink-light p-3 text-sm leading-relaxed">{{ $m->description }}</p>

                @if ($m->status === \App\Models\Task::OPEN)
                    @if ($this->isMyTurn('task:'.$m->id))
                        <form wire:submit="submit" class="space-y-5" novalidate>
                            <x-textarea label="عملت إيه؟" wire:model="note" rows="3" />
                            @error('note')<p class="-mt-3 text-xs text-danger-dark">{{ $message }}</p>@enderror
                            <x-input label="لينك الشغل (اختياري)" type="url" wire:model="link" placeholder="https://" />
                            @error('link')<p class="-mt-3 text-xs text-danger-dark">{{ $message }}</p>@enderror
                            @error('queue')<p class="rounded-lg bg-danger-light p-3 text-sm text-danger-darker">{{ $message }}</p>@enderror
                            <div class="flex gap-3">
                                <x-button type="submit" icon="send" loading="submit">تسليم</x-button>
                                <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                            </div>
                        </form>
                    @else
                        <p class="rounded-xl bg-ink-light p-4 text-sm text-ink-dark"><x-lucide-lock class="inline size-4" /> التاسك ده لسه مش عليه الدور. خلّص اللي قبله في تاسكاتك الأول.</p>
                    @endif
                @elseif ($m->submission_note || $m->submission_link)
                    <div class="rounded-xl border border-brand-light-active bg-brand-light/40 p-4 text-sm">
                        <p class="mb-2 font-semibold text-brand-darker">اللي سلّمته</p>
                        @if ($m->submission_note)<p class="whitespace-pre-line">{{ $m->submission_note }}</p>@endif
                        @if ($m->submission_link)<a href="{{ $m->submission_link }}" target="_blank" rel="noopener noreferrer" class="link ltr mt-2 block truncate">{{ $m->submission_link }}</a>@endif
                    </div>
                @endif
                @include('livewire.tasks.partials.history', ['events' => $m->events])
            @endif
        </x-modal>
    @endif
</div>
