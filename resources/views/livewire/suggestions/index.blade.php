@php use App\Models\Suggestion; @endphp
<div>
    @if ($isDeveloper)
        <x-page-header title="الاقتراحات" subtitle="اقتراحات الفريق على السيستم. محدش بيشوفها غيرك. غيّر الحالة أو رد، وصاحب الاقتراح بيوصله إشعار." />

        <div class="mb-6 flex flex-wrap gap-2" role="tablist">
            @foreach (['' => 'الكل'] + collect(Suggestion::STATUSES)->map(fn ($s) => $s[0])->all() as $key => $label)
                <button type="button" wire:click="setStatus('{{ $key }}')" role="tab" aria-selected="{{ $status === $key ? 'true' : 'false' }}"
                    @class(['inline-flex items-center gap-2 rounded-lg px-3.5 py-1.5 text-xs transition', 'bg-brand text-white' => $status === $key, 'bg-ink-light text-ink-dark-active hover:bg-ink-light-active' => $status !== $key])>
                    {{ $label }}
                    <span @class(['min-w-5 rounded-full px-1.5 text-[11px] font-bold leading-5', 'bg-white/25' => $status === $key, 'bg-white text-ink' => $status !== $key])>{{ $this->counts[$key] }}</span>
                </button>
            @endforeach
        </div>

        @if ($this->suggestions->isEmpty())
            <x-empty-state icon="lightbulb" title="مفيش اقتراحات هنا" description="لما حد من الفريق يبعت اقتراح هيظهر هنا، وهيوصلك إشعار." />
        @else
            <ul class="space-y-3">
                @foreach ($this->suggestions as $s)
                    @php([$sl, $st, $si] = $s->statusInfo())
                    <li wire:key="s-{{ $s->id }}">
                        <button type="button" wire:click="open({{ $s->id }})" @class(['card flex w-full items-start gap-4 p-4 text-start transition hover:border-brand sm:p-5', 'border-amber-300' => $s->status === 'new'])>
                            <x-avatar :user="$s->user ?? new \App\Models\User(['name' => '؟'])" />
                            <span class="min-w-0 flex-1">
                                <span class="mb-1 block text-xs text-ink-soft">{{ $s->user?->name ?? 'حساب اتمسح' }} · {{ $s->created_at->diffForHumans() }}</span>
                                <span class="line-clamp-2 block text-sm text-ink">{{ $s->body }}</span>
                            </span>
                            @if ($s->image_path)<x-lucide-image class="mt-1 size-5 shrink-0 text-ink-soft" />@endif
                            <x-badge :tone="$st" :icon="$si">{{ $sl }}</x-badge>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif

        @php($o = $this->opened)
        <x-modal wire:model="showItem" title="الاقتراح" maxWidth="max-w-2xl">
            @if ($showItem && $o)
                <p class="mb-4 text-xs text-ink-soft">{{ $o->user?->name ?? 'حساب اتمسح' }}{{ $o->user ? ' · '.$o->user->roleTitle() : '' }} · {{ $o->created_at->timezone(config('app.timezone'))->translatedFormat('j F، g:i a') }}</p>
                <p class="mb-6 whitespace-pre-line rounded-xl bg-ink-light p-4 text-sm leading-relaxed">{{ $o->body }}</p>
                @if ($o->image_path)
                    <a href="{{ route('suggestions.image', $o) }}" target="_blank" rel="noopener" class="mb-6 block overflow-hidden rounded-xl border border-ink-light-active">
                        <img src="{{ route('suggestions.image', $o) }}" alt="الصورة التوضيحية" class="max-h-96 w-full object-contain bg-ink-light/40">
                    </a>
                @endif
                <form wire:submit="saveReply" class="space-y-5" novalidate>
                    <x-select label="الحالة" wire:model="newStatus">
                        @foreach (Suggestion::STATUSES as $key => [$label])
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </x-select>
                    <x-textarea label="رد (اختياري)" wire:model="reply" rows="3" hint="الرد بيوصل لصاحب الاقتراح." />
                    <div class="flex flex-wrap items-center gap-3">
                        <x-button type="submit" icon="send" loading="saveReply">حفظ</x-button>
                        <x-button variant="neutral" x-on:click="open = false">قفل</x-button>
                        <button type="button" wire:click="deleteSuggestion" wire:confirm="تمسح الاقتراح ده؟" class="ms-auto inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-danger-dark hover:bg-danger-light"><x-lucide-trash-2 class="size-4" /> مسح</button>
                    </div>
                </form>
            @endif
        </x-modal>
    @else
        <x-page-header title="اقتراح للسيستم" subtitle="عندك فكرة تسهّل الشغل، أو حاجة محتاجة تتعدل أو تتزود؟ اكتبها هنا. الاقتراح بيوصل للديفلوبر بس." />

        <form wire:submit="send" class="card mb-8 space-y-5 p-5 sm:p-6" novalidate>
            <x-textarea label="اقتراحك" wire:model="body" rows="5" placeholder="مثلًا: لما بفتح صفحة الكونتنت عايز أشوف…" />
            <div>
                <p class="mb-2 text-sm font-semibold text-ink">صورة توضيحية (اختياري)</p>
                @if ($image && ! $errors->has('image'))
                    <div class="flex items-center gap-3">
                        <img src="{{ $image->temporaryUrl() }}" alt="" class="h-24 rounded-lg border border-ink-light-active object-cover">
                        <button type="button" wire:click="removeImage" class="link text-sm">شيل الصورة</button>
                    </div>
                @else
                    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-dashed border-ink-muted px-4 py-6 text-sm text-ink-dark hover:border-brand hover:bg-brand-light/40">
                        <x-lucide-image-plus class="size-5" />
                        <span wire:loading.remove wire:target="image">اختار صورة (لحد 5 ميجا)</span>
                        <span wire:loading wire:target="image">بيرفع…</span>
                        <input type="file" wire:model="image" accept="image/*" class="sr-only">
                    </label>
                @endif
                @error('image')<p class="mt-1.5 text-xs text-danger-dark">{{ $message }}</p>@enderror
            </div>
            <x-button type="submit" icon="send" loading="send">إرسال للديفلوبر</x-button>
        </form>

        @if ($this->mine->isNotEmpty())
            <h2 class="mb-3 text-base font-bold text-ink">اقتراحاتك</h2>
            <ul class="space-y-3">
                @foreach ($this->mine as $s)
                    @php([$sl, $st, $si] = $s->statusInfo())
                    <li wire:key="m-{{ $s->id }}" class="card p-4">
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <span class="text-xs text-ink-soft">{{ $s->created_at->diffForHumans() }}</span>
                            <x-badge :tone="$st" :icon="$si">{{ $sl }}</x-badge>
                        </div>
                        <p class="whitespace-pre-line text-sm text-ink">{{ $s->body }}</p>
                        @if ($s->image_path)
                            <a href="{{ route('suggestions.image', $s) }}" target="_blank" rel="noopener" class="link mt-2 inline-flex items-center gap-1 text-xs"><x-lucide-image class="size-4" /> الصورة</a>
                        @endif
                        @if ($s->reply)
                            <p class="mt-3 rounded-lg bg-brand-light/50 p-3 text-sm text-brand-darker"><b>رد الديفلوبر:</b> {{ $s->reply }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
</div>
