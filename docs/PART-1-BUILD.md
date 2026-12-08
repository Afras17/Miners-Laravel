# Part 1: The build

How each requirement in the brief is met. The code excerpts are copied from the files named above them, trimmed only of `@var` docblocks.

## 1. Register, log in, TOTP 2FA

Built, not just explained. Auth is the Laravel 13 Livewire starter kit, which uses Fortify. I didn't hand roll any of it. `config/fortify.php` turns on registration and TOTP 2FA with confirmation:

```php
Features::twoFactorAuthentication([
    'confirm' => true,
    'confirmPassword' => true,
]),
```

The flow:

1. The user opens **Settings → Security** (`/settings/security`). It sits behind `password.confirm`, so they type their password again first.
2. Enabling 2FA (`POST /user/two-factor-authentication`) creates an encrypted TOTP secret and 8 recovery codes, shown as a QR code. 2FA is still **pending**: login works as before.
3. The user types a 6 digit code from their authenticator app (`POST /user/confirmed-two-factor-authentication`). Only a valid code sets `two_factor_confirmed_at`. A wrong code leaves 2FA off.
4. From then on, a correct password redirects to `/two-factor-challenge` instead of logging in. A TOTP code or a one time recovery code finishes the login.
5. Login and the challenge are each limited to 5 tries a minute (`FortifyServiceProvider`). Fortify also refuses a code it has already accepted in the same window.

Email verification is off on purpose: mail goes to the log driver, so a `verified` gate would have locked new users out of the 2FA page (see [Part 4](PART-4-AI-WORKFLOW.md)). `tests/Feature/NoEmailVerificationTest.php` keeps it that way.

Tests: `tests/Feature/Auth/RegistrationTest.php`, `AuthenticationTest.php`, `TwoFactorAuthenticationTest.php` (pending until confirmed, valid and invalid confirm code, challenge on next login, TOTP and recovery code login, rate limit, secrets stored encrypted).

## 2. Miners: own miners only, validated, rate limited, audit logged

### Ownership and the 403

The owner is never taken from input. `user_id` is not in `Miner::$fillable`, and a miner is created through the relation:

```php
// app/Http/Controllers/MinerController.php
$user->miners()->create($request->validated());
```

Changing a pool goes through `MinerPolicy`, checked in the form request. Laravel runs `authorize()` before `rules()`, so a non owner gets 403 even when they send garbage, and never sees validation messages about someone else's miner:

```php
// app/Policies/MinerPolicy.php
public function update(User $user, Miner $miner): bool
{
    return $user->id === $miner->user_id;
}

// app/Http/Requests/UpdateMinerPoolRequest.php
public function authorize(): bool
{
    return $this->user()?->can('update', $this->route('miner')) ?? false;
}

public function rules(): array
{
    return [
        'pool_url' => ['required', 'string', new StratumUrl],
    ];
}
```

`pool_url` is the only rule key, so `validated()` drops anything else that gets posted (`worker`, `user_id`). A miner id that doesn't exist gives 404 through route model binding. The list page reads only `$user->miners()`.

### Pool URL validation

`app/Rules/StratumUrl.php` checks the raw string with an anchored regex: the scheme, one host, a port, and nothing after it.

```php
private const PATTERN = '/^stratum\+(tcp|ssl):\/\/'
    .'(?:(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?'  // hostname, last label not numeric
    .'|(?:(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)\.){3}(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)'  // IPv4
    .'|\[[0-9a-f:.]+\])'  // IPv6, checked properly in validHost()
    .':(?:6553[0-5]|655[0-2]\d|65[0-4]\d\d|6[0-4]\d{3}|[1-5]\d{4}|[1-9]\d{0,3})\z/i';
```

Before the regex it rejects anything over 255 characters or containing whitespace or control characters. After it, `parse_url()` must find no user, password, path, query or fragment, and the host goes through `filter_var`. The first version trusted `parse_url()` alone and let through `:3333\`, `:+3333`, `host.` and `999.999.999.999`. The security audit caught that.

### Rate limit

```php
// routes/web.php
Route::patch('miners/{miner}/pool', [MinerController::class, 'updatePool'])
    ->middleware('throttle:pool-updates')
    ->name('miners.pool.update');

// app/Providers/AppServiceProvider.php
RateLimiter::for('pool-updates', fn (Request $request): Limit => Limit::perMinute(10)
    ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));
```

10 changes a minute, counted per user, so one user hitting the limit doesn't block another.

### Audit log

Every real change writes one `audit_logs` row (user, time, old value, new value, IP) in the same transaction as the update. The row is locked first so two concurrent changes can't both log the same old value. An unchanged URL writes nothing.

```php
// app/Http/Controllers/MinerController.php
DB::transaction(function () use ($request, $user, $miner, $new): void {
    $locked = Miner::whereKey($miner->id)->lockForUpdate()->firstOrFail();
    $old = $locked->pool_url;

    if ($old === $new) {
        return;
    }

    $locked->update(['pool_url' => $new]);

    AuditLog::create([
        'user_id' => $user->id,
        'miner_id' => $locked->id,
        'old_value' => $old,
        'new_value' => $new,
        'ip_address' => $request->ip(),
    ]);
});
```

The log is insert only at two levels. The model throws on `updating` and `deleting`, but query builder writes skip model events, so the database refuses too:

```php
// database/migrations/2026_12_08_150000_add_insert_only_triggers_to_audit_logs.php
'sqlite' => DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON audit_logs
    BEGIN SELECT RAISE(ABORT, 'audit_logs is insert only'); END"),
