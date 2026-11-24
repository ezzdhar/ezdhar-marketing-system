<?php

namespace App\Livewire\Users;

use App\Enums\Role;
use App\Enums\Specialty;
use App\Models\User;
use App\Services\EmployeeWorkload;
use App\Services\SessionTerminator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Lead-only: employees and their roles. Someone can hold several roles (Team Leader stands
 * alone). Taking a role away from someone with open work in it needs a handover to another
 * person with that role first; so does deactivating them.
 */
class Index extends Component
{
    #[Url(as: 'role')]
    public string $roleFilter = '';

    // Create / edit form
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    /** @var list<string> */
    public array $roles = ['content_creator'];

    /** Removed role => user id taking over the open work in it. @var array<string, int|string> */
    public array $handover = [];

    /** Roles being removed that still have open work: role => [lines, candidates]. */
    public array $handoverNeeded = [];

    /** Designers only: graphic | video (a title, same permissions). */
    public string $specialty = 'graphic';

    public string $password = '';

    // Reset password
    public bool $showReset = false;

    public ?int $resetId = null;

    public string $newPassword = '';

    // Deactivate
    public bool $showDeactivate = false;

    public ?int $deactivateId = null;

    /** @var list<string> */
    public array $openWork = [];

    /** Per role with open work: who takes it over. @var array<string, int|string> */
    public array $reassignTo = [];

    /** role => [label, lines, candidates id => name] @var array<string, array> */
    public array $reassignRoles = [];

    /** Runs on every request, including Livewire actions, not just the first page load. */
    public function boot(): void
    {
        abort_unless(auth()->user()?->isLead(), 403);
    }

    #[Computed]
    public function employees()
    {
        return User::employees()->with('userRoles')
            ->whereKeyNot(auth()->id())
            ->when($this->roleFilter, fn ($q) => $q->withRole($this->roleFilter))
            ->orderByDesc('active')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function counts(): array
    {
        $rows = \App\Models\UserRole::where('user_id', '!=', auth()->id())->selectRaw('role, count(*) as n')->groupBy('role')->pluck('n', 'role');
        $counts = ['' => User::whereKeyNot(auth()->id())->count()];
        foreach (Role::assignable() as $r) {
            $counts[$r->value] = (int) ($rows[$r->value] ?? 0);
        }

        return $counts;
    }

    public function create(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'name', 'email', 'handover', 'handoverNeeded');
        $this->roles = [Role::ContentCreator->value];
        $this->specialty = Specialty::Graphic->value;
        $this->password = $this->generatePassword();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $user = $this->findEmployee($id);
        $this->resetValidation();
        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->roles = array_map(fn (Role $r) => $r->value, $user->roleList());
        $this->reset('handover', 'handoverNeeded');
        $this->specialty = $user->specialty?->value ?? Specialty::Graphic->value;
        $this->password = '';
        $this->showForm = true;
    }

    /** Toggle a role in the form. Team Leader stands alone: picking it clears the others, and the other way round. */
    public function toggleRole(string $value): void
    {
        $role = Role::tryFrom($value);
        abort_unless($role && in_array($role, Role::assignable(), true), 400);

        if (in_array($value, $this->roles, true)) {
            $this->roles = array_values(array_diff($this->roles, [$value]));
        } elseif ($role->standsAlone()) {
            $this->roles = [$value];
        } else {
            $alone = array_map(fn (Role $r) => $r->value, array_filter(Role::cases(), fn (Role $r) => $r->standsAlone()));
            $this->roles = [...array_values(array_diff($this->roles, $alone)), $value];
        }
    }

