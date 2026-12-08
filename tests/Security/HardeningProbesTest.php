<?php

/*
 * Security audit 2026-12-08: passing probes that existing tests did not cover
 * (2FA step isolation, TOTP replay, password confirm, registration mass
 * assignment, hostile stratum schemes, XSS in the user name, EXIF GPS).
 */

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function probeLogin(User $u): mixed
{
    return test()->post('/login', ['email' => $u->email, 'password' => 'password']);
}

it('P08 no access between password and TOTP step', function () {
    $u = userWithConfirmedTwoFactor();
    probeLogin($u)->assertRedirect('/two-factor-challenge');
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/miners')->assertRedirect('/login');
    $this->get('/settings/avatar')->assertRedirect('/login');
});

it('P09 TOTP code cannot be replayed', function () {
    $u = userWithConfirmedTwoFactor();
    $code = currentOtp($u);
    probeLogin($u);
    $this->post('/two-factor-challenge', ['code' => $code]);
    $this->assertAuthenticatedAs($u);
    $this->post('/logout');
    probeLogin($u);
    $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('P12 disabling 2FA / regenerating codes / reading secret need password confirmation', function () {
    $u = userWithConfirmedTwoFactor();
    $this->actingAs($u);
    $this->delete('/user/two-factor-authentication')->assertRedirect();
    $this->post('/user/two-factor-recovery-codes')->assertRedirect();
    $this->getJson('/user/two-factor-secret-key')->assertStatus(423);
    expect($u->fresh()->two_factor_confirmed_at)->not->toBeNull();
    $this->get('/settings/security')->assertRedirect('/user/confirm-password');
});

it('P15 registration ignores avatar_path / 2FA fields', function () {
    $this->post('/register', ['name' => 'n', 'email' => 'm@example.com', 'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        'avatar_path' => '../../../.env', 'email_verified_at' => now(), 'two_factor_secret' => 'x', 'id' => 999]);
    $u = User::where('email', 'm@example.com')->first();
    expect($u->avatar_path)->toBeNull()->and($u->two_factor_secret)->toBeNull()->and($u->id)->not->toBe(999);
});

it('P15b profile Livewire cannot set avatar_path', function () {
    $u = User::factory()->create();
    $this->actingAs($u);
    try {
        Livewire::test('pages::settings.profile')->set('avatar_path', '../../.env')->call('updateProfileInformation');
    } catch (Throwable $e) {
    }
    expect($u->fresh()->avatar_path)->toBeNull();
});

it('P18 stratum rejects hostile urls', function (string $url) {
    $u = User::factory()->create();
    $this->actingAs($u)->post('/miners', ['name' => 'a', 'ip_address' => '10.0.0.1', 'pool_url' => $url, 'worker' => 'w1'])
        ->assertSessionHasErrors('pool_url');
})->with([
    'file:///etc/passwd', "stratum+tcp://p.com:3333\r\nX: y", 'stratum+tcp://p.com:3333%0d%0a', 'gopher://127.0.0.1:6379',
    'http://169.254.169.254:80', "stratum+tcp://p.com\x00.evil:3333", 'stratum+tcp://p.com:3333#x', 'stratum+tcp://[::1]:3333]',
]);

it('P19 escapes script in miner name, user name, and rejects it in worker', function () {
    $x = '"><script>alert(1)</script><img src=x onerror=alert(2)>';
    $u = User::factory()->create(['name' => $x]);
    $this->actingAs($u)->post('/miners', ['name' => $x, 'ip_address' => '10.0.0.1', 'pool_url' => 'stratum+tcp://p.com:3333', 'worker' => '<script>'])
        ->assertSessionHasErrors('worker');
    $u->miners()->create(['name' => $x, 'ip_address' => '10.0.0.1', 'pool_url' => 'stratum+tcp://p.com:3333', 'worker' => 'w']);
    foreach (['/miners', '/dashboard', '/settings/profile', '/settings/appearance'] as $p) {
        $html = $this->get($p)->assertOk()->getContent();
        expect($html)->not->toContain('<script>alert(1)')->not->toContain('<img src=x');
    }
});

it('P26 EXIF GPS is stripped', function () {
    Storage::fake('local');
    $u = User::factory()->create();
    $f = UploadedFile::fake()->image('a.jpg', 50, 50);
    $jpg = file_get_contents($f->getRealPath());
    // minimal big-endian TIFF: IFD0 with GPS pointer, GPS IFD with GPSLatitudeRef 'N'
    $tiff = 'MM'.pack('n', 42).pack('N', 8)
        .pack('n', 1).pack('nnNN', 0x8825, 4, 1, 26).pack('N', 0)
        .pack('n', 1).pack('nnN', 1, 2, 2).'N'."\0\0\0".pack('N', 0);
    $app1 = "Exif\0\0".$tiff;
    $withExif = "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpg, 2);
    $src = tempnam(sys_get_temp_dir(), 'exif');
    file_put_contents($src, $withExif);
    expect(@exif_read_data($src, 'GPS'))->toBeArray(); // the probe really carries GPS
    $this->actingAs($u)->post('/settings/avatar', ['avatar' => UploadedFile::fake()->createWithContent('gps.jpg', $withExif)])
        ->assertSessionHasNoErrors();
    $stored = Storage::disk('local')->path($u->fresh()->avatar_path);
    expect(@exif_read_data($stored, 'GPS'))->toBeFalse()
        ->and(file_get_contents($stored))->not->toContain('Exif');
});