'mysql', 'mariadb' => DB::unprepared("CREATE TRIGGER {$name} BEFORE {$event} ON audit_logs
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs is insert only'"),
```

`audit_logs` has no foreign keys, so deleting a user or miner can't cascade away its history.

## 3. Profile picture: a PHP file renamed to .jpg can never run

Four layers. Any one of them alone stops the brief's attack; together they also stop polyglots (a real image with PHP appended).

**1. Check the content, not the name.** `File::image()` and `types()` sniff the bytes with `finfo`. The `dimensions` rule calls `getimagesize()`, which is what rejects PHP hiding behind a fake JPEG header (finfo alone reports that as `image/jpeg`).

```php
// app/Http/Requests/UpdateAvatarRequest.php
'avatar' => [
    'required',
    File::image()                                     // SVG excluded unless allowSvg
        ->types(['jpg', 'jpeg', 'png', 'webp'])       // mimes: checks content, not the extension
        ->max(2 * 1024)                               // KB
        ->dimensions(Rule::dimensions()->maxWidth(4000)->maxHeight(4000)),
],
```

**2. Redraw the image.** GD decodes the pixels and writes a brand new JPEG. Appended bytes, comments and EXIF don't survive. A file GD can't decode becomes a validation error, not a 500.

**3. Our name, private disk.** The client's file name and extension are never used. The file goes to `storage/app/private`, outside `public/`, so there is no URL that reaches it directly.

```php
// app/Services/AvatarProcessor.php
try {
    $image = ImageManager::usingDriver(Driver::class)->decodePath($file->getRealPath());
    // Only decoded pixels survive: appended bytes, comments and EXIF are gone.
    $jpeg = $image->scaleDown(512, 512)->encodeUsingFormat(Format::JPEG, quality: 85)->toString();
} catch (Throwable) {
    throw ValidationException::withMessages(['avatar' => __('The file could not be read as an image. Please upload a different JPG, PNG or WebP.')]);
}

$path = 'avatars/'.Str::uuid7().'.jpg';     // client name and extension never used
Storage::disk('local')->put($path, $jpeg);  // storage/app/private, outside public/
```

**4. Serve it through the app with a fixed type.** Only the signed in user's own picture (there's no id in the URL), always `image/jpeg`, with `nosniff`:

```php
// app/Http/Controllers/AvatarController.php
return response()->file(Storage::disk('local')->path($path), [
    'Content-Type' => 'image/jpeg',
    'X-Content-Type-Options' => 'nosniff',
    'Content-Disposition' => 'inline; filename="avatar.jpg"',
    'Cache-Control' => 'private, max-age=0',
]);
```

`AvatarController::store()` also deletes the new file if saving the user fails, and deletes the old picture only after the new one is saved. On a real server, nginx only hands `public/index.php` to PHP-FPM, so even a `.php` file that somehow landed in `public/` would 404 ([Part 3](PART-3-DEPLOYMENT.md)).

## 4. The two required feature tests

**A user cannot change another user's miner** (`tests/Feature/MinerTest.php`):

```php
it('user cannot change another user\'s miner', function () {
    $owner = User::factory()->create();
    $attacker = User::factory()->create();
    $miner = Miner::factory()->for($owner)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($attacker)
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => 'stratum+tcp://evil.example.com:3333'])
        ->assertForbidden();

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(AuditLog::count())->toBe(0);
});
```

Its sibling, `forbids a non-owner even when the submitted pool url is invalid`, proves the 403 comes before validation.

**A fake image is rejected or neutralised** (`tests/Feature/AvatarUploadTest.php`). Both cases are covered. Rejected:

```php
it('rejects a php file renamed to .jpg', function () {
    $file = UploadedFile::fake()->createWithContent('shell.jpg', "<?php system(\$_GET['c']); ?>");

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasErrors('avatar');

    expect(Storage::disk('local')->allFiles())->toBeEmpty()
        ->and($this->user->fresh()->avatar_path)->toBeNull();
});
```

Neutralised (a real JPEG with PHP appended passes validation, so the redraw has to strip it):

```php
it('neutralises a polyglot image with appended php', function () {
    $file = polyglotJpeg();
    $uploaded = file_get_contents($file->getRealPath());

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasNoErrors();

    $path = $this->user->fresh()->avatar_path;
    $stored = Storage::disk('local')->get($path);

    expect($uploaded)->toContain('<?php')
        ->and($stored)->not->toContain('<?php')
        ->and($stored)->not->toBe($uploaded)
        ->and(basename($path))->not->toBe('cat.jpg')
        ->and($path)->toMatch('/^avatars\/[0-9a-f-]{36}\.jpg$/')
        ->and(Storage::disk('public')->exists($path))->toBeFalse()
        ->and(file_exists(public_path($path)))->toBeFalse()
        ->and(file_exists(public_path('storage/'.$path)))->toBeFalse();
});
```

I checked this one by mutation: storing the raw uploaded bytes instead of the redraw turns it red. The same file also has `rejects php behind a fake jpeg header` and `rejects a jpeg that GD cannot decode with a clear message`.
