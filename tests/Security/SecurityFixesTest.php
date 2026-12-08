<?php

/*
 * Security fixes 2026-12-08 (docs/security/results.md): the behaviour each fix
 * promises beyond the single repro in VulnerabilityRegressionTest.
 */

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Livewire\Livewire;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Swap the `security` log channel for a spy.
 */
function securityLog(): LoggerInterface
{
    $channel = Mockery::spy(LoggerInterface::class);
    Log::spy();
    Log::shouldReceive('channel')->with('security')->andReturn($channel);

    return $channel;
}

// #45: the framework skips TrustHosts in unit tests, so drive it directly.
it('#45 trusts only the APP_URL host', function () {
    $middleware = new class(app()) extends TrustHosts
    {
        protected function shouldSpecifyTrustedHosts(): bool
        {
            return true;
        }
    };

    $foreign = Request::create('http://evil.example/login');
    $middleware->handle($foreign, fn () => response('ok'));

    try {
        expect(fn () => $foreign->getHost())->toThrow(SuspiciousOperationException::class)
            ->and(Request::create(config('app.url').'/login')->getHost())
            ->toBe(parse_url(config('app.url'), PHP_URL_HOST))
            ->and(fn () => Request::create('http://evil.'.parse_url(config('app.url'), PHP_URL_HOST).'/')->getHost())
            ->toThrow(SuspiciousOperationException::class);
    } finally {
        Request::setTrustedHosts([]);
    }
});

it('#45 puts APP_URL in the reset link', function () {
    config(['mail.default' => 'array']);
    $user = User::factory()->create();

    $this->post('http://evil.example/forgot-password', ['email' => $user->email]);

    $body = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage()->getHtmlBody();
    expect($body)->toContain(rtrim(config('app.url'), '/').'/reset-password/');
});

// #7: the session that changed the password stays, every other one is dropped.
it('#7 keeps the changing session and drops another device after a settings password change', function () {
    $user = User::factory()->create();
    $guard = Auth::guard('web');
    $otherDevice = [
        $guard->getName() => $user->id,
        'password_hash_web' => (fn (string $p) => $this->hashPasswordForCookie($p))->call($guard, $user->password),
    ];

    $this->actingAs($user)->get('/dashboard')->assertOk();

    Livewire::test('pages::settings.security')
        ->set('current_password', 'password')
        ->set('password', 'N3w-Passw0rd!xyz')
        ->set('password_confirmation', 'N3w-Passw0rd!xyz')
        ->call('updatePassword')
        ->assertHasNoErrors();

    $this->get('/dashboard')->assertOk();

    $this->flushSession();
    Auth::forgetGuards();
    $this->withSession($otherDevice)->get('/dashboard')->assertRedirect('/login');
});

// #1: one neutral answer, also when the broker throttles a repeat request for a real account.
it('#1 gives the same neutral status for known, unknown and repeated reset requests', function () {
    $user = User::factory()->create();
    $neutral = "If an account exists for that email, we've sent a reset link.";

    foreach ([$user->email, 'nobody@example.com', $user->email] as $email) {
        $this->flushSession();
        $this->post('/forgot-password', ['email' => $email])
            ->assertSessionHas('status', $neutral)
            ->assertSessionHasNoErrors();
    }
});

// #30-33
it('#30 sends a nonce CSP that every script tag carries', function () {
    $first = $this->get('/login');
    $csp = (string) $first->headers->get('Content-Security-Policy');

    expect(preg_match('/script-src ([^;]+)/', $csp, $scriptSrc))->toBe(1)
        ->and($scriptSrc[1])->not->toContain("'unsafe-inline'")
        ->and(preg_match("/'nonce-([A-Za-z0-9+\/=]+)'/", $scriptSrc[1], $nonce))->toBe(1)
        ->and($csp)->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("base-uri 'self'")
        ->toContain("form-action 'self'")
        ->toContain("frame-ancestors 'none'");

    preg_match_all('/<script\b[^>]*>/i', $first->getContent(), $tags);
    expect($tags[0])->not->toBeEmpty();
    foreach ($tags[0] as $tag) {
        expect($tag)->toContain('nonce="'.$nonce[1].'"');
    }

    expect($this->get('/login')->headers->get('Content-Security-Policy'))->not->toContain($nonce[1]);
});

