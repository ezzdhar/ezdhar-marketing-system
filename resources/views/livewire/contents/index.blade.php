@php
    use App\Enums\ContentStatus as S;
    use App\Models\Content;
@endphp
<div>
    @if ($role === 'lead')
        @php
            $empty = [
                'awaiting' => ['inbox', 'مفيش كونتنت مستنيك', 'أول ما كونتنت كرييتور يبعت كونتنت هيظهر هنا، وهيوصلك إشعار.'],
                'requested' => ['notebook-pen', 'مفيش طلبات مستنية', 'اطلب كونتنت ليوم من صفحة العميل، وهيفضل هنا لحد ما الكونتنت كرييتور يكتبه.'],
                'needs_edits' => ['message-square-warning', 'مفيش كونتنت راجع للتعديل', 'لما تطلب تعديل على كونتنت هيفضل هنا لحد ما يتعدّل.'],
                'design' => ['palette', 'مفيش كونتنت في الديزاين', 'الكونتنت اللي اتوافق عليه بيفضل هنا لحد ما الديزاين بتاعه يتوافق عليه.'],
                'done' => ['check-check', 'لسه مفيش كونتنت خلص', 'لما الكونتنت والديزاين بتوعه يتوافق عليهم، بيبقوا كرييتف اليوم.'],
            ][$tab];
        @endphp
        <x-page-header title="الكونتنت" subtitle="كونتنت الكونتنت كرييتورز لكل يوم. وافق واختار الديزاينر اللي هيشتغل عليه، أو اطلب تعديل بالسبب." />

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
                    <x-select label="البراند" wire:model.live="clientFilter">
                        <option value="">كل البراندات</option>
                        @foreach ($this->clientOptions as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-select>
                </div>
            @endif
        </div>

        @if ($this->items->isEmpty())
            <x-empty-state :icon="$empty[0]" :title="$empty[1]" :description="$clientFilter !== '' ? 'جرّب تشيل فلتر البراند.' : $empty[2]" />
        @else
            <ul class="space-y-3">
                @foreach ($this->items as $c)
                    @php([$stageLabel, $stageTone, $stageIcon] = $c->stageInfo())
                    <li wire:key="c-{{ $c->id }}" class="card flex flex-wrap items-center gap-4 p-4 sm:flex-nowrap sm:p-5">
                        <div class="grid w-14 shrink-0 place-items-center rounded-xl bg-cream py-2 text-center text-brand-darker">
                            <span class="text-lg font-bold leading-none">{{ $c->date->day }}</span>
                            <span class="text-[11px]">{{ $c->date->translatedFormat('M') }}</span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="mb-1 flex flex-wrap items-center gap-2 text-xs text-ink-soft">
                                <span class="font-semibold text-brand-dark">{{ $c->client->name }}</span>
                                <span>·</span>
                                <span class="inline-flex items-center gap-1"><x-dynamic-component :component="'lucide-'.$c->type->icon()" class="size-3.5" /> {{ $c->type->label() }}</span>
                                @if ($c->isExtra())<span>·</span><span class="inline-flex items-center gap-1"><x-lucide-sparkles class="size-3.5" /> إضافي</span>@endif
                                @if ($c->writer)<span>·</span><span>{{ $c->writer->name }}</span>@endif
                                @if ($c->designer)<span>·</span><span>الديزاينر: {{ $c->designer->name }}</span>@endif
                            </div>
                            <p class="truncate text-base font-semibold text-ink">{{ $c->title }}</p>
                            @if ($c->status === S::NeedsEdits && $c->rejection_reason)
                                <p class="mt-1 line-clamp-2 text-sm text-danger-dark"><x-lucide-message-square-warning class="inline size-4" /> {{ $c->rejection_reason }}</p>
                            @elseif ($c->status === S::Requested)
                                <p class="mt-1 line-clamp-1 text-sm text-ink-dark">{{ $c->brief }}</p>
                            @else
                                <p class="mt-1 line-clamp-1 text-sm text-ink-dark">{{ $c->body }}</p>
                            @endif
                        </div>
                        <div class="flex w-full flex-wrap items-center justify-between gap-2 sm:w-auto sm:justify-end">
                            <x-badge :tone="$stageTone" :icon="$stageIcon">{{ $stageLabel }}</x-badge>
                            @if ($c->status === S::AwaitingApproval)
                                <x-button size="sm" icon="eye" wire:click="open({{ $c->id }})">مراجعة</x-button>
                            @else
                                <x-button size="sm" variant="neutral" wire:click="open({{ $c->id }})">تفاصيل</x-button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    @else
        {{-- Content Creator: the brand's month --}}
        <x-page-header title="الكونتنت" subtitle="انت اللي بتحدد أنهي كونتنت ينزل في أنهي يوم. اكتب بوست كل يوم في الخطة، وضيف أيام إضافية للمناسبات والإعلانات." />

        @if ($this->clientOptions->isEmpty())
            <x-empty-state icon="briefcase" title="لسه مش متعيّن على أي براند" description="الـ Team Leader هيعيّنك على البراندات اللي هتكتب لها، وبعدها هتلاقي نتيجة كل براند هنا." />
        @else
            @if ($this->todo->isNotEmpty())
                <section class="mb-8" aria-labelledby="todo-h">
                    <h2 id="todo-h" class="mb-3 text-base font-bold text-ink">مطلوب منك</h2>
                    <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($this->todo as $t)
                            @php($turn = $this->queueKeys->search('write:'.$t->id))
                            <li wire:key="todo-{{ $t->id }}">
                                <button type="button" wire:click="edit({{ $t->id }})" @class([
                                    'card flex w-full items-start gap-3 p-4 text-start transition hover:border-brand',
                                    'border-danger/40' => $t->status === S::NeedsEdits,
                                ])>
                                    <span @class(['grid size-10 shrink-0 place-items-center rounded-lg', 'bg-danger-light text-danger-dark' => $t->status === S::NeedsEdits, 'bg-cream text-brand-darker' => $t->status !== S::NeedsEdits])>
                                        <x-dynamic-component :component="'lucide-'.$t->status->icon()" class="size-5" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-xs text-ink-soft">{{ $t->client->name }} · {{ $t->date->translatedFormat('l j F') }}</span>
                                        <span class="block truncate text-sm font-semibold text-ink">@if ($turn !== false)<span @class(['me-1 inline-grid size-5 place-items-center rounded-full text-[11px] font-bold', 'bg-brand text-white' => $turn === 0, 'bg-ink-light text-ink-dark-active' => $turn > 0])>{{ $turn + 1 }}</span>@endif{{ $t->title }}@if ($turn > 0) <x-lucide-lock class="inline size-3.5 text-ink-soft" />@endif</span>
                                        <span @class(['mt-0.5 block line-clamp-1 text-xs', 'text-danger-dark' => $t->status === S::NeedsEdits, 'text-ink-dark' => $t->status !== S::NeedsEdits])>
                                            {{ $t->status === S::NeedsEdits ? $t->rejection_reason : 'طلب: '.$t->brief }}
                                        </span>
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section aria-labelledby="cal-h">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <h2 id="cal-h" class="sr-only">نتيجة الشهر</h2>
                        @if ($this->clientOptions->count() > 1)
                            <div class="w-56">
                                <x-select label="البراند" wire:model.live="clientFilter">
                                    @foreach ($this->clientOptions as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </x-select>
                            </div>
                        @else
                            <p class="text-lg font-bold text-ink">{{ $this->client?->name }}</p>
                        @endif
                        @include('livewire.partials.month-nav', ['options' => $this->monthOptions(), 'month' => $month])
                    </div>
                    @if ($this->client && ! $monthDate->endOfMonth()->lt($today))
                        <x-button size="sm" variant="secondary" icon="sparkles" wire:click="writeExtra">كونتنت إضافي</x-button>
                    @endif
                </div>

                @if ($this->board)
                    @include('livewire.partials.month-board', [
                        'board' => $this->board,
                        'canFill' => true,
                        'canAdd' => true,
                        'fillLabel' => 'اكتب بوست الخطة',
                    ])
                    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-ink-dark">
                        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded border border-dashed border-ink-muted"></span> يوم في الخطة لسه فاضي</span>
                        <span class="inline-flex items-center gap-1.5"><x-lucide-sparkles class="size-3.5" /> يوم إضافي</span>
                        <span class="inline-flex items-center gap-1.5"><x-lucide-plus class="size-3.5" /> على أي يوم: كونتنت إضافي</span>
                    </div>
                @endif
            </section>
        @endif
    @endif

    {{-- Details / review --}}
    @php($o = $this->opened)
    <x-modal wire:model="showItem" :title="$o && $this->canReview() ? 'مراجعة الكونتنت' : 'تفاصيل الكونتنت'" maxWidth="max-w-2xl">
        @if ($showItem && $o)
            @php([$stageLabel, $stageTone, $stageIcon] = $o->stageInfo())
            <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
                <span class="font-semibold text-brand-dark">{{ $o->client->name }}</span>
                <span class="text-ink-muted">·</span>
                <span class="chip"><x-dynamic-component :component="'lucide-'.$o->type->icon()" class="me-1 size-3.5" /> محتاج {{ $o->type->label() }}</span>
                <x-badge :tone="$stageTone" :icon="$stageIcon">{{ $stageLabel }}</x-badge>
            </div>
            <p class="-mt-3 mb-6 text-xs text-ink-soft">
                @if ($o->writer) الكونتنت كرييتور: {{ $o->writer->name }} @endif
                @if ($o->designer) · الديزاينر: {{ $o->designer->name }} @endif
            </p>

            @if ($o->status === S::NeedsEdits && $o->rejection_reason)
                <div class="mb-6 rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                    <p class="mb-1 font-semibold">طلب تعديل:</p>
                    <p class="whitespace-pre-line">{{ $o->rejection_reason }}</p>
                </div>
            @endif

            @include('livewire.contents.partials.text', ['content' => $o])

            @if ($o->design)
                <div class="mt-5 flex flex-wrap items-center gap-3 rounded-xl bg-cream/70 p-3 text-sm">
                    <x-lucide-images class="size-5 text-brand-dark" />
                    <span class="flex-1">الديزاين: <b>{{ $o->design->title }}</b> — {{ $o->design->status->label() }}</span>
                    <a href="{{ $o->design->link }}" target="_blank" rel="noopener noreferrer" class="link inline-flex items-center gap-1">فتح <x-lucide-external-link class="size-4" /></a>
                </div>
            @endif

            <div class="mt-6">
                @if ($this->canReview())
                    @php($designers = $this->designerOptions($o))
                    <div class="rounded-2xl border border-ink-light-active bg-cream/60 p-4 sm:p-5">
                        @error('status')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror
                        @if (! $rejecting)
                            <p class="mb-3 text-sm font-semibold text-ink">قرارك</p>
                            @if (! $o->design)
                                <div class="mb-4 max-w-sm">
                                    <x-select label="الديزاينر اللي هيشتغل عليه" wire:model="designerId">
                                        <option value="">اختار…</option>
                                        @foreach ($designers as $d)
                                            <option value="{{ $d->id }}">{{ $d->name }}</option>
                                        @endforeach
                                    </x-select>
                                    @error('designer_id')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
                                    @if ($designers->isEmpty())
                                        <p class="mt-1.5 text-xs text-danger-dark">مفيش ديزاينر {{ $o->type->label() }} على البراند ده. ضيفه لفريق العميل الأول.</p>
                                    @endif
                                </div>
                            @endif
                            <div class="flex flex-wrap items-center gap-3">
                                <x-button wire:click="approve" loading="approve" icon="badge-check">موافقة</x-button>
                                <x-button variant="danger-outline" wire:click="$set('rejecting', true)" icon="message-square-warning">طلب تعديل</x-button>
                            </div>
                            <p class="mt-3 text-xs text-ink-soft">{{ $o->design ? 'الديزاين اتوافق عليه قبل كده، فالكرييتف هيرجع للبصة الأخيرة على طول.' : 'بعد الموافقة بيروح للديزاينر اللي اخترته.' }}</p>
                        @else
                            <form wire:submit="reject" class="space-y-4" novalidate>
                                <x-textarea label="محتاج يتعدّل إيه؟" wire:model="reason" rows="3" maxlength="2000" hint="السبب بيوصل للكونتنت كرييتور." x-init="$nextTick(() => $el.focus())" />
                                <div class="flex flex-wrap items-center gap-3">
                                    <x-button type="submit" variant="danger" loading="reject" icon="send">إرسال طلب التعديل</x-button>
                                    <button type="button" wire:click="$set('rejecting', false)" class="link text-sm">رجوع</button>
                                </div>
                            </form>
                        @endif
                    </div>
                @elseif ($role === 'lead' && $o->status === S::Approved && ! $o->design)
                    @php($designers = $this->designerOptions($o))
                    <form wire:submit="reassignDesigner" class="flex flex-wrap items-end gap-3 rounded-2xl border border-ink-light-active p-4">
                        <div class="w-full max-w-xs">
                            <x-select label="الديزاينر" wire:model="designerId">
                                <option value="">اختار…</option>
                                @foreach ($designers as $d)
                                    <option value="{{ $d->id }}">{{ $d->name }}</option>
                                @endforeach
                            </x-select>
                            @error('designer_id')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
                        </div>
                        <x-button type="submit" variant="secondary" icon="user-round-cog" loading="reassignDesigner">{{ $o->designer ? 'غيّر الديزاينر' : 'إدّيه للديزاينر' }}</x-button>
                        <x-button variant="neutral" wire:click="closeItem">قفل</x-button>
                    </form>
                @else
                    <div class="flex flex-wrap gap-3">
                        @if ($role === 'lead' && $o->status === S::Requested)
                            <x-button variant="danger-outline" icon="x" wire:click="cancelRequest" loading="cancelRequest" wire:confirm="تلغي طلب الكونتنت ده؟">إلغاء الطلب</x-button>
                        @endif
                        <x-button variant="neutral" wire:click="closeItem">قفل</x-button>
                    </div>
                @endif
            </div>

            @include('livewire.contents.partials.history', ['events' => $o->events])
        @elseif ($showItem)
            <x-empty-state icon="search-x" title="الكونتنت ده مش موجود" description="يمكن اتمسح." />
        @endif
    </x-modal>

    {{-- Writer: write / edit --}}
    @if ($role === 'writer')
        @php($e = $this->editing)
        <x-modal wire:model="showForm" :title="match (true) { $e?->status === S::Requested => 'كونتنت مطلوب منك', (bool) $editingId => 'تعديل الكونتنت', (bool) $slotId => 'بوست الخطة', default => 'كونتنت إضافي' }" maxWidth="max-w-2xl">
            @if ($showForm)
                @if ($e && $e->status === S::NeedsEdits && $e->rejection_reason)
                    <div class="mb-6 rounded-xl bg-danger-light p-4 text-sm text-danger-darker" role="alert">
                        <p class="mb-1 font-semibold">الـ Team Leader طلب تعديل:</p>
                        <p class="whitespace-pre-line">{{ $e->rejection_reason }}</p>
                    </div>
                @endif
                @if ($e?->brief)
                    <div class="mb-6 rounded-xl bg-cream/70 p-4 text-sm">
                        <p class="mb-1 font-semibold text-brand-darker">طلب الـ Team Leader{{ $e->requester ? ' ('.$e->requester->name.')' : '' }}:</p>
                        <p class="whitespace-pre-line">{{ $e->brief }}</p>
                    </div>
                @endif
                @if ($this->locked())
                    <p class="mb-6 flex items-start gap-2 rounded-xl bg-ink-light p-4 text-sm text-ink-dark"><x-lucide-lock class="mt-0.5 size-4 shrink-0" /> ده لسه مش عليه الدور. خلّص اللي قبله الأول حسب الترتيب في "تاسكاتي"، وبعدها تقدر تبعته.</p>
                @endif
                @error('queue')<p class="mb-6 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror
                <form wire:submit="save" class="space-y-6" novalidate>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                        <span><span class="text-ink-dark">البراند:</span> <b>{{ $e?->client?->name ?? $this->client?->name }}</b></span>
                        @if ($editingId || $slotId)
                            <span class="inline-flex items-center gap-1.5"><x-lucide-calendar-days class="size-4 text-ink-dark" /> {{ $slotId ? 'بوست الخطة' : 'يوم إضافي' }} · <b>{{ \Carbon\CarbonImmutable::parse($date)->translatedFormat('l j F') }}</b></span>
                        @endif
                    </div>
                    @if (! $editingId && ! $slotId)
                        <x-input label="اليوم" type="date" wire:model="date" :min="$today->toDateString()" />
                    @endif
                    <x-input label="العنوان / الفكرة" wire:model="title" maxlength="150" />
                    <fieldset>
                        <legend class="mb-3 text-sm font-semibold text-ink">محتاج إيه؟</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Enums\Specialty::cases() as $sp)
                                <label @class(['inline-flex cursor-pointer items-center gap-2 rounded-full border px-4 py-1.5 text-sm transition', 'border-brand bg-brand-light text-brand-dark' => $type === $sp->value, 'border-ink-light-active bg-white text-ink-dark-active hover:bg-ink-light' => $type !== $sp->value])>
                                    <input type="radio" wire:model.live="type" value="{{ $sp->value }}" class="sr-only">
                                    <x-dynamic-component :component="'lucide-'.$sp->icon()" class="size-4" /> {{ $sp->label() }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-textarea label="الكونتنت" wire:model="body" rows="7" hint="النص اللي هيتنشر، والديزاينر هيعمل الديزاين على أساسه." />
                    <x-textarea label="الـ TOV بتاع البوست ده" wire:model="tov" rows="2" hint="نبرة الكلام للبوست ده بالذات." />

                    <fieldset>
                        <legend class="mb-3 text-sm font-semibold text-ink">الريفرنسات (اختياري)</legend>
                        <div class="space-y-2">
                            @foreach ($references as $i => $ref)
                                <div wire:key="ref-{{ $i }}">
                                    <div class="flex items-center gap-2">
                                        <input type="url" wire:model="references.{{ $i }}" placeholder="https://" aria-label="لينك ريفرنس {{ $i + 1 }}"
                                            class="ltr h-11 min-w-0 flex-1 rounded-lg border border-ink-light-active px-3 text-sm focus:border-brand focus:outline-none focus:ring-4 focus:ring-brand-light">
                                        @if (count($references) > 1 || filled($ref))
                                            <button type="button" wire:click="removeReference({{ $i }})" class="grid size-11 shrink-0 place-items-center rounded-lg text-ink-dark hover:bg-danger-light hover:text-danger-dark" aria-label="شيل الريفرنس"><x-lucide-x class="size-4" /></button>
                                        @endif
                                    </div>
                                    @error('references.'.$i)<p class="mt-1 text-xs text-danger-dark">{{ $message }}</p>@enderror
                                </div>
                            @endforeach
                        </div>
                        @if (count($references) < \App\Services\ContentWorkflow::MAX_REFERENCES)
                            <button type="button" wire:click="addReference" class="link mt-3 inline-flex items-center gap-1 text-sm"><x-lucide-plus class="size-4" /> ضيف ريفرنس</button>
                        @endif
                    </fieldset>

                    <x-textarea label="ملاحظات للديزاينر (اختياري)" wire:model="notes" rows="2" />
                    @error('date')<p class="text-sm text-danger-dark">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap items-center gap-3">
                        <x-button type="submit" icon="send" loading="save" :disabled="$this->locked()">{{ in_array($e?->status, [S::NeedsEdits, S::Requested], true) ? 'إرسال للموافقة' : ($editingId ? 'حفظ' : 'إرسال للموافقة') }}</x-button>
                        <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                        @if ($e && $workflow->canDelete(auth()->user(), $e))
                            <button type="button" wire:click="$set('confirmDelete', true)" class="ms-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-danger-dark hover:bg-danger-light">
                                <x-lucide-trash-2 class="size-4" /> مسح
                            </button>
                        @endif
                    </div>
                    @if ($confirmDelete)
                        <div class="flex flex-wrap items-center gap-3 rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                            <span class="flex-1">متأكد؟ الكونتنت هيتمسح واليوم يرجع فاضي.</span>
                            <x-button variant="danger" size="sm" wire:click="delete" loading="delete">مسح</x-button>
                            <button type="button" wire:click="$set('confirmDelete', false)" class="link text-sm">لا</button>
                        </div>
                    @endif
                </form>
                @if ($e)
                    @include('livewire.contents.partials.history', ['events' => $e->events])
                @endif
            @endif
        </x-modal>
    @endif
</div>
