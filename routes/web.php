<?php

use App\Livewire\Account\Profile;
use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\Login;
use App\Livewire\Clients\Index as ClientsIndex;
use App\Livewire\Clients\Show as ClientsShow;
use App\Livewire\ComingSoon;
use App\Livewire\Platforms\Index as PlatformsIndex;
use App\Livewire\Users\Index as UsersIndex;
use App\Support\Navigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
});

Route::post('/logout', function (Request $request) {
    Auth::guard('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware(['auth', 'active', 'remind.lead'])->group(function () {
    Route::get('/password/change', ChangePassword::class)->name('password.change');

    Route::middleware('password.changed')->group(function () {
        Route::get('/', fn () => redirect()->route(Navigation::homeRoute(auth()->user())))->name('home');
        Route::get('/account', Profile::class)->name('profile');

        // Later phases (placeholders for now)
        Route::get('/dashboard', ComingSoon::class)->middleware('role:lead')->name('dashboard');
        Route::get('/clients', ClientsIndex::class)->name('clients.index');
        Route::get('/clients/{client}', ClientsShow::class)->name('clients.show');
        Route::get('/approvals', ComingSoon::class)->middleware('role:lead,admin')->name('approvals.index');
        Route::get('/publishing', ComingSoon::class)->middleware('role:moderator')->name('publishing.index');

        // Lead administration
        Route::middleware('role:lead')->group(function () {
            Route::get('/users', UsersIndex::class)->name('users.index');
            Route::get('/platforms', PlatformsIndex::class)->name('platforms.index');
        });
    });
});
