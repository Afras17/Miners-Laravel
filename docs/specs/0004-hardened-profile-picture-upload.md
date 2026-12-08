# 0004. Hardened profile picture upload

**Date**: 2026-12-08
**Status**: Accepted
**Scope**: row 6, Hardened profile picture upload (and `users.avatar_path` for row 3, Data model) ([scope](../scope/scope.md))

## Summary

You let a signed in user upload a profile picture in a way that can never run as code. Every upload passes four gates: Laravel checks the real file content (not the name), GD redraws the picture as a brand new JPEG (which throws away anything hidden inside it), the app picks a random file name, and the file lives on a private disk outside the web root. The picture is only ever sent back through an app route that requires login and sets a fixed image content type plus `nosniff` (a header that stops the browser from guessing the type). You write the Pest tests first, including the brief's named proof that a fake image is rejected or neutralised. You were not available, so choices are marked **Assumed**.

## Context

The brief asks for a profile picture upload where "a PHP file renamed to .jpg must never be able to run", and wants the handling shown in code plus a feature test that proves a fake image is rejected or neutralised. The Part 2 snippet shows the classic failure: `move(public_path('uploads'), $file->getClientOriginalName())` keeps the attacker's name, puts the file where the web server can reach it, and checks nothing.

Two attacks matter. A plain PHP file named `shell.jpg` (easy to catch by content). And a polyglot (a file that is a valid image and also carries PHP, for example a real JPEG with `<?php ... ?>` appended or hidden in metadata). A polyglot passes every content check, because it really is an image. So checking alone is not enough; the stored bytes must be produced by the server, and the stored file must sit somewhere no interpreter will ever run it.

Constraints: the stack in spec 0001 (Laravel 13, PHP with GD (8.4 locally and in production), intervention/image v4, private `local` disk, Pest), the `laravel-security` rules (validate content, size and dimensions; server chosen names; store outside a public, executable place), and the brief's keep it simple tone. No new environment variables or services.

## Requirements

**User stories**:
- As a signed in user, I want to upload a profile picture so that my account shows my face.
- As the operator, I want any uploaded file to be inert so that nobody can run code on the server through the upload.

**Acceptance criteria**:
- **AC-1**: A JPEG, PNG or WebP up to 2 MB and up to 4000 by 4000 pixels is accepted; it is stored as a JPEG of at most 512 by 512 pixels and `users.avatar_path` points to it.
- **AC-2**: A file whose content is not an image (for example PHP source named `shell.jpg`) is rejected with a validation error on `avatar`, nothing is stored, and `avatar_path` is unchanged.
- **AC-3**: A polyglot (a valid image with `<?php` appended) is neutralised: the stored bytes contain no `<?php`, and the stored bytes differ from the uploaded bytes.
- **AC-4**: The stored file name is server chosen (`avatars/<uuid7>.jpg`), never the client file name, and the client extension is ignored.
- **AC-5**: The file is stored on the private `local` disk (root `storage/app/private`), never under `public/`, and is not reachable by any direct URL.
- **AC-6**: `GET /settings/avatar` returns the signed in user's own picture with `Content-Type: image/jpeg` and `X-Content-Type-Options: nosniff`; it returns 404 when the user has no picture.
- **AC-7**: Guests cannot upload or view (redirected to login).
- **AC-8**: Uploading a new picture deletes the previous file from disk.
- **AC-9**: Over 2 MB, over 4000 by 4000 pixels, SVG, or a file GD cannot decode is rejected with a validation error on `avatar` and nothing is stored.
- **AC-10**: The README (Part 3) states the nginx rule that only `public/index.php` reaches PHP FPM and any other `.php` request is denied.

## Options considered

### Option 1: Validate only, keep original bytes, private disk

Content check with `File::image()` and `mimes`, `store('avatars')` on the private disk with a random name, serve through a controller.

**Pros**:
- Fewest moving parts; no image library.

**Cons**:
- A polyglot passes validation and is stored byte for byte. It cannot run from a private disk today, but one future misconfiguration (a symlink, a `local` file include bug) turns it live. It also fails the brief's "neutralised" proof in its strongest form.

### Option 2: Validate, re encode with GD, random name, private disk, serve through a controller (recommended)

Option 1 plus a redraw: decode the pixels with intervention/image v4 (GD driver), scale down, encode a fresh JPEG, store only those bytes.

**Pros**:
- Defence in depth: even if storage or the web server is later misconfigured, the stored bytes are server produced pixels with no payload.
- The test can prove neutralisation directly (`<?php` absent from stored bytes).
- Strips metadata (EXIF location data) as a side effect.

**Cons**:
- Adds one dependency and needs the `gd` extension.
- Decoding untrusted images costs memory (bounded by the pixel limit) and loses PNG transparency (it becomes a flat JPEG).

### Option 3: Public disk with nginx deny rules

