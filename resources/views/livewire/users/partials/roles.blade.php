{{-- An employee's roles as badges. Expects $employee. --}}
<span class="inline-flex flex-wrap gap-1.5">
    @foreach ($employee->roleList() as $r)
        <x-badge :tone="match ($r) { \App\Enums\Role::Lead => 'success', \App\Enums\Role::Admin => 'info', \App\Enums\Role::Designer => 'warning', default => 'neutral' }">{{ $r->label() }}{{ $r === \App\Enums\Role::Designer && $employee->specialty ? ' · '.$employee->specialty->label() : '' }}</x-badge>
    @endforeach
</span>
