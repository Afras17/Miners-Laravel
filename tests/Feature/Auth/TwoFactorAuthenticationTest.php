<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Fortify;

function loginWithPassword(User $user)
{
    return test()->post('/login', ['email' => $user->email, 'password' => 'password']);
}

it('requires a recent password confirmation to enable 2FA', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/user/two-factor-authentication')
        ->assertRedirect(route('password.confirm'));

    expect($user->fresh()->two_factor_secret)->toBeNull();
});

it('enables 2FA as pending until a code is confirmed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post('/user/two-factor-authentication')
        ->assertSessionHasNoErrors();

    $user = $user->fresh();
    expect($user->two_factor_secret)->not->toBeNull()
        ->and($user->recoveryCodes())->toHaveCount(8)
        ->and($user->two_factor_confirmed_at)->toBeNull();

    Auth::logout();

    loginWithPassword($user)->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);
});

it('turns 2FA on with a valid code', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $this->post('/user/two-factor-authentication');

    $this->post('/user/confirmed-two-factor-authentication', ['code' => currentOtp($user->fresh())])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
});

it('keeps 2FA off with an invalid code', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $this->post('/user/two-factor-authentication');

    $this->post('/user/confirmed-two-factor-authentication', ['code' => '000000'])
        ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', 'code');

    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();
});

it('sends a user with 2FA on to the challenge instead of logging them in', function () {
    $user = userWithConfirmedTwoFactor();

    loginWithPassword($user)->assertRedirect('/two-factor-challenge');

    $this->assertGuest();
});

it('logs in with a valid TOTP code at the challenge', function () {
    $user = userWithConfirmedTwoFactor();

    loginWithPassword($user);
    $this->post('/two-factor-challenge', ['code' => currentOtp($user)])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('rejects an invalid TOTP code at the challenge', function () {
    $user = userWithConfirmedTwoFactor();
    $wrong = currentOtp($user) === '000000' ? '111111' : '000000';

    loginWithPassword($user);
    $this->post('/two-factor-challenge', ['code' => $wrong])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
});

it('logs in once with a recovery code and then refuses it', function () {
    $user = userWithConfirmedTwoFactor();
    $code = $user->recoveryCodes()[0];

    loginWithPassword($user);
    $this->post('/two-factor-challenge', ['recovery_code' => $code]);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->recoveryCodes())->not->toContain($code)
        ->toHaveCount(8);

    $this->post('/logout');
    $this->assertGuest();

    loginWithPassword($user);
    $this->post('/two-factor-challenge', ['recovery_code' => $code])
        ->assertSessionHasErrors('recovery_code');

    $this->assertGuest();
});

it('rate limits the 2FA challenge after 5 attempts', function () {
    $user = userWithConfirmedTwoFactor();
    $wrong = currentOtp($user) === '000000' ? '111111' : '000000';

    loginWithPassword($user);

    foreach (range(1, 5) as $i) {
        $this->post('/two-factor-challenge', ['code' => $wrong])->assertSessionHasErrors('code');
    }

    $this->post('/two-factor-challenge', ['code' => $wrong])->assertStatus(429);
    $this->assertGuest();
});

it('stores 2FA secrets encrypted and hides them', function () {
    $user = userWithConfirmedTwoFactor();
    $row = DB::table('users')->where('id', $user->id)->first();

    $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
    expect($row->two_factor_secret)->not->toBe($secret)
        ->and($row->two_factor_secret)->not->toContain($secret)
        ->and($row->two_factor_recovery_codes)->not->toContain($user->recoveryCodes()[0])
        ->and($user->toArray())->not->toHaveKeys(['two_factor_secret', 'two_factor_recovery_codes'])
        ->and($user->toJson())->not->toContain('two_factor_secret');
});