Store under `storage/app/public` (served by the `storage:link` symlink) and rely on nginx to refuse `.php` there.

**Pros**:
- The web server serves images directly; no controller, cacheable.

**Cons**:
- Safety depends on server config outside the repo, which the reviewer cannot see in code, and the brief asks to "show in code". The `public` folder is exactly the place the Part 2 bug used.

## Decision

**Chosen option**: Option 2: validate content, re encode with GD, random UUIDv7 name, private disk, serve through an authenticated controller with `nosniff`.

**Implementation skills**: `laravel-security` (`.claude/skills/laravel-security/`)

## Rationale

The brief grades the "show in code" part, so every safeguard must live in the repo, not only in server config; that rules out Option 3 as the main defence (its nginx rule still goes in the README as a second layer). Option 1 is safe while storage stays private, but a polyglot survives intact and one later mistake makes it live; re encoding makes the stored bytes harmless no matter where they end up, which is what "neutralised" means. Spec 0001 already chose intervention/image and GD, so Option 2 adds nothing new to the stack.

## Feature design

**Data model sketch**:

| Table | Column | Type | Notes |
|---|---|---|---|
| `users` | `avatar_path` | string, nullable | Relative path on the `local` disk, e.g. `avatars/0193....jpg`. Null means no picture. Never a URL, never the client name. |

No new table. This spec is the only owner of the `avatar_path` migration (scope row 3 has no spec of its own; 0002 and 0003 do not add it).

**API surface**:

| Endpoint | Method | Key inputs | Key outputs | Auth | Key errors |
|---|---|---|---|---|---|
| `/settings/avatar` | POST | `avatar`: file (req), `_token` (CSRF) | redirect back with status `avatar-updated` | `auth` (session) | 422 style redirect with error on `avatar` (not an image, too big, too large in pixels, undecodable) · guest redirected to login |
| `/settings/avatar` | GET | none (always the signed in user) | JPEG bytes, `Content-Type: image/jpeg`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, max-age=0`, `Content-Disposition: inline; filename="avatar.jpg"` | `auth` (session) | 404 no picture · guest redirected to login |

Routes go in `routes/web.php` inside the `auth` middleware group, named `avatar.store` and `avatar.show`.

**Value sourcing**:

| Action | Value produced / displayed | Source |
|---|---|---|
| Store | Image bytes stored | Derived: GD decode of the upload, `scaleDown(512, 512)`, JPEG encode at quality 85. Never the uploaded bytes. |
| Store | File name | `Str::uuid7()` + fixed `.jpg`. Never `getClientOriginalName()` or `getClientOriginalExtension()`. |
| Store | Folder and disk | Fixed: `avatars/` on the `local` disk (spec 0001). |
| Store | Owner | `$request->user()`, never input. |
| Store | Old file to delete | The user's current `avatar_path` column, read before the update. |
| Show | Which file | `$request->user()->avatar_path` (no id in the URL, so no other user's picture can be asked for). |
| Show | Content type | Fixed `image/jpeg` (every stored file is a JPEG we encoded), never guessed from the file. |

**Key invariants**:
- Every file under `avatars/` was written by `AvatarProcessor` from re encoded pixels.
- No stored path contains client supplied text.
- Avatars never exist under `public_path()` or on the `public` disk.
- At most one avatar file per user on disk after a successful upload.

**Security model**:
Only the owner writes their own `avatar_path` (the owner comes from the session). Only the owner reads their own picture, through the app. No public URL exists. Layers, outermost first: (1) validation sniffs content with `finfo` (PHP's file type detector), checks size and pixels with `getimagesize`; (2) GD redraw destroys any payload; (3) server chosen `.jpg` name, so no `.php` name ever lands on disk; (4) private disk outside the web root; (5) served with a fixed type and `nosniff`; (6) README nginx rule as a server level backstop.

**The code (the brief's "show in code")**:

`app/Http/Requests/UpdateAvatarRequest.php`
```php
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

public function rules(): array
{
    return [
        'avatar' => [
            'required',
            File::image()                      // content sniffed via finfo; SVG excluded in Laravel 13
                ->types(['jpg', 'jpeg', 'png', 'webp'])  // mimes: checks content, not the client extension
                ->max(2 * 1024)                // KB
                ->dimensions(Rule::dimensions()->maxWidth(4000)->maxHeight(4000)),
        ],
    ];
}
```

`app/Services/AvatarProcessor.php`
```php
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

