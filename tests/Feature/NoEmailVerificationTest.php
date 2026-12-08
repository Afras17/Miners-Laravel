<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

// Spec 0002: there is no email verification. An unverified user reaches 2FA.
it('lets an unverified user reach the security page and start 2FA', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertOk()
        ->assertSee('Enable 2FA');

    Livewire::test('pages::settings.two-factor-setup-modal', ['requiresConfirmation' => true])
        ->call('startTwoFactorSetup')
        ->assertNotSet('manualSetupKey', '');

    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

it('has no email verification routes', function () {
    expect(Route::has('verification.notice'))->toBeFalse();
});
