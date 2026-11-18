@php($user = auth()->user())
@php($nav = \App\Support\Navigation::for($user))
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#27a853">
    <title>{{ isset($title) ? $title.' · ' : '' }}ازدهار</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh" x-data="{ nav: false }">
<div class="flex min-h-dvh">
    {{-- Sidebar: fixed on desktop, slide-over on mobile --}}
    <div x-show="nav" x-cloak x-transition.opacity x-on:click="nav = false" class="fixed inset-0 z-30 bg-black/40 lg:hidden"></div>
    <aside class="fixed inset-y-0 right-0 z-40 flex w-72 translate-x-full flex-col bg-[#f7f7f7] shadow-[0_0_24px_rgba(0,0,0,0.06)] transition-transform duration-200 lg:sticky lg:top-0 lg:h-dvh lg:w-64 lg:translate-x-0"
           :class="nav && '!translate-x-0'" aria-label="القائمة الرئيسية">
        <div class="flex items-center justify-between px-6 pb-5 pt-7">
            <a href="{{ route('home') }}" wire:navigate class="block" aria-label="ازدهار — الرئيسية">
                <img src="{{ asset('images/logo.svg') }}" alt="ازدهار" class="h-8 w-auto">
            </a>
            <button type="button" class="rounded-lg p-1.5 text-ink-dark hover:bg-ink-light-active lg:hidden" x-on:click="nav = false" aria-label="إغلاق القائمة">
                <x-lucide-x class="size-6" />
            </button>
        </div>
        <div class="mx-6 border-t border-ink-light-active"></div>

        <nav class="flex-1 space-y-2 px-6 py-6">
            @foreach ($nav as $item)
                @php($active = request()->routeIs(\Illuminate\Support\Str::before($item['route'], '.').'*'))
                <a href="{{ route($item['route']) }}" wire:navigate
                   @class([
                       'flex items-center gap-3 rounded-lg px-4 py-2.5 text-sm transition',
                       'bg-brand text-white shadow-sm' => $active,
                       'text-ink-dark-active hover:bg-ink-light-active/60' => ! $active,
                   ])
                   @if($active) aria-current="page" @endif>
                    <x-dynamic-component :component="'lucide-'.$item['icon']" class="size-5" />
                    <span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        </nav>

        <div class="border-t border-ink-light-active bg-[#f2f2f2] px-6 py-5">
            <div class="flex items-center gap-3">
                <x-avatar :user="$user" />
                <a href="{{ route('profile') }}" wire:navigate class="min-w-0 flex-1 rounded-lg hover:opacity-80">
                    <p class="truncate text-sm font-semibold text-ink">{{ $user->name }}</p>
                    <p class="text-xs text-brand-dark">{{ $user->role->label() }}</p>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-lg p-2 text-ink-dark hover:bg-ink-light-active hover:text-danger-dark" title="تسجيل الخروج" aria-label="تسجيل الخروج">
                        <x-lucide-log-out class="size-5 -scale-x-100" />
                    </button>
                </form>
            </div>
        </div>
    </aside>

    {{-- Main --}}
    <div class="min-w-0 flex-1 px-4 pb-16 pt-4 sm:px-8 lg:px-12 lg:pt-6">
        <header class="mb-8 flex h-16 items-center justify-between gap-4 rounded-2xl bg-white px-4 shadow-[0_4px_24px_rgba(0,0,0,0.06)] sm:px-6 lg:h-20">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" class="rounded-lg p-2 text-ink-dark hover:bg-ink-light lg:hidden" x-on:click="nav = true" aria-label="فتح القائمة">
                    <x-lucide-menu class="size-6" />
                </button>
                @isset($back)
                    <a href="{{ $back }}" wire:navigate class="grid size-10 shrink-0 place-items-center rounded-full bg-ink-light text-ink-dark-active hover:bg-ink-light-active" aria-label="رجوع">
                        <x-lucide-arrow-right class="size-5" />
                    </a>
                @endisset
                <p class="truncate text-base font-bold text-ink">{{ $heading ?? '' }}</p>
            </div>
            <div x-data="{ open: false }" class="relative">
                <button type="button" x-on:click="open = !open" class="relative rounded-lg p-2 text-ink-dark-active hover:bg-ink-light" aria-label="الإشعارات">
                    <x-lucide-bell class="size-6" />
                </button>
                <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition.origin.top.left
                     class="absolute left-0 top-12 z-30 w-80 overflow-hidden rounded-2xl bg-white shadow-[0_8px_32px_rgba(0,0,0,0.12)]">
                    <p class="border-b border-ink-light px-4 py-3 text-sm font-semibold">الإشعارات</p>
                    <p class="px-4 py-8 text-center text-sm text-ink-soft">لا توجد إشعارات حاليًا</p>
                </div>
            </div>
        </header>

        <main>
            {{ $slot }}
        </main>
    </div>
</div>

{{-- Toasts: $this->dispatch('toast', message: '...', type: 'success'|'error') --}}
<div x-data="{ toasts: [] }"
     x-on:toast.window="const t = { id: Date.now(), ...$event.detail }; toasts.push(t); setTimeout(() => toasts = toasts.filter(i => i.id !== t.id), 4000)"
     class="pointer-events-none fixed bottom-6 left-1/2 z-[60] flex w-full max-w-sm -translate-x-1/2 flex-col gap-2 px-4" aria-live="polite">
    <template x-for="t in toasts" :key="t.id">
        <div x-transition class="pointer-events-auto flex items-center gap-3 rounded-xl px-4 py-3 text-sm text-white shadow-lg"
             :class="t.type === 'error' ? 'bg-danger-dark' : 'bg-ink'">
            <span x-text="t.message"></span>
        </div>
    </template>
</div>
@if (session('toast'))
    <script>document.addEventListener('livewire:navigated', () => window.dispatchEvent(new CustomEvent('toast', { detail: { message: @js(session('toast')), type: 'success' } })), { once: true });</script>
@endif
@livewireScripts
</body>
</html>
