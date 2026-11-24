@if (! auth()->user()->canManage($employee))
    <p class="text-end text-xs text-ink-soft">{{ $employee->isOwner() ? 'صاحب الحساب — محدش يقدر يعدّله أو يمسحه' : 'تيم ليدر — صاحب الحساب بس يقدر يعدّله' }}</p>
@else
<div class="flex flex-wrap items-center justify-end gap-1">
    @unless ($employee->hasRole('lead', 'developer'))
        <x-button variant="ghost" size="sm" icon="list-ordered" :href="route('users.tasks', $employee)">التاسكات</x-button>
    @endunless
    <x-button variant="ghost" size="sm" icon="pencil" wire:click="edit({{ $employee->id }})">تعديل</x-button>
    <x-button variant="ghost" size="sm" icon="key-round" wire:click="openReset({{ $employee->id }})">كلمة المرور</x-button>
    @if ($employee->active)
        <x-button variant="ghost" size="sm" icon="ban" class="!text-danger-dark hover:!bg-danger-light" wire:click="confirmDeactivate({{ $employee->id }})">إيقاف</x-button>
    @else
        <x-button variant="ghost" size="sm" icon="rotate-ccw" wire:click="activate({{ $employee->id }})">تفعيل</x-button>
        <x-button variant="ghost" size="sm" icon="trash-2" class="!text-danger-dark hover:!bg-danger-light" wire:click="confirmDeleteUser({{ $employee->id }})">مسح</x-button>
    @endif
</div>
@endif
