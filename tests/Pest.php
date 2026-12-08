<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * A user with 2FA enabled and confirmed through Fortify's own actions.
 */
function userWithConfirmedTwoFactor(): User
{
    $user = User::factory()->create();

    app(EnableTwoFactorAuthentication::class)($user);
    app(ConfirmTwoFactorAuthentication::class)($user, currentOtp($user));

    // Fortify refuses a code it has already accepted (replay guard, cached for
    // the window). Clear it so the test can use the current code once more.
    Cache::flush();

    return $user->fresh();
}

function currentOtp(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(
        Fortify::currentEncrypter()->decrypt($user->two_factor_secret)
    );
}
