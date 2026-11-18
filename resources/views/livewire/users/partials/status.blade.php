@if (! $employee->active)
    <x-badge tone="danger" icon="ban">موقوف</x-badge>
@elseif ($employee->must_change_password)
    <x-badge tone="warning" icon="key-round">بانتظار أول دخول</x-badge>
@else
    <x-badge tone="success" icon="check">نشط</x-badge>
@endif
