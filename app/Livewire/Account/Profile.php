<?php

namespace App\Livewire\Account;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

class Profile extends Component
{
    public string $name = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $this->name = Auth::user()->name;
    }

    public function saveName(): void
    {
        $this->validate(['name' => 'required|string|max:80']);
        Auth::user()->update(['name' => $this->name]);
        $this->dispatch('toast', message: 'تم حفظ الاسم');
    }

    public function savePassword(): void
    {
        $this->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8), 'different:current_password'],
        ]);

        Auth::user()->update(['password' => $this->password]);
        session()->regenerate();
        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('toast', message: 'تم تغيير كلمة المرور');
    }

    public function render()
    {
        return view('livewire.account.profile')
            ->layout('layouts.app')
            ->title('حسابي');
    }
}
