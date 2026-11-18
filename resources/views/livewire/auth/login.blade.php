<div class="grid min-h-dvh lg:grid-cols-[1fr_46%]">
    <section class="flex items-center justify-center px-6 py-12 sm:px-12">
        <div class="w-full max-w-[33rem]">
            <img src="{{ asset('images/logo.svg') }}" alt="ازدهار" class="mb-10 h-12 w-auto">

            <h1 class="mb-2 text-2xl font-bold text-ink lg:hidden">مرحبا بعودتك</h1>
            <p class="mb-8 text-sm text-ink-soft lg:hidden">سجّل دخولك للوصول إلى حسابك ومتابعة أعمالك.</p>

            @if (session('status'))
                <div class="mb-6 rounded-xl bg-danger-light px-4 py-3 text-sm text-danger-dark" role="alert">{{ session('status') }}</div>
            @endif

            <form wire:submit="login" class="space-y-7" novalidate>
                <x-input label="البريد الإلكتروني" type="email" wire:model="email" surface="bg-cream" autocomplete="username" autofocus />
                <x-input label="كلمة المرور" type="password" wire:model="password" surface="bg-cream" autocomplete="current-password" />

                <label class="flex items-center gap-2 text-sm text-ink-dark-active">
                    <input type="checkbox" wire:model="remember" class="size-4 rounded border-ink-muted accent-brand">
                    تذكرني على هذا الجهاز
                </label>

                <x-button type="submit" size="lg" class="w-full" loading="login">دخول</x-button>
            </form>

            <p class="mt-6 text-center text-sm text-ink-dark">
                نسيت كلمة المرور؟ تواصل مع الـ Team Leader لإعادة تعيينها.
            </p>
        </div>
    </section>

    <section class="relative hidden items-center justify-center overflow-hidden bg-gradient-to-b from-brand via-brand-dark-hover to-brand-darker px-12 text-center text-white lg:flex">
        <div>
            <h2 class="text-5xl font-bold leading-tight">مرحبا بعودتك</h2>
            <p class="mt-6 text-lg font-semibold">سجّل دخولك للوصول إلى حسابك ومتابعة أعمالك بكل سهولة.</p>
        </div>
    </section>
</div>