    public function save(EmployeeWorkload $workload): void
    {
        $values = array_map(fn ($r) => $r->value, Role::assignable());
        $rules = [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($this->editingId)],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($values)],
            'specialty' => [Rule::requiredIf(in_array(Role::Designer->value, $this->roles, true)), 'nullable', Rule::enum(Specialty::class)],
        ];
        if (! $this->editingId) {
            $rules['password'] = ['required', Password::min(8)];
        }

        $data = $this->validate($rules, ['roles.required' => 'اختار دور واحد على الأقل.', 'roles.min' => 'اختار دور واحد على الأقل.'], ['roles' => 'الدور']);
        $roles = array_map(fn ($v) => Role::from($v), $data['roles']);
        if (count($roles) > 1 && ($alone = collect($roles)->first(fn (Role $r) => $r->standsAlone()))) {
            $this->addError('roles', 'الـ '.$alone->label().' دور لوحده، مينفعش يتجمع مع أدوار تانية.');

            return;
        }

        $attrs = [
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'specialty' => in_array(Role::Designer, $roles, true) ? $data['specialty'] : null,
        ];

        if (! $this->editingId) {
            User::create($attrs + ['password' => $data['password'], 'roles' => $roles, 'active' => true, 'must_change_password' => true]);
            $this->dispatch('toast', message: 'تم إضافة الموظف. ابعتله الإيميل وكلمة المرور المؤقتة.');
            $this->showForm = false;
            unset($this->employees, $this->counts);

            return;
        }

        $user = $this->findEmployee($this->editingId);
        $removed = array_values(array_filter($user->roleList(), fn (Role $r) => ! in_array($r, $roles, true)));

        // Work left in a role being taken away goes to someone else with that role first.
        $this->handoverNeeded = [];
        foreach ($removed as $role) {
            $lines = $workload->openItems($user, $role);
            if ($lines === []) {
                continue;
            }
            $candidates = $workload->candidates($user, $role)->pluck('name', 'id')->all();
            $chosen = (int) ($this->handover[$role->value] ?? 0);
            if (! array_key_exists($chosen, $candidates) && $role !== Role::Lead) {
                $this->handoverNeeded[$role->value] = ['label' => $role->arabicLabel(), 'lines' => $lines, 'candidates' => $candidates];
            } elseif ($role === Role::Lead) {
                $this->handoverNeeded[$role->value] = ['label' => $role->arabicLabel(), 'lines' => $lines, 'candidates' => []];
            }
        }
        if ($this->handoverNeeded) {
            $this->addError('handover', 'الموظف عنده شغل مفتوح في الدور اللي بتشيله. اختار مين يستلمه.');

            return;
        }

        DB::transaction(function () use ($user, $attrs, $roles, $removed, $workload) {
            foreach ($removed as $role) {
                if ($workload->hasOpenWork($user, $role)) {
                    $workload->reassign($user, $this->findCandidate((int) $this->handover[$role->value]), auth()->user(), $role);
                }
                $workload->removeRole($user, $role);
            }
            $user->update($attrs);
            $user->syncRoles($roles);
        });

        $this->reset('handover', 'handoverNeeded');
        $this->dispatch('toast', message: $removed ? 'اتحفظ، واتنقل شغل الدور القديم لصاحبه الجديد' : 'تم حفظ التعديلات');
        $this->showForm = false;
        unset($this->employees, $this->counts);
    }

    public function openReset(int $id): void
    {
        $this->findEmployee($id);
        $this->resetValidation();
        $this->resetId = $id;
        $this->newPassword = $this->generatePassword();
        $this->showReset = true;
    }

    public function resetPassword(SessionTerminator $sessions): void
    {
        $this->validate(['newPassword' => ['required', Password::min(8)]]);

        $user = $this->findEmployee($this->resetId);
        $user->update(['password' => $this->newPassword, 'must_change_password' => true]);
        $sessions->forUser($user);

        $this->showReset = false;
        $this->dispatch('toast', message: 'تم تعيين كلمة مرور مؤقتة لـ '.$user->name);
    }

    public function confirmDeactivate(int $id, EmployeeWorkload $workload): void
    {
        $user = $this->findEmployee($id);
        $this->resetValidation();
        $this->deactivateId = $id;
        $this->loadOpenWork($user, $workload);
        $this->showDeactivate = true;
    }

    private function loadOpenWork(User $user, EmployeeWorkload $workload): void
    {
        $this->openWork = $workload->openItems($user);
        $this->reassignRoles = [];
        foreach ($workload->openRoles($user) as $role) {
            $this->reassignRoles[$role->value] = [
                'label' => $role->arabicLabel(),
                'lines' => $workload->openItems($user, $role),
                'candidates' => $role === Role::Lead ? [] : $workload->candidates($user, $role)->pluck('name', 'id')->all(),
            ];
        }
        $this->reassignTo = array_intersect_key($this->reassignTo, $this->reassignRoles);
    }

    /** Hand the employee's work in one role to someone with that role. */
    public function reassign(string $role, EmployeeWorkload $workload): void
    {
        $from = $this->findEmployee($this->deactivateId);
        $role = Role::from($role);
        $this->resetValidation('reassignTo.'.$role->value);
        $candidates = $workload->candidates($from, $role)->pluck('name', 'id')->all();
        $to = (int) ($this->reassignTo[$role->value] ?? 0);
        if (! array_key_exists($to, $candidates)) {
            $this->addError('reassignTo.'.$role->value, 'اختار الموظف اللي هيستلم الشغل.');

            return;
        }

        $to = $this->findCandidate($to);
        $moved = $workload->reassign($from, $to, auth()->user(), $role);
        $this->loadOpenWork($from->fresh(), $workload);
        $this->dispatch('toast', message: 'اتنقل شغل الـ'.$role->arabicLabel().' لـ '.$to->name.' ('.$moved['clients'].' عميل'.($moved['creatives'] ? '، '.$moved['creatives'].' كرييتف' : '').($moved['designs'] ? '، '.$moved['designs'].' ديزاين' : '').')');
    }

    public function deactivate(EmployeeWorkload $workload, SessionTerminator $sessions): void
    {
        $user = $this->findEmployee($this->deactivateId);

        // Enforced here too, not only by the disabled button.
        if ($workload->hasOpenWork($user)) {
            $this->loadOpenWork($user, $workload);

            return;
        }

        $user->update(['active' => false]);
        $sessions->forUser($user);

        $this->showDeactivate = false;
        unset($this->employees);
        $this->dispatch('toast', message: 'تم إيقاف حساب '.$user->name);
    }

    // Delete (deactivated accounts only)
    public bool $showDeleteUser = false;

    public ?int $deleteUserId = null;

    public function confirmDeleteUser(int $id): void
    {
        $user = $this->findEmployee($id);
        if ($user->active) {
            $this->dispatch('toast', message: 'أوقف الحساب الأول، وبعدين تقدر تمسحه.', type: 'error');

            return;
        }
        $this->deleteUserId = $user->id;
        $this->showDeleteUser = true;
    }

    /**
     * Permanently delete a deactivated account. Its work stays (creatives, designs, content and
     * their history); where it was the author, the history shows a deleted account.
     */
    public function deleteUser(): void
    {
        $user = $this->findEmployee($this->deleteUserId);
        abort_if($user->active, 403);

        $user->delete(); // roles, client assignments and notifications cascade; authorship is set to null
        $this->reset('showDeleteUser', 'deleteUserId');
        unset($this->employees, $this->counts);
        $this->dispatch('toast', message: 'اتمسح حساب '.$user->name);
    }

    public function activate(int $id): void
    {
        $user = $this->findEmployee($id);
        $user->update(['active' => true]);
        unset($this->employees);
        $this->dispatch('toast', message: 'تم تفعيل حساب '.$user->name);
    }

    public function regeneratePassword(string $field): void
    {
        if (in_array($field, ['password', 'newPassword'], true)) {
            $this->{$field} = $this->generatePassword();
        }
    }

    /**
     * The employee being managed. Your own account is managed from /account, nobody manages the
     * owner here, and only the owner manages other Team Leaders.
     */
    private function findEmployee(?int $id): User
    {
        $user = User::whereKeyNot(auth()->id())->findOrFail($id);
        abort_unless(auth()->user()->canManage($user), 403, 'الحساب ده مش من صلاحيتك.');

        return $user;
    }

    /** Someone who takes over work: any other active employee, without the management check. */
    private function findCandidate(int $id): User
    {
        return User::whereKeyNot(auth()->id())->findOrFail($id);
    }

    /** Easy to read out over the phone: no look-alike characters. */
    private function generatePassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < 10; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }

    // ---- Demo accounts (team trial) -------------------------------------------

    public bool $showDemo = false;

    public function demoExists(): bool
    {
        return User::where('email', 'like', '%'.\App\Console\Commands\DemoData::DOMAIN)->exists();
    }

    /** Demo employees with demo brands, days in every stage and a couple of standalone tasks. */
    public function createDemo(): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        if (! $this->demoExists()) {
            \Illuminate\Support\Facades\Artisan::call('app:demo', ['--force' => true]);
        }
        unset($this->employees, $this->counts);
        $this->dispatch('toast', message: 'اتعملت الحسابات التجريبية');
    }

    public function removeDemo(): void
    {
        abort_unless(auth()->user()->isLead(), 403);
        \Illuminate\Support\Facades\Artisan::call('app:demo', ['--remove' => true, '--force' => true]);
        $this->showDemo = false;
        unset($this->employees, $this->counts);
        $this->dispatch('toast', message: 'اتمسحت البيانات التجريبية كلها');
    }

    public function render()
    {
        return view('livewire.users.index')
            ->layout('layouts.app')
            ->title('الموظفين');
    }
}