it('#32 #33 sends anti-framing, referrer and permissions headers', function () {
    $response = $this->get('/');

    expect($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($response->headers->get('Permissions-Policy'))->toContain('camera=()')->toContain('microphone=()')->toContain('geolocation=()')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('#31 sends HSTS only over https', function () {
    expect($this->get('http://localhost/login')->headers->has('Strict-Transport-Security'))->toBeFalse()
        ->and($this->get('https://localhost/login')->headers->get('Strict-Transport-Security'))
        ->toBe('max-age=31536000; includeSubDomains');
});

// #34
it('#34 marks the session cookie Secure by default in production, overridable by env', function (?string $override, bool $expected) {
    $saved = [$_SERVER['APP_ENV'] ?? null, $_SERVER['SESSION_SECURE_COOKIE'] ?? null];
    $_SERVER['APP_ENV'] = 'production';
    if ($override === null) {
        unset($_SERVER['SESSION_SECURE_COOKIE']);
    } else {
        $_SERVER['SESSION_SECURE_COOKIE'] = $override;
    }

    try {
        $config = require config_path('session.php');
    } finally {
        foreach (['APP_ENV', 'SESSION_SECURE_COOKIE'] as $i => $key) {
            if ($saved[$i] === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $saved[$i];
            }
        }
    }

    expect($config['secure'])->toBe($expected);
})->with([
    'production default' => [null, true],
    'explicit false' => ['false', false],
]);

// #38
it('#38 logs a login with user id and IP only', function () {
    $log = securityLog();
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $log->shouldHaveReceived('info')->with('auth.login', ['user_id' => $user->id, 'ip' => '127.0.0.1'])->once();
});

it('#38 logs a lockout', function () {
    $log = securityLog();
    $user = User::factory()->create();

    foreach (range(1, 6) as $i) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-secret-123']);
    }

    $log->shouldHaveReceived('warning')->with('auth.lockout', ['email' => $user->email, 'ip' => '127.0.0.1'])->atLeast()->once();
});

it('#38 logs a password reset without the token or password', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);
    $log = securityLog();

    $this->post('/reset-password', ['token' => $token, 'email' => $user->email,
        'password' => 'N3w-Passw0rd!xyz', 'password_confirmation' => 'N3w-Passw0rd!xyz'])->assertSessionHasNoErrors();

    $log->shouldHaveReceived('info')->with('auth.password_reset', ['user_id' => $user->id, 'ip' => '127.0.0.1'])->once();
});

it('#38 logs a failed 2FA challenge without the code', function () {
    $user = userWithConfirmedTwoFactor();
    $log = securityLog();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['code' => '000000']);

    $log->shouldHaveReceived('warning')->with('auth.two_factor_failed', ['user_id' => $user->id, 'ip' => '127.0.0.1'])->once();
});

it('#38 logs logout and 2FA changes', function (string $message, Closure $fire) {
    $user = User::factory()->create();
    $log = securityLog();

    $fire($user);

    $log->shouldHaveReceived('info')->with($message, ['user_id' => $user->id, 'ip' => '127.0.0.1'])->once();
})->with([
    'logout' => ['auth.logout', fn (User $u) => test()->actingAs($u)->post('/logout')],
    '2fa enabled' => ['auth.two_factor_enabled', fn (User $u) => event(new TwoFactorAuthenticationEnabled($u))],
    '2fa confirmed' => ['auth.two_factor_confirmed', fn (User $u) => event(new TwoFactorAuthenticationConfirmed($u))],
    '2fa disabled' => ['auth.two_factor_disabled', fn (User $u) => event(new TwoFactorAuthenticationDisabled($u))],
    'recovery codes' => ['auth.recovery_codes_generated', fn (User $u) => event(new RecoveryCodesGenerated($u))],
]);

// X1 (#36 in the regression file): the form still renders, with an empty email.
it('X1 renders the reset page with an empty email for email[]', function () {
    $this->get('/reset-password/token?email[]=a')->assertOk()->assertDontSee('Array');
});

// Strix finding: /register reveals "email has already been taken" and had no throttle,
// so the enumeration was unlimited. Registration attempts are now capped per IP.
it('rate limits registration attempts per ip', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/register', ['email' => "probe{$i}@example.test"])->assertStatus(302);
    }

    $this->post('/register', ['email' => 'probe6@example.test'])->assertStatus(429);
});
