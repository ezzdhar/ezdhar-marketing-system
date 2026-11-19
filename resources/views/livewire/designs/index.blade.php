@php
    use App\Enums\DesignStatus as S;
    $subtitle = [
        'designer' => 'ارفع لينكات الديزاينات اللي عملتها للبراندات اللي عليك. الـ Team Leader بيراجعها، وبعدها الأدمن بيحدد يوم نزولها.',
        'lead' => 'ديزاينات الديزاينرز. وافق عليها عشان تبقى متاحة للأدمنز، أو اطلب تعديل بالسبب.',
        'admin' => 'ديزاينات اتوافق عليها لبراندات انت عليها. افتح يوم في كالندر العميل واختار الديزاين من فورم الكرييتف.',
    ][$role];
    $empty = [
        'contents' => ['notebook-pen', 'مفيش كونتنت مستنيك', 'لما كونتنت يتوافق عليه لبراند انت عليه وتخصصه زي تخصصك، هيظهر هنا عشان تعمله الديزاين.'],
        'needs_edits' => $role === 'designer' ? ['party-popper', 'مفيش تعديلات مطلوبة منك', 'لو الـ Team Leader طلب تعديل على ديزاين هيظهر هنا مع السبب.'] : ['message-square-warning', 'مفيش ديزاينات راجعة للتعديل', 'لما تطلب تعديل على ديزاين هيفضل هنا لحد ما الديزاينر يعدّله.'],
        'awaiting' => $role === 'lead' ? ['inbox', 'مفيش ديزاينات مستنياك', 'أول ما ديزاينر يرفع ديزاين هيظهر هنا، وهيوصلك إشعار.'] : ['hourglass', 'مفيش حاجة مستنية الموافقة', 'الديزاينات اللي بترفعها بتظهر هنا لحد ما الـ Team Leader يرد.'],
        'available' => ['images', 'مفيش ديزاينات جاهزة', $role === 'admin' ? 'أول ما الـ Team Leader يوافق على ديزاين لبراند انت عليه هيظهر هنا، وهيوصلك إشعار.' : 'الديزاينات اللي اتوافق عليها ولسه ما اتستخدمتش بتظهر هنا.'],
        'used' => ['calendar-check', 'لسه مفيش ديزاينات اتستخدمت', 'لما أدمن يحط الديزاين في كرييتف ويحدد يومه، هيظهر هنا.'],
    ][$tab];
