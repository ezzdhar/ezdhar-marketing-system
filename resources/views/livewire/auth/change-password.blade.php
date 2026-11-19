<div class="flex min-h-dvh items-center justify-center px-6 py-12">
    <div class="w-full max-w-md">
        <img src="{{ asset('images/logo.png') }}" alt="ازدهار" class="mb-10 h-12 w-auto">
        <h1 class="text-2xl font-bold text-ink">أهلًا {{ auth()->user()->name }} 👋</h1>
        <p class="mb-8 mt-2 text-sm leading-relaxed text-ink-dark">
            أنت داخل بكلمة مرور مؤقتة. اختار كلمة مرور جديدة خاصة بيك عشان تكمل.
        </p>

        <form wire:submit="save" class="space-y-7" novalidate>
            <x-input label="كلمة المرور الجديدة" type="password" wire:model="password" surface="bg-cream" autocomplete="new-password" hint="8 حروف أو أرقام على الأقل" autofocus />
            <x-input label="تأكيد كلمة المرور" type="password" wire:model="password_confirmation" name="password_confirmation" surface="bg-cream" autocomplete="new-password" />
            <x-button type="submit" size="lg" class="w-full" loading="save">حفظ والمتابعة</x-button>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="mt-6 text-center">
            @csrf
            <button type="submit" class="text-sm text-ink-dark underline underline-offset-4 hover:text-ink">تسجيل الخروج</button>
        </form>
    </div>
</div>
