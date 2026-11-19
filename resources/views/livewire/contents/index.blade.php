@php
    use App\Enums\ContentStatus as S;
    use App\Models\Content;
    $subtitle = $role === 'lead'
        ? 'كونتنت الكونتنت كرييتورز. وافق عليه عشان يروح للديزاينرز، أو اطلب تعديل بالسبب.'
        : 'اكتب كونتنت البوستات للبراندات اللي عليك، وحدد محتاج جرافيك ولا فيديو. بعد الموافقة بيروح للديزاينر، وبعدين للأدمن.';
    $empty = [
        'needs_edits' => $role === 'writer' ? ['party-popper', 'مفيش تعديلات مطلوبة منك', 'لو الـ Team Leader طلب تعديل على كونتنت هيظهر هنا مع السبب.'] : ['message-square-warning', 'مفيش كونتنت راجع للتعديل', 'لما تطلب تعديل على كونتنت هيفضل هنا لحد ما يتعدّل.'],
        'awaiting' => $role === 'lead' ? ['inbox', 'مفيش كونتنت مستنيك', 'أول ما كونتنت كرييتور يبعت كونتنت هيظهر هنا، وهيوصلك إشعار.'] : ['hourglass', 'مفيش حاجة مستنية الموافقة', 'الكونتنت اللي بتبعته بيظهر هنا لحد ما الـ Team Leader يرد.'],
        'design' => ['palette', 'مفيش كونتنت في الديزاين', 'الكونتنت اللي اتوافق عليه بيفضل هنا لحد ما الديزاين بتاعه يتوافق عليه.'],
        'done' => ['check-check', 'لسه مفيش كونتنت جاهز', 'لما الكونتنت والديزاين بتوعه يتوافق عليهم، بيروحوا للأدمن ويظهروا هنا.'],
    ][$tab];