@endphp
<div>
    <x-page-header title="الديزاينات" :subtitle="$subtitle">
        <x-slot:actions>
            <div>
                @if ($role === 'designer' && $this->clientOptions->isNotEmpty())
                    <x-button icon="plus" wire:click="create">ديزاين جديد</x-button>
                @endif
            </div>
        </x-slot:actions>
    </x-page-header>

    @if (count($this->views()) > 1)
        <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
            <span class="text-ink-soft">بتشتغل هنا كـ</span>
            @foreach ($this->views() as $key => $label)
                <button type="button" wire:click="setView('{{ $key }}')" @class(['rounded-full border px-3.5 py-1 transition', 'border-brand bg-brand-light font-semibold text-brand-dark' => $role === $key, 'border-ink-light-active bg-white text-ink-dark-active hover:bg-ink-light' => $role !== $key])>{{ $label }}</button>
            @endforeach
        </div>
    @endif

    {{-- Designer: their brands and files --}}
    @if ($role === 'designer')
        @if ($this->brands->isEmpty())
            <x-empty-state icon="briefcase" title="لسه مش متعيّن على أي براند" description="الـ Team Leader هيعيّنك على البراندات اللي هتشتغل عليها، وبعدها تقدر ترفع ديزايناتك هنا." class="mb-6" />
        @else
            <details class="card mb-6 p-4 sm:p-5" @if($this->brands->count() <= 2) open @endif>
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
    @endif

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
    @elseif ($tab === 'contents')
        <ul class="space-y-3">
            @foreach ($this->items as $c)
                @php($mine = $c->designer_id === auth()->id())
                <li wire:key="cn-{{ $c->id }}" class="card p-4 sm:p-5">
                    <div class="flex flex-wrap items-start gap-4 sm:flex-nowrap">
                        <div class="grid size-12 shrink-0 place-items-center rounded-xl bg-cream text-brand-darker"><x-lucide-notebook-pen class="size-6" /></div>
                        <div class="min-w-0 flex-1">
                            <div class="mb-1 flex flex-wrap items-center gap-2 text-xs text-ink-soft">
                                <span class="font-semibold text-brand-dark">{{ $c->client->name }}</span>
                                <span>·</span><span>محتاج {{ $c->type->label() }}</span>
                                @if ($c->writer)<span>·</span><span>كتبه {{ $c->writer->name }}</span>@endif
                                @if ($mine)<x-badge tone="info" icon="pen-tool">شغّال عليه</x-badge>@endif
                            </div>
                            <p class="text-base font-semibold text-ink">{{ $c->title }}</p>
                            <p class="mt-1 line-clamp-3 whitespace-pre-line text-sm text-ink-dark">{{ $c->body }}</p>
                            @if ($c->notes)<p class="mt-1 text-xs text-ink-soft">ملاحظات: {{ $c->notes }}</p>@endif
                        </div>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
                        @if ($mine)
                            <button type="button" wire:click="unclaimContent({{ $c->id }})" class="link text-sm">سيبه لحد تاني</button>
                        @else
                            <x-button size="sm" variant="secondary" icon="hand" wire:click="claimContent({{ $c->id }})" loading="claimContent">هشتغل عليه</x-button>
                        @endif
                        <x-button size="sm" icon="upload" wire:click="designFor({{ $c->id }})">رفع الديزاين</x-button>
                    </div>
                </li>
            @endforeach
        </ul>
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
                            <span>·</span>
                            <span>{{ $d->type->label() }}</span>
                            @if ($d->content_id)<span>·</span><span class="inline-flex items-center gap-1"><x-lucide-notebook-pen class="size-3.5" /> بالكونتنت</span>@endif
                            @if ($role !== 'designer' && $d->designer)<span>·</span><span>{{ $d->designer->name }}</span>@endif
                        </div>
                        <p class="truncate text-base font-semibold text-ink">{{ $d->title }}</p>
                        @if ($d->status === S::NeedsEdits && $d->rejection_reason)
                            <p class="mt-1 line-clamp-2 text-sm text-danger-dark"><x-lucide-message-square-warning class="inline size-4" /> {{ $d->rejection_reason }}</p>
                        @elseif ($d->creative)
                            <p class="mt-1 text-xs text-ink-soft">في كرييتف يوم {{ $d->creative->date->translatedFormat('l j F') }} — "{{ $d->creative->title }}"</p>
                        @elseif ($d->status === S::AwaitingApproval && $d->submitted_at)
                            <p class="mt-1 text-xs text-ink-soft">اترفع {{ $d->submitted_at->diffForHumans() }}</p>
                        @elseif ($d->approved_at)
                            <p class="mt-1 text-xs text-ink-soft">اتوافق عليه {{ $d->approved_at->diffForHumans() }}</p>
                        @endif
                    </div>

                    <div class="flex w-full flex-wrap items-center justify-between gap-2 sm:w-auto sm:justify-end">
                        <a href="{{ $d->link }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-ink-muted bg-white px-3 text-sm font-semibold text-ink-dark-active hover:bg-ink-light">
                            <x-lucide-external-link class="size-4" /> فتح
                        </a>
                        @if ($role === 'lead' && $d->status === S::AwaitingApproval)
                            <x-button size="sm" icon="eye" wire:click="open({{ $d->id }})">مراجعة</x-button>
                        @elseif ($role === 'designer' && $d->status === S::NeedsEdits)
                            <x-button size="sm" icon="pencil-line" wire:click="edit({{ $d->id }})">تعديل</x-button>
                        @elseif ($role === 'admin' && ! $d->creative)
                            <x-button size="sm" icon="calendar-plus" :href="route('clients.show', $d->client_id)">كالندر العميل</x-button>
                        @else
                            <x-button size="sm" variant="neutral" wire:click="open({{ $d->id }})">تفاصيل</x-button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($this->items->count() >= 200)
            <p class="mt-4 text-center text-xs text-ink-soft">بيظهر أول 200 بس. استخدم فلتر البراند.</p>
        @endif
    @endif

    {{-- Details / review --}}
    @php($o = $this->opened)
    <x-modal wire:model="showItem" :title="$o && $this->canReview() ? 'مراجعة الديزاين' : 'تفاصيل الديزاين'" maxWidth="max-w-2xl">
        @if ($showItem && $o)
            <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
                <span class="font-semibold text-brand-dark">{{ $o->client->name }}</span>
                <span class="text-ink-muted">·</span>
                <span class="chip"><x-dynamic-component :component="'lucide-'.$o->type->icon()" class="me-1 size-3.5" /> {{ $o->type->label() }}</span>
                @if ($o->creative)
                    <x-badge tone="success" icon="calendar-check">اتستخدم</x-badge>
                @else
                    <x-badge :tone="$o->status->tone()" :icon="$o->status->icon()">{{ $o->status->label() }}</x-badge>
                @endif
            </div>
            @if ($o->designer)
                <p class="-mt-3 mb-6 text-xs text-ink-soft">رفعه {{ $o->designer->name }}@if ($o->submitted_at)، {{ $o->submitted_at->diffForHumans() }}@endif</p>
            @endif

            @if ($o->status === S::NeedsEdits && $o->rejection_reason)
                <div class="mb-6 rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                    <p class="mb-1 font-semibold">طلب تعديل:</p>
                    <p class="whitespace-pre-line">{{ $o->rejection_reason }}</p>
                </div>
            @endif

            @if ($o->content)
                <div class="mb-6 rounded-2xl border border-ink-light-active p-4">
                    <p class="mb-3 flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide-notebook-pen class="size-4" /> الكونتنت{{ $o->content->writer ? ' — كتبه '.$o->content->writer->name : '' }}</p>
                    @include('livewire.contents.partials.text', ['content' => $o->content])
                </div>
            @endif

            <dl class="space-y-5 text-sm">
                <div>
                    <dt class="mb-1 text-xs text-ink-dark">العنوان</dt>
                    <dd class="font-semibold text-ink">{{ $o->title }}</dd>
                </div>
                <div>
                    <dt class="mb-1 text-xs text-ink-dark">لينك الديزاين</dt>
                    <dd><a href="{{ $o->link }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-9 items-center gap-1.5 rounded-lg bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-hover">فتح الديزاين <x-lucide-external-link class="size-4" /></a></dd>
                </div>
                @if ($o->notes)
                    <div>
                        <dt class="mb-1 text-xs text-ink-dark">ملاحظات الديزاينر</dt>
                        <dd class="whitespace-pre-line">{{ $o->notes }}</dd>
                    </div>
                @endif
                @if ($o->creative)
                    <div>
                        <dt class="mb-1 text-xs text-ink-dark">الكرييتف</dt>
                        <dd>
                            @if ($role === 'designer')
                                "{{ $o->creative->title }}" يوم {{ $o->creative->date->translatedFormat('l j F') }}
                            @else
                                <a href="{{ route('clients.show', ['client' => $o->client_id, 'month' => $o->creative->date->format('Y-m'), 'creative' => $o->creative->id]) }}" wire:navigate.hover class="link">"{{ $o->creative->title }}" يوم {{ $o->creative->date->translatedFormat('l j F') }}</a>
                            @endif
                        </dd>
                    </div>
                @endif
            </dl>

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
                            <p class="mt-3 text-xs text-ink-soft">{{ $o->content_id ? 'بتوافق على الكونتنت والديزاين مع بعض. لو طلبت تعديل بيروح للديزاينر.' : 'بعد الموافقة بيبقى متاح لأدمنز البراند يحطوه في كرييتف ويحددوا يومه.' }}</p>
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
                        @if ($workflow->canEdit(auth()->user(), $o))
                            <x-button icon="pencil-line" wire:click="edit({{ $o->id }})">تعديل</x-button>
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

    {{-- Designer: upload / edit --}}
    @if ($role === 'designer')
        @php($e = $this->editing)
        <x-modal wire:model="showForm" :title="$editingId ? 'تعديل الديزاين' : 'ديزاين جديد'" maxWidth="max-w-2xl">
            @if ($showForm)
                @if ($e && $e->status === S::NeedsEdits && $e->rejection_reason)
                    <div class="mb-6 rounded-xl bg-danger-light p-4 text-sm text-danger-darker" role="alert">
                        <p class="mb-1 font-semibold">الـ Team Leader طلب تعديل:</p>
                        <p class="whitespace-pre-line">{{ $e->rejection_reason }}</p>
                    </div>
                @elseif ($e)
                    <p class="mb-6 rounded-xl bg-blue-50 p-3 text-sm text-blue-900">مستني موافقة الـ Team Leader. تقدر تعدّل فيه لحد ما يتوافق عليه.</p>
                @endif

                @if ($this->formContent)
                    <div class="mb-6 rounded-2xl border border-ink-light-active p-4">
                        <p class="mb-3 flex items-center gap-2 text-sm font-semibold text-ink"><x-lucide-notebook-pen class="size-4" /> الكونتنت اللي بتعمله الديزاين</p>
                        @include('livewire.contents.partials.text', ['content' => $this->formContent])
                    </div>
                @endif
                <form wire:submit="save" class="space-y-6" novalidate>
                    @if ($editingId || $this->formContent)
                        <p class="text-sm"><span class="text-ink-dark">البراند:</span> <b>{{ $e?->client?->name ?? $this->formContent?->client?->name }}</b></p>
                    @else
                        <x-select label="البراند" wire:model="formClient">
                            <option value="">اختار…</option>
                            @foreach ($this->clientOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-select>
                    @endif
                    <x-input label="العنوان / الفكرة" wire:model="title" maxlength="150" />
                    <x-input label="لينك الديزاين" type="url" wire:model="link" placeholder="https://" hint="Drive أو Figma أو أي لينك الأدمن يقدر يفتحه." />
                    <x-textarea label="ملاحظات (اختياري)" wire:model="notes" rows="2" hint="مثلًا: مقاسات، نسخة ستوري، مناسبة معينة." />

                    <div class="flex flex-wrap items-center gap-3">
                        <x-button type="submit" icon="send" loading="save">{{ $e?->status === S::NeedsEdits ? 'إرسال للموافقة تاني' : ($editingId ? 'حفظ' : 'رفع وإرسال للموافقة') }}</x-button>
                        <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                        @if ($editingId)
                            <button type="button" wire:click="$set('confirmDelete', true)" class="ms-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-danger-dark hover:bg-danger-light">
                                <x-lucide-trash-2 class="size-4" /> مسح
                            </button>
                        @endif
                    </div>
                    @if ($confirmDelete)
                        <div class="flex flex-wrap items-center gap-3 rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                            <span class="flex-1">متأكد؟ الديزاين هيتمسح خالص.</span>
                            <x-button variant="danger" size="sm" wire:click="delete" loading="delete">مسح</x-button>
                            <button type="button" wire:click="$set('confirmDelete', false)" class="link text-sm">لا</button>
                        </div>
                    @endif
                </form>

                @if ($e)
                    @include('livewire.designs.partials.history', ['events' => $e->events])
                @endif
            @endif
        </x-modal>
    @endif
</div>
