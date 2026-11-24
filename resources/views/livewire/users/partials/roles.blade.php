{{-- An employee's roles as badges. Expects $employee. --}}
<span class="inline-flex flex-wrap gap-1.5">
    @if ($employee->isOwner())<x-badge tone="success" icon="crown">صاحب الحساب</x-badge>@endif
    @foreach ($employee->roleList() as $r)
        <x-badge :tone="match ($r) { \App\Enums\Role::Lead => 'success', \App\Enums\Role::ContentCreator => 'info', \App\Enums\Role::Designer => 'warning', \App\Enums\Role::Developer => 'violet', default => 'neutral' }" :icon="$r === \App\Enums\Role::Developer ? 'code-xml' : null">{{ $r->label() }}{{ $r === \App\Enums\Role::Designer && $employee->specialty ? ' · '.$employee->specialty->label() : '' }}</x-badge>
    @endforeach
</span>
