<?php

use App\Livewire\Account\Profile;
use App\Livewire\Activity\Index as ActivityIndex;
use App\Livewire\Approvals\Index as ApprovalsIndex;
use App\Livewire\Contents\Index as ContentsIndex;
use App\Livewire\Dashboard\Index as Dashboard;
use App\Livewire\Designs\Index as DesignsIndex;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Livewire\Auth\ChangePassword;
use App\Livewire\Auth\Login;
use App\Livewire\Clients\Index as ClientsIndex;
use App\Livewire\Clients\Show as ClientsShow;
use App\Livewire\Platforms\Index as PlatformsIndex;
use App\Livewire\Publishing\Index as PublishingIndex;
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
        Route::get('/notifications', NotificationsIndex::class)->name('notifications.index');

        // Content Creators and Designers work from their own calendars.
        Route::middleware('role:lead,moderator')->group(function () {
            Route::get('/clients', ClientsIndex::class)->name('clients.index');
            Route::get('/clients/{client}', ClientsShow::class)->name('clients.show');
        });
        Route::get('/contents', ContentsIndex::class)->middleware('role:lead,content_creator')->name('contents.index');
        Route::get('/designs', DesignsIndex::class)->middleware('role:lead,designer')->name('designs.index');
        Route::get('/approvals', ApprovalsIndex::class)->middleware('role:lead')->name('approvals.index');

        Route::get('/suggestions', \App\Livewire\Suggestions\Index::class)->name('suggestions.index');
        Route::get('/suggestions/{suggestion}/image', \App\Http\Controllers\SuggestionImageController::class)->name('suggestions.image');

        Route::get('/tasks', \App\Livewire\Tasks\Index::class)->name('tasks.index');
        Route::get('/users/{user}/tasks', \App\Livewire\Tasks\Employee::class)->middleware('role:lead')->name('users.tasks');

        Route::get('/publishing', PublishingIndex::class)->middleware('role:moderator')->name('publishing.index');

        // Lead
        Route::middleware('role:lead')->group(function () {
            Route::get('/dashboard', Dashboard::class)->name('dashboard');
            Route::get('/activity', ActivityIndex::class)->name('activity.index');
            Route::get('/users', UsersIndex::class)->name('users.index');
            Route::get('/platforms', PlatformsIndex::class)->name('platforms.index');
        });
    });
});