final class AvatarProcessor
{
    public function store(UploadedFile $file): string
    {
        try {
            $image = ImageManager::usingDriver(Driver::class)->decode($file->getRealPath());
        } catch (\Throwable) {
            throw ValidationException::withMessages(['avatar' => 'The file is not a valid image.']);
        }

        // Redraw: only decoded pixels survive. Appended bytes, comments and EXIF are gone.
        $jpeg = (string) $image->scaleDown(512, 512)->encodeUsingFormat(Format::JPEG, quality: 85);

        $path = 'avatars/'.Str::uuid7().'.jpg';   // server chosen; client name never used
        Storage::disk('local')->put($path, $jpeg); // storage/app/private, outside public/

        return $path;
    }
}
```

`app/Http/Controllers/AvatarController.php`
```php
public function store(UpdateAvatarRequest $request, AvatarProcessor $processor): RedirectResponse
{
    $user = $request->user();
    $old = $user->avatar_path;

    $user->forceFill(['avatar_path' => $processor->store($request->validated('avatar'))])->save();

    if ($old) {
        Storage::disk('local')->delete($old);  // only after the new one is saved
    }

    return back()->with('status', 'avatar-updated');
}

public function show(Request $request): BinaryFileResponse
{
    $path = $request->user()->avatar_path;
    abort_unless($path && Storage::disk('local')->exists($path), 404);

    return response()->file(Storage::disk('local')->path($path), [
        'Content-Type' => 'image/jpeg',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Disposition' => 'inline; filename="avatar.jpg"',
        'Cache-Control' => 'private, max-age=0',
    ]);
}
```

`avatar_path` is set with `forceFill` and stays out of `$fillable`, so no form can mass assign it.

**README nginx note (Part 3, AC-10)**:
```nginx
root /var/www/mm-miners/public;
location / { try_files $uri $uri/ /index.php?$query_string; }
location = /index.php { include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $realpath_root/index.php; fastcgi_pass unix:/run/php/php8.4-fpm.sock; }
location ~ \.php$ { return 404; }   # nothing but index.php ever runs
```

**Critical test scenarios** (write these first, in `tests/Feature/AvatarUploadTest.php`, and watch them fail):

```php
<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
});

function polyglotJpeg(): UploadedFile
{
    $real = UploadedFile::fake()->image('cat.jpg', 300, 300);
    $bytes = file_get_contents($real->getRealPath())."<?php system(\$_GET['c']); ?>";

    return UploadedFile::fake()->createWithContent('cat.jpg', $bytes);
}

it('rejects a php file renamed to .jpg', function () {
    $file = UploadedFile::fake()->createWithContent('shell.jpg', "<?php system(\$_GET['c']); ?>");

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasErrors('avatar');

    expect(Storage::disk('local')->allFiles())->toBeEmpty()
        ->and($this->user->fresh()->avatar_path)->toBeNull();
});

it('rejects php behind a fake jpeg header', function () {
    $file = UploadedFile::fake()->createWithContent('shell.jpg', "\xFF\xD8\xFF\xE0<?php system(\$_GET['c']); ?>");

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasErrors('avatar');

    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

it('neutralises a polyglot image with appended php', function () {
    $file = polyglotJpeg();
    $uploaded = file_get_contents($file->getRealPath());

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasNoErrors();

    $path = $this->user->fresh()->avatar_path;
    $stored = Storage::disk('local')->get($path);

    expect($stored)->not->toContain('<?php')
        ->and($stored)->not->toBe($uploaded)
        ->and(basename($path))->not->toBe('cat.jpg')
        ->and($path)->toMatch('/^avatars\/[0-9a-f-]{36}\.jpg$/')
        ->and(Storage::disk('public')->exists($path))->toBeFalse()
        ->and(file_exists(public_path($path)))->toBeFalse()
        ->and(file_exists(public_path('storage/'.$path)))->toBeFalse();
});

it('ignores the client extension and stores a jpeg', function () {
    $file = UploadedFile::fake()->image('me.png', 800, 600);

    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => $file]);

    $path = $this->user->fresh()->avatar_path;
    [$w, $h, $type] = getimagesizefromstring(Storage::disk('local')->get($path));
    expect($path)->toEndWith('.jpg')->and($type)->toBe(IMAGETYPE_JPEG)
        ->and(max($w, $h))->toBeLessThanOrEqual(512);
});

it('rejects too large, too many pixels and svg', function (UploadedFile $file) {
    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasErrors('avatar');
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
})->with([
    'over 2 MB' => fn () => UploadedFile::fake()->image('big.jpg')->size(2049),
    'over 4000 px' => fn () => UploadedFile::fake()->image('huge.jpg', 4001, 10),
    'svg' => fn () => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
]);

it('serves the own avatar with a fixed type and nosniff', function () {
    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => polyglotJpeg()]);

    $this->actingAs($this->user)->get(route('avatar.show'))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('returns 404 when the user has no avatar', function () {
    $this->actingAs($this->user)->get(route('avatar.show'))->assertNotFound();
});

it('deletes the old avatar on replace', function () {
    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('a.jpg')]);
    $old = $this->user->fresh()->avatar_path;

    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('b.jpg')]);

    Storage::disk('local')->assertMissing($old);
    expect(Storage::disk('local')->allFiles('avatars'))->toHaveCount(1);
});

