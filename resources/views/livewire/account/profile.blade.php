<div class="max-w-2xl space-y-6">
    <x-page-header title="حسابي" subtitle="{{ auth()->user()->email }} · {{ auth()->user()->role->label() }}" />

    <form wire:submit="saveName" class="card space-y-6 p-6 sm:p-8">
        <h2 class="text-base font-bold">البيانات</h2>
        <x-input label="الاسم" wire:model="name" />
        <x-button type="submit" loading="saveName">حفظ</x-button>
    </form>

    <form wire:submit="savePassword" class="card space-y-6 p-6 sm:p-8">
        <h2 class="text-base font-bold">تغيير كلمة المرور</h2>
        <x-input label="كلمة المرور الحالية" type="password" wire:model="current_password" autocomplete="current-password" />
        <x-input label="كلمة المرور الجديدة" type="password" wire:model="password" autocomplete="new-password" hint="8 حروف أو أرقام على الأقل" />
        <x-input label="تأكيد كلمة المرور" type="password" wire:model="password_confirmation" name="password_confirmation" autocomplete="new-password" />
        <x-button type="submit" loading="savePassword">تغيير كلمة المرور</x-button>
    </form>
</div>
