@php
    use App\Enums\DesignStatus as S;
@endphp
<div>
    @if ($role === 'lead')
        @php
            $empty = [
                'awaiting' => ['inbox', 'مفيش ديزاينات مستنياك', 'أول ما ديزاينر يرفع ديزاين لكونتنت هيظهر هنا، وهيوصلك إشعار.'],
                'needs_edits' => ['message-square-warning', 'مفيش ديزاينات راجعة للتعديل', 'لما تطلب تعديل على ديزاين هيفضل هنا لحد ما الديزاينر يعدّله.'],
                'approved' => ['images', 'لسه مفيش ديزاينات اتوافق عليها', 'الديزاينات اللي وافقت عليها بتبقى كرييتف اليوم بتاعها.'],
            ][$tab];
        @endphp
        <x-page-header title="الديزاينات" subtitle="كل ديزاين معاه الكونتنت بتاعه. لما توافق، كرييتف اليوم بيروح للبصة الأخيرة." />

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
                @foreach ($this->items as $d)
                    <li wire:key="d-{{ $d->id }}" class="card flex flex-wrap items-center gap-4 p-4 sm:flex-nowrap sm:p-5">
                        <div class="grid size-12 shrink-0 place-items-center rounded-xl bg-cream text-brand-darker" title="{{ $d->type->label() }}">
                            <x-dynamic-component :component="'lucide-'.$d->type->icon()" class="size-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="mb-1 flex flex-wrap items-center gap-2 text-xs text-ink-soft">
                                <span class="font-semibold text-brand-dark">{{ $d->client->name }}</span>
                                @if ($d->content)<span>·</span><span>{{ $d->content->date->translatedFormat('l j F') }}</span>@endif
                                @if ($d->designer)<span>·</span><span>{{ $d->designer->name }}</span>@endif
                            </div>
                            <p class="truncate text-base font-semibold text-ink">{{ $d->title }}</p>
                            @if ($d->status === S::NeedsEdits && $d->rejection_reason)
                                <p class="mt-1 line-clamp-2 text-sm text-danger-dark"><x-lucide-message-square-warning class="inline size-4" /> {{ $d->rejection_reason }}</p>
                            @endif
                        </div>
                        <div class="flex w-full flex-wrap items-center justify-between gap-2 sm:w-auto sm:justify-end">
                            <x-badge :tone="$d->status->tone()" :icon="$d->status->icon()">{{ $d->status->label() }}</x-badge>
                            @if ($d->status === S::AwaitingApproval)
                                <x-button size="sm" icon="eye" wire:click="open({{ $d->id }})">مراجعة</x-button>
                            @else
                                <x-button size="sm" variant="neutral" wire:click="open({{ $d->id }})">تفاصيل</x-button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- Review: design + its content --}}
        @php($o = $this->opened)
        <x-modal wire:model="showItem" :title="$o && $this->canReview() ? 'مراجعة الكونتنت والديزاين' : 'تفاصيل الديزاين'" maxWidth="max-w-3xl">
            @if ($showItem && $o)
                <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
                    <span class="font-semibold text-brand-dark">{{ $o->client->name }}</span>
                    <span class="text-ink-muted">·</span>
                    <span class="chip"><x-dynamic-component :component="'lucide-'.$o->type->icon()" class="me-1 size-3.5" /> {{ $o->type->label() }}</span>
                    <x-badge :tone="$o->status->tone()" :icon="$o->status->icon()">{{ $o->status->label() }}</x-badge>
                    @if ($o->designer)<span class="text-xs text-ink-soft">· {{ $o->designer->name }}</span>@endif
                </div>

                <div class="grid gap-6 md:grid-cols-2">
                    <div class="rounded-2xl border border-ink-light-active p-4">
                        <p class="mb-3 flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide-images class="size-4" /> الديزاين</p>
                        <dl class="space-y-4 text-sm">
                            <div>
                                <dt class="mb-1 text-xs text-ink-dark">العنوان</dt>
                                <dd class="font-semibold text-ink">{{ $o->title }}</dd>
                            </div>
                            <div>
                                <dd><a href="{{ $o->link }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-hover">فتح الديزاين <x-lucide-external-link class="size-4" /></a></dd>
                            </div>
                            @if ($o->notes)
                                <div>
                                    <dt class="mb-1 text-xs text-ink-dark">ملاحظات الديزاينر</dt>
                                    <dd class="whitespace-pre-line">{{ $o->notes }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>
                    @if ($o->content)
                        <div class="rounded-2xl border border-ink-light-active p-4">
                            <p class="mb-3 flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide-notebook-pen class="size-4" /> الكونتنت{{ $o->content->writer ? ' · '.$o->content->writer->name : '' }}</p>
                            @include('livewire.contents.partials.text', ['content' => $o->content])
                        </div>
                    @endif
                </div>

                <div class="mt-6">
                    @if ($this->canReview())
                        <div class="rounded-2xl border border-ink-light-active bg-cream/60 p-4 sm:p-5">
                            @error('status')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror
                            @if (! $rejecting)
                                <p class="mb-3 text-sm font-semibold text-ink">قرارك</p>
                                <div class="flex flex-wrap items-center gap-3">
                                    <x-button wire:click="approve" loading="approve" icon="badge-check">موافقة</x-button>
                                    <x-button variant="danger-outline" wire:click="$set('rejecting', true)" icon="message-square-warning">طلب تعديل</x-button>
                                </div>
                                <p class="mt-3 text-xs text-ink-soft">بتوافق على الكونتنت والديزاين مع بعض، والكرييتف بيروح للبصة الأخيرة. لو طلبت تعديل بيروح للديزاينر.</p>
                            @else
                                <form wire:submit="reject" class="space-y-4" novalidate>
                                    <x-textarea label="محتاج يتعدّل إيه؟" wire:model="reason" rows="3" maxlength="2000" hint="السبب بيوصل للديزاينر." x-init="$nextTick(() => $el.focus())" />
                                    <div class="flex flex-wrap items-center gap-3">
                                        <x-button type="submit" variant="danger" loading="reject" icon="send">إرسال طلب التعديل</x-button>
                                        <button type="button" wire:click="$set('rejecting', false)" class="link text-sm">رجوع</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                        @if ($this->counts['awaiting'] > 1)
                            <p class="mt-3 text-xs text-ink-soft">فاضل {{ $this->counts['awaiting'] - 1 }} غيره مستني موافقتك. بعد القرار هيفتح اللي بعده.</p>
                        @endif
                    @else
                        <div class="flex flex-wrap gap-3">
                            @if ($o->creative)
                                <x-button variant="secondary" icon="calendar-days" :href="route('clients.show', ['client' => $o->client_id, 'month' => $o->creative->date->format('Y-m'), 'creative' => $o->creative->id])">افتح الكرييتف</x-button>
                            @endif
                            <x-button variant="neutral" wire:click="closeItem">قفل</x-button>
                        </div>
                    @endif
                </div>

                @include('livewire.designs.partials.history', ['events' => $o->events])
            @elseif ($showItem)
                <x-empty-state icon="search-x" title="الديزاين ده مش موجود" description="يمكن اتمسح." />
            @endif
        </x-modal>
    @else
        {{-- Designer: their calendar --}}
        <x-page-header title="الديزاينات" subtitle="الكونتنت اللي الـ Team Leader إدّاهولك في نتيجة الشهر. افتح الكونتنت وارفع الصورة أو الفيديو بتاعه." />

        @if ($this->brands->isEmpty())
            <x-empty-state icon="briefcase" title="لسه مش متعيّن على أي براند" description="الـ Team Leader هيعيّنك على البراندات اللي هتشتغل عليها، وبعدها هيوصلك الكونتنت هنا." />
        @else
            <section class="mb-8" aria-labelledby="todo-h">
                <h2 id="todo-h" class="mb-3 text-base font-bold text-ink">عليك دلوقتي</h2>
                @if ($this->todo->isEmpty())
                    <p class="card p-4 text-sm text-ink-dark">مفيش كونتنت مستني ديزاين منك. أول ما الـ Team Leader يدّيك كونتنت هيظهر هنا، وهيوصلك إشعار.</p>
                @else
                    <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($this->todo as $t)
                            @php($turn = $this->queueKeys->search('design:'.$t->id))
                            @php($back = $t->design?->status === S::NeedsEdits)
                            <li wire:key="todo-{{ $t->id }}">
                                <button type="button" wire:click="openContent({{ $t->id }})" @class(['card flex w-full items-start gap-3 p-4 text-start transition hover:border-brand', 'border-danger/40' => $back])>
                                    <span @class(['grid size-10 shrink-0 place-items-center rounded-lg', 'bg-danger-light text-danger-dark' => $back, 'bg-cream text-brand-darker' => ! $back])>
                                        <x-dynamic-component :component="'lucide-'.($back ? 'message-square-warning' : $t->type->icon())" class="size-5" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-xs text-ink-soft">{{ $t->client->name }} · {{ $t->date->translatedFormat('l j F') }}</span>
                                        <span class="block truncate text-sm font-semibold text-ink">@if ($turn !== false)<span @class(['me-1 inline-grid size-5 place-items-center rounded-full text-[11px] font-bold', 'bg-brand text-white' => $turn === 0, 'bg-ink-light text-ink-dark-active' => $turn > 0])>{{ $turn + 1 }}</span>@endif{{ $t->title }}@if ($turn > 0) <x-lucide-lock class="inline size-3.5 text-ink-soft" />@endif</span>
                                        <span @class(['mt-0.5 block line-clamp-1 text-xs', 'text-danger-dark' => $back, 'text-ink-dark' => ! $back])>{{ $back ? $t->design->rejection_reason : 'محتاج '.$t->type->label() }}</span>
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section aria-labelledby="cal-h">
                <div class="mb-4 flex flex-wrap items-center gap-3">
                    <h2 id="cal-h" class="text-lg font-bold text-ink">النتيجة</h2>
                    @include('livewire.partials.month-nav', ['options' => $this->monthOptions(), 'month' => $month])
                    @if ($this->clientOptions->count() > 1)
                        <div class="w-56">
                            <x-select label="البراند" wire:model.live="clientFilter">
                                <option value="">كل البراندات</option>
                                @foreach ($this->clientOptions as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </x-select>
                        </div>
                    @endif
                </div>
                @include('livewire.partials.month-board', ['board' => $this->board, 'canFill' => false, 'canAdd' => false, 'showClient' => $this->clientOptions->count() > 1 && $clientFilter === ''])
            </section>

            <details class="card mt-8 p-4 sm:p-5">
                <summary class="cursor-pointer text-sm font-semibold text-ink">البراندات اللي عليك ({{ $this->brands->count() }}) وملفاتها</summary>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($this->brands as $brand)
                        <li wire:key="b-{{ $brand->id }}" class="rounded-xl bg-ink-light/60 p-3">
                            <p class="font-semibold text-ink">{{ $brand->name }}</p>
                            @if ($brand->field)<p class="text-xs text-ink-soft">{{ $brand->field }}</p>@endif
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach (['brief_link', 'branding_link', 'strategy_link'] as $key)
                                    @if ($brand->{$key})
                                        <a href="{{ $brand->{$key} }}" target="_blank" rel="noopener noreferrer" class="chip bg-white hover:bg-brand-light">{{ \App\Models\Client::LINKS[$key] }} <x-lucide-external-link class="ms-1 size-3" /></a>
                                    @endif
                                @endforeach
                            </div>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif

        {{-- One content + its design --}}
        @php($c = $this->content)
        @php($d = $c?->design)
        <x-modal wire:model="showContent" :title="$d ? 'الديزاين' : 'ارفع الديزاين'" maxWidth="max-w-3xl">
            @if ($showContent && $c)
                <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
                    <span class="font-semibold text-brand-dark">{{ $c->client->name }}</span>
                    <span class="text-ink-muted">·</span>
                    <span class="chip"><x-dynamic-component :component="'lucide-'.$c->type->icon()" class="me-1 size-3.5" /> {{ $c->type->label() }}</span>
                    @php([$stageLabel, $stageTone, $stageIcon] = $c->stageInfo())
                    <x-badge :tone="$stageTone" :icon="$stageIcon">{{ $stageLabel }}</x-badge>
                </div>

                <div class="grid gap-6 md:grid-cols-2">
                    <div class="rounded-2xl border border-ink-light-active p-4">
                        <p class="mb-3 flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide-notebook-pen class="size-4" /> الكونتنت{{ $c->writer ? ' · '.$c->writer->name : '' }}</p>
                        @include('livewire.contents.partials.text', ['content' => $c])
                    </div>

                    <div>
                        @if ($d && $d->status === S::NeedsEdits && $d->rejection_reason)
                            <div class="mb-4 rounded-xl bg-danger-light p-4 text-sm text-danger-darker" role="alert">
                                <p class="mb-1 font-semibold">الـ Team Leader طلب تعديل:</p>
                                <p class="whitespace-pre-line">{{ $d->rejection_reason }}</p>
                            </div>
                        @elseif ($d && $d->status === S::AwaitingApproval)
                            <p class="mb-4 rounded-xl bg-blue-50 p-3 text-sm text-blue-900">مستني موافقة الـ Team Leader. تقدر تعدّل فيه لحد ما يتوافق عليه.</p>
                        @elseif ($d)
                            <p class="mb-4 rounded-xl bg-brand-light p-3 text-sm text-brand-darker">اتوافق عليه ✓</p>
                        @endif

                        @if ($this->locked())
                            <p class="mb-4 flex items-start gap-2 rounded-xl bg-ink-light p-4 text-sm text-ink-dark"><x-lucide-lock class="mt-0.5 size-4 shrink-0" /> الكونتنت ده لسه مش عليه الدور. خلّص اللي قبله الأول حسب الترتيب في "تاسكاتي".</p>
                        @endif
                        @error('queue')<p class="mb-4 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror
                        @if ($this->canSave())
                            <form wire:submit="save" class="space-y-5" novalidate>
                                <x-input label="العنوان" wire:model="title" maxlength="150" />
                                <x-input label="لينك الديزاين" type="url" wire:model="link" placeholder="https://" hint="Drive أو Figma أو أي لينك الفريق يقدر يفتحه." />
                                <x-textarea label="ملاحظات (اختياري)" wire:model="notes" rows="2" hint="مثلًا: مقاسات، نسخة ستوري." />
                                <div class="flex flex-wrap items-center gap-3">
                                    <x-button type="submit" icon="send" loading="save">{{ $d ? ($d->status === S::NeedsEdits ? 'إرسال للموافقة تاني' : 'حفظ') : 'رفع وإرسال للموافقة' }}</x-button>
                                    <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                                    @if ($d && ! $c->creative)
                                        <button type="button" wire:click="$set('confirmDelete', true)" class="ms-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-danger-dark hover:bg-danger-light">
                                            <x-lucide-trash-2 class="size-4" /> مسح
                                        </button>
                                    @endif
                                </div>
                                @if ($confirmDelete)
                                    <div class="flex flex-wrap items-center gap-3 rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                                        <span class="flex-1">متأكد؟ الديزاين هيتمسح، والكونتنت يفضل عليك.</span>
                                        <x-button variant="danger" size="sm" wire:click="deleteDesign" loading="deleteDesign">مسح</x-button>
                                        <button type="button" wire:click="$set('confirmDelete', false)" class="link text-sm">لا</button>
                                    </div>
                                @endif
                            </form>
                        @elseif ($d)
                            <dl class="space-y-4 text-sm">
                                <div><dt class="mb-1 text-xs text-ink-dark">العنوان</dt><dd class="font-semibold text-ink">{{ $d->title }}</dd></div>
                                <div><a href="{{ $d->link }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-hover">فتح الديزاين <x-lucide-external-link class="size-4" /></a></div>
                            </dl>
                        @endif
                    </div>
                </div>

                @if ($d)
                    @include('livewire.designs.partials.history', ['events' => $d->events])
                @endif
            @endif
        </x-modal>
    @endif
</div>