@endphp
<div>
    <x-page-header title="الكونتنت" :subtitle="$subtitle">
        <x-slot:actions>
            <div>
                @if ($role === 'writer' && $this->clientOptions->isNotEmpty())
                    <x-button icon="plus" wire:click="create">كونتنت جديد</x-button>
                @endif
            </div>
        </x-slot:actions>
    </x-page-header>

    @if ($role === 'writer' && $this->clientOptions->isEmpty())
        <x-empty-state icon="briefcase" title="لسه مش متعيّن على أي براند" description="الـ Team Leader هيعيّنك على البراندات اللي هتكتب لها، وبعدها تقدر تضيف الكونتنت هنا." />
    @else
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
                    @php([$stageLabel, $stageTone, $stageIcon] = Content::STAGES[$c->stage()])
                    <li wire:key="c-{{ $c->id }}" class="card flex flex-wrap items-center gap-4 p-4 sm:flex-nowrap sm:p-5">
                        <div class="grid size-12 shrink-0 place-items-center rounded-xl bg-cream text-brand-darker" title="محتاج {{ $c->type->label() }}">
                            <x-dynamic-component :component="'lucide-'.$c->type->icon()" class="size-6" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="mb-1 flex flex-wrap items-center gap-2 text-xs text-ink-soft">
                                <span class="font-semibold text-brand-dark">{{ $c->client->name }}</span>
                                <span>·</span>
                                <span>محتاج {{ $c->type->label() }}</span>
                                @if ($role === 'lead' && $c->writer)<span>·</span><span>{{ $c->writer->name }}</span>@endif
                                @if ($c->designer)<span>·</span><span>الديزاينر: {{ $c->designer->name }}</span>@endif
                            </div>
                            <p class="truncate text-base font-semibold text-ink">{{ $c->title }}</p>
                            @if ($c->status === S::NeedsEdits && $c->rejection_reason)
                                <p class="mt-1 line-clamp-2 text-sm text-danger-dark"><x-lucide-message-square-warning class="inline size-4" /> {{ $c->rejection_reason }}</p>
                            @else
                                <p class="mt-1 line-clamp-1 text-sm text-ink-dark">{{ $c->body }}</p>
                            @endif
                        </div>
                        <div class="flex w-full flex-wrap items-center justify-between gap-2 sm:w-auto sm:justify-end">
                            <x-badge :tone="$stageTone" :icon="$stageIcon">{{ $stageLabel }}</x-badge>
                            @if ($role === 'lead' && $c->status === S::AwaitingApproval)
                                <x-button size="sm" icon="eye" wire:click="open({{ $c->id }})">مراجعة</x-button>
                            @elseif ($role === 'writer' && $c->status === S::NeedsEdits)
                                <x-button size="sm" icon="pencil-line" wire:click="edit({{ $c->id }})">تعديل</x-button>
                            @else
                                <x-button size="sm" variant="neutral" wire:click="open({{ $c->id }})">تفاصيل</x-button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif

    {{-- Details / review --}}
    @php($o = $this->opened)
    <x-modal wire:model="showItem" :title="$o && $this->canReview() ? 'مراجعة الكونتنت' : 'تفاصيل الكونتنت'" maxWidth="max-w-2xl">
        @if ($showItem && $o)
            @php([$stageLabel, $stageTone, $stageIcon] = Content::STAGES[$o->stage()])
            <div class="mb-6 flex flex-wrap items-center gap-2 text-sm">
                <span class="font-semibold text-brand-dark">{{ $o->client->name }}</span>
                <span class="text-ink-muted">·</span>
                <span class="chip"><x-dynamic-component :component="'lucide-'.$o->type->icon()" class="me-1 size-3.5" /> محتاج {{ $o->type->label() }}</span>
                <x-badge :tone="$stageTone" :icon="$stageIcon">{{ $stageLabel }}</x-badge>
            </div>
            @if ($o->writer)
                <p class="-mt-3 mb-6 text-xs text-ink-soft">كتبه {{ $o->writer->name }}@if ($o->submitted_at)، {{ $o->submitted_at->diffForHumans() }}@endif</p>
            @endif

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
                    <div class="rounded-2xl border border-ink-light-active bg-cream/60 p-4 sm:p-5">
                        @error('status')<p class="mb-3 rounded-lg bg-danger-light p-3 text-sm text-danger-darker" role="alert">{{ $message }}</p>@enderror
                        @if (! $rejecting)
                            <p class="mb-3 text-sm font-semibold text-ink">قرارك</p>
                            <div class="flex flex-wrap items-center gap-3">
                                <x-button wire:click="approve" loading="approve" icon="badge-check">موافقة</x-button>
                                <x-button variant="danger-outline" wire:click="$set('rejecting', true)" icon="message-square-warning">طلب تعديل</x-button>
                            </div>
                            <p class="mt-3 text-xs text-ink-soft">بعد الموافقة بيروح لديزاينرز البراند اللي تخصصهم {{ $o->type->label() }}.</p>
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
                @else
                    <div class="flex flex-wrap gap-3">
                        @if ($workflow->canEdit(auth()->user(), $o))
                            <x-button icon="pencil-line" wire:click="edit({{ $o->id }})">تعديل</x-button>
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
        <x-modal wire:model="showForm" :title="$editingId ? 'تعديل الكونتنت' : 'كونتنت جديد'" maxWidth="max-w-2xl">
            @if ($showForm)
                @if ($e && $e->status === S::NeedsEdits && $e->rejection_reason)
                    <div class="mb-6 rounded-xl bg-danger-light p-4 text-sm text-danger-darker" role="alert">
                        <p class="mb-1 font-semibold">الـ Team Leader طلب تعديل:</p>
                        <p class="whitespace-pre-line">{{ $e->rejection_reason }}</p>
                    </div>
                @endif
                <form wire:submit="save" class="space-y-6" novalidate>
                    @if ($editingId)
                        <p class="text-sm"><span class="text-ink-dark">البراند:</span> <b>{{ $e?->client?->name }}</b></p>
                    @else
                        <x-select label="البراند" wire:model="formClient">
                            <option value="">اختار…</option>
                            @foreach ($this->clientOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-select>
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
                        <p class="mt-2 text-xs text-ink-soft">بيروح لديزاينرز البراند اللي تخصصهم ده بس.</p>
                    </fieldset>
                    <x-textarea label="الكونتنت" wire:model="body" rows="8" hint="النص اللي هيتنشر، والديزاينر هيعمل الديزاين على أساسه." />
                    <x-textarea label="ملاحظات للديزاينر (اختياري)" wire:model="notes" rows="2" />
                    <div class="flex flex-wrap items-center gap-3">
                        <x-button type="submit" icon="send" loading="save">{{ $e?->status === S::NeedsEdits ? 'إرسال للموافقة تاني' : ($editingId ? 'حفظ' : 'إرسال للموافقة') }}</x-button>
                        <x-button variant="neutral" x-on:click="open = false">إلغاء</x-button>
                        @if ($editingId)
                            <button type="button" wire:click="$set('confirmDelete', true)" class="ms-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-danger-dark hover:bg-danger-light">
                                <x-lucide-trash-2 class="size-4" /> مسح
                            </button>
                        @endif
                    </div>
                    @if ($confirmDelete)
                        <div class="flex flex-wrap items-center gap-3 rounded-xl bg-danger-light p-4 text-sm text-danger-darker">
                            <span class="flex-1">متأكد؟ الكونتنت هيتمسح خالص.</span>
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