it('redirects guests', function () {
    $this->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('a.jpg')])->assertRedirect(route('login'));
    $this->get(route('avatar.show'))->assertRedirect(route('login'));
});
```

`tests/Feature/AvatarDiskTest.php` (its own file, no `Storage::fake`, so it reads the real disk config):
```php
<?php

it('keeps the private disk outside public/', function () {
    $root = config('filesystems.disks.local.root');

    expect($root)->toBe(storage_path('app/private'))
        ->and(str_starts_with($root, public_path()))->toBeFalse();
});
```

Mapping: the two php tests verify **AC-2**, **AC-9**; polyglot verifies **AC-3**, **AC-4**, **AC-5**; disk location **AC-5**; extension test **AC-1**, **AC-4**; limits dataset **AC-9**; serve and 404 **AC-6**; replace **AC-8**; guests **AC-7**. The brief's named proof is `neutralises a polyglot image with appended php` plus `rejects a php file renamed to .jpg`.

## Build plan

Tracer Bullet: first prove one thin thread (upload a real picture, store it privately, serve it), then thicken it with each guard, test first each time.

1. Write `tests/Feature/AvatarUploadTest.php` and `AvatarDiskTest.php` exactly as above; run them and see them fail, satisfies **AC-1** to **AC-9**
2. `composer require intervention/image` (v4) and confirm `php -m` lists `gd`, satisfies **AC-3**
3. Migration `add_avatar_path_to_users_table`: nullable `avatar_path` string on `users` (owned here only), satisfies **AC-1**
4. Routes `avatar.store` and `avatar.show` in the `auth` group; `AvatarController` with `store` and `show` as above, satisfies **AC-6**, **AC-7**
5. `AvatarProcessor` (decode, scale, JPEG encode, UUIDv7 name, `local` disk) and wire it into `store`, satisfies **AC-1**, **AC-3**, **AC-4**, **AC-5**
6. `UpdateAvatarRequest` with `File::image()`, types, max size and dimensions; undecodable files mapped to a validation error, satisfies **AC-2**, **AC-9**
7. Delete the old file after saving the new path, satisfies **AC-8**
8. Small upload form (`enctype="multipart/form-data"`, `@csrf`) on the settings page and an `<img src="{{ route('avatar.show') }}">` in the layout, satisfies **AC-1**, **AC-6**
9. Add the nginx block above to the README deploy section (shared with spec 0005), satisfies **AC-10**
10. Run the full suite green, satisfies **AC-1** to **AC-9**

## Consequences

**Positive**:
- Each guard sits in one file and is named in a test, which maps directly onto the Part 2 `avatar` fix.
- Stored files are harmless even if storage or nginx is misconfigured later.

**Negative / tradeoffs**:
- Every avatar view goes through PHP (no direct static serving). Fine for one small picture per user.
- PNG transparency and animation are lost; pictures become flat JPEGs.
- GD decoding needs memory; the 4000 by 4000 limit keeps the worst case near 64 MB, under PHP's default 128 MB `memory_limit`.
- PHP's default `upload_max_filesize` is 2 MB, so a file just over the limit may fail at PHP level before Laravel sees it; the user still sees a validation error.
- No rate limit on uploads (the brief does not ask for one).

**Neutral**:
- intervention/image v4 method names (`usingDriver`, `decode`, `scaleDown`, `encodeUsingFormat`, `Format::JPEG`) come from `docs/brief/research.md`; check them against the installed version before writing step 5, and record any mismatch for the Part 4 AI workflow section.
- `UploadedFile::fake()->image()` needs GD in the test environment too.

## Assumed decisions (made for you, please review)

1. **Shape**: single file spec, FEATURE mode, linked to scope row 6.
2. **Limits**: JPEG, PNG, WebP only; 2 MB; 4000 by 4000 in; 512 by 512 JPEG quality 85 out (same as spec 0001).
3. **Routes**: `POST` and `GET /settings/avatar`, own picture only, no user id in the URL.
4. **Undecodable file** becomes a validation error (redirect with error), not a 500.
5. **Old file is deleted after** the new path is saved, so a failed upload never leaves the user without a picture.
6. **`avatar_path` migration lives here**, and only here.
7. **No upload rate limit, no delete avatar action** (not in the brief).
8. **References**: none. Cross check not run (you could not be asked); `Another model` is recommended at Beta.

## Follow-up

- [x] Linked on scope rows 6 and 3.
- [x] Assumed decisions accepted; scope row 6's decision box is ticked.
- [x] Spec 0005 and Part 3 include the nginx rule: only `index.php` reaches PHP, any other `.php` is 404 (AC-10).
- [x] `avatar_path` is added once, by this spec (cross check).
