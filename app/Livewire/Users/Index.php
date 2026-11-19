<?php

namespace App\Livewire\Users;

use App\Enums\Role;
use App\Enums\Specialty;
use App\Models\User;
use App\Services\EmployeeWorkload;
use App\Services\SessionTerminator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Lead-only: employees (Admins, Moderators and Designers). */
class Index extends Component
{
    #[Url(as: 'role')]
    public string $roleFilter = '';

    // Create / edit form
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $role = 'admin';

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

    /** Employee who takes over the open work. */
    public int|string $reassignTo = '';

    /** @var array<int, string> id => name */
    public array $reassignCandidates = [];

    /** Runs on every request, including Livewire actions, not just the first page load. */
    public function boot(): void
    {
        abort_unless(auth()->user()?->isLead(), 403);
    }

    #[Computed]
    public function employees()
    {
        return User::employees()
            ->when($this->roleFilter, fn ($q) => $q->where('role', $this->roleFilter))
            ->orderByDesc('active')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function counts(): array
    {
        $all = User::employees()->get(['role']);

        return [
            '' => $all->count(),
            'admin' => $all->where('role', Role::Admin)->count(),
            'moderator' => $all->where('role', Role::Moderator)->count(),
            'designer' => $all->where('role', Role::Designer)->count(),
        ];
    }

    public function create(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'name', 'email');
        $this->role = Role::Admin->value;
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
        $this->role = $user->role->value;
        $this->specialty = $user->specialty?->value ?? Specialty::Graphic->value;
        $this->password = '';
        $this->showForm = true;
    }

    public function save(): void
    {
        $rules = [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users', 'email')->ignore($this->editingId)],
            'role' => ['required', Rule::in(array_map(fn ($r) => $r->value, Role::assignable()))],
            'specialty' => [Rule::requiredIf($this->role === Role::Designer->value), 'nullable', Rule::enum(Specialty::class)],
        ];

        if (! $this->editingId) {
            $rules['password'] = ['required', Password::min(8)];
        }

        $data = $this->validate($rules);
        $data['email'] = Str::lower($data['email']);
        $data['specialty'] = $data['role'] === Role::Designer->value ? $data['specialty'] : null;

        if ($this->editingId) {
            $user = $this->findEmployee($this->editingId);
            // Changing the role would leave work behind (clients, creatives, designs): not from here.
            if ($user->role->value !== $data['role'] && app(EmployeeWorkload::class)->hasOpenWork($user)) {
                $this->addError('role', 'مينفعش تغيّر دور موظف عنده شغل مفتوح. انقل شغله الأول من "إيقاف الحساب".');

                return;
            }
            $user->update($data);
            $this->dispatch('toast', message: 'تم حفظ التعديلات');
        } else {
            User::create($data + ['active' => true, 'must_change_password' => true]);
            $this->dispatch('toast', message: 'تم إضافة الموظف. ابعتله الإيميل وكلمة المرور المؤقتة.');
        }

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
        $this->openWork = $workload->openItems($user);
        $this->reassignCandidates = $workload->candidates($user)->pluck('name', 'id')->all();
        $this->reassignTo = '';
        $this->showDeactivate = true;
    }

    /** Hand the employee's clients and unfinished creatives to someone with the same role. */
    public function reassign(EmployeeWorkload $workload): void
    {
        $from = $this->findEmployee($this->deactivateId);
        $this->validate(
            ['reassignTo' => ['required', 'integer', Rule::in(array_keys($workload->candidates($from)->pluck('name', 'id')->all()))]],
            ['reassignTo.required' => 'اختار الموظف اللي هيستلم الشغل.', 'reassignTo.in' => 'اختار موظف نشط بنفس الدور.'],
        );

        $to = $this->findEmployee((int) $this->reassignTo);
        $moved = $workload->reassign($from, $to, auth()->user());

        $this->openWork = $workload->openItems($from);
        $this->reassignTo = '';
        $this->dispatch('toast', message: 'اتنقل الشغل لـ '.$to->name.' ('.$moved['clients'].' عميل، '.($to->isDesigner() ? $moved['designs'].' ديزاين' : $moved['creatives'].' كرييتف').')');
    }

    public function deactivate(EmployeeWorkload $workload, SessionTerminator $sessions): void
    {
        $user = $this->findEmployee($this->deactivateId);

        // Enforced here too, not only by the disabled button.
        if ($workload->hasOpenWork($user)) {
            $this->openWork = $workload->openItems($user);

            return;
        }

        $user->update(['active' => false]);
        $sessions->forUser($user);

        $this->showDeactivate = false;
        unset($this->employees);
        $this->dispatch('toast', message: 'تم إيقاف حساب '.$user->name);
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

    /** The Lead's own account is never managed from this screen. */
    private function findEmployee(?int $id): User
    {
        return User::employees()->findOrFail($id);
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

    public function render()
    {
        return view('livewire.users.index')
            ->layout('layouts.app')
            ->title('الموظفين');
    }
}
