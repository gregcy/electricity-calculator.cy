<?php

use App\Models\User;
use Filament\Auth\Pages\EditProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('shows the profile page in the admin', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin/profile')
        ->assertOk();
});

it('changes the password from the admin profile page', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->fillForm([
            'currentPassword' => 'password',
            'password' => 'a-new-password',
            'passwordConfirmation' => 'a-new-password',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('a-new-password', $user->fresh()->password))->toBeTrue();
});

it('sends guests to the admin login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('no longer has the Breeze pages', function (string $route) {
    expect(Route::has($route))->toBeFalse();
})->with(['login', 'profile.edit', 'password.request', 'verification.notice', 'logout']);
