<?php

namespace App\Livewire\Auth;

use App\Support\Navigation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Forced on first login and after the Lead resets someone's password. */
#[Layout('layouts.guest')]
#[Title('تعيين كلمة مرور جديدة')]
class ChangePassword extends Component
{
    public string $password = '';

    public string $password_confirmation = '';

    public function mount()
    {
        if (! Auth::user()->must_change_password) {
            return $this->redirectRoute(Navigation::homeRoute(Auth::user()), navigate: true);
        }
    }

    public function save()
    {
        $user = Auth::user();

        $this->validate([
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (Hash::check($this->password, $user->password)) {
            $this->addError('password', 'اختار كلمة مرور مختلفة عن المؤقتة.');

            return;
        }

        $user->forceFill(['password' => $this->password, 'must_change_password' => false])->save();
        session()->regenerate();
        session()->flash('toast', 'تم حفظ كلمة المرور الجديدة');

        return $this->redirectRoute(Navigation::homeRoute($user), navigate: false);
    }

    public function render()
    {
        return view('livewire.auth.change-password');
    }
}
