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

// AC-2
it('rejects a php file renamed to .jpg', function () {
    $file = UploadedFile::fake()->createWithContent('shell.jpg', "<?php system(\$_GET['c']); ?>");

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasErrors('avatar');

    expect(Storage::disk('local')->allFiles())->toBeEmpty()
        ->and($this->user->fresh()->avatar_path)->toBeNull();
});

// AC-2, AC-9
it('rejects php behind a fake jpeg header', function () {
    $file = UploadedFile::fake()->createWithContent('shell.jpg', "\xFF\xD8\xFF\xE0<?php system(\$_GET['c']); ?>");

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasErrors('avatar');

    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

// AC-9: passes every validation rule (finfo says jpeg, getimagesize reads the
// header) but has no image data, so only the GD decode in AvatarProcessor stops it.
it('rejects a jpeg that GD cannot decode with a clear message', function () {
    $source = UploadedFile::fake()->image('a.jpg', 100, 100);
    $real = file_get_contents($source->getRealPath());
    $headerOnly = substr($real, 0, strpos($real, "\xFF\xDA")); // cut before the scan data
    $file = UploadedFile::fake()->createWithContent('a.jpg', $headerOnly);

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasErrors(['avatar' => 'The file could not be read as an image. Please upload a different JPG, PNG or WebP.']);

    expect(Storage::disk('local')->allFiles())->toBeEmpty()
        ->and($this->user->fresh()->avatar_path)->toBeNull();
});

// AC-3, AC-4, AC-5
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

// AC-1, AC-4
it('ignores the client extension and stores a jpeg', function () {
    $file = UploadedFile::fake()->image('me.png', 800, 600);

    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => $file]);

    $path = $this->user->fresh()->avatar_path;
    [$w, $h, $type] = getimagesizefromstring(Storage::disk('local')->get($path));
    expect($path)->toEndWith('.jpg')->and($type)->toBe(IMAGETYPE_JPEG)
        ->and(max($w, $h))->toBeLessThanOrEqual(512);
});

// AC-9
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

// AC-6
it('serves the own avatar with a fixed type and nosniff', function () {
    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => polyglotJpeg()]);

    $this->actingAs($this->user)->get(route('avatar.show'))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

// AC-6
it('returns 404 when the user has no avatar', function () {
    $this->actingAs($this->user)->get(route('avatar.show'))->assertNotFound();
});

// AC-6: cross user. No id in the URL, so another user only ever gets their own picture.
it('never serves another user\'s avatar', function () {
    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('a.jpg')]);
    $other = User::factory()->create();

    $this->actingAs($other)->get(route('avatar.show'))->assertNotFound();

    // Once the other user has a picture, asking for the first user's still returns their own.
    $this->actingAs($other)->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('b.jpg', 50, 80)]);
    $response = $this->actingAs($other)->get(route('avatar.show', ['user' => $this->user->id]))->assertOk();

    expect(file_get_contents($response->baseResponse->getFile()->getPathname()))
        ->toBe(Storage::disk('local')->get($other->fresh()->avatar_path))
        ->not->toBe(Storage::disk('local')->get($this->user->fresh()->avatar_path));
});

// AC-8
it('deletes the old avatar on replace', function () {
    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('a.jpg')]);
    $old = $this->user->fresh()->avatar_path;

    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('b.jpg')]);

    Storage::disk('local')->assertMissing($old);
    expect(Storage::disk('local')->allFiles('avatars'))->toHaveCount(1);
});

// AC-8: no orphan file when saving the user fails after the new file is written
it('deletes the new file when saving the user fails', function () {
    User::saving(fn () => throw new RuntimeException('db down'));

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('a.jpg')])
        ->assertServerError();

    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

// AC-7
it('redirects guests', function () {
    $this->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('a.jpg')])->assertRedirect(route('login'));
    $this->get(route('avatar.show'))->assertRedirect(route('login'));
});

// AC-1, AC-6: the form exists on the settings profile page
it('shows the upload form on the profile settings page', function () {
    $this->actingAs($this->user)->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('action="'.route('avatar.store').'"', false)
        ->assertSee('enctype="multipart/form-data"', false);
});

it('rate limits avatar uploads to 10 per minute per user', function () {
    foreach (range(1, 10) as $i) {
        $this->actingAs($this->user)
            ->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image("a{$i}.jpg", 50, 50)])
            ->assertSessionHasNoErrors();
    }

    $this->actingAs($this->user)
        ->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('a11.jpg', 50, 50)])
        ->assertTooManyRequests();

    $this->actingAs(User::factory()->create())
        ->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('b.jpg', 50, 50)])
        ->assertSessionHasNoErrors();
});

// Browser finding: a file over PHP's upload_max_filesize never reaches the size rule,
// so the user saw the vague "The avatar failed to upload."
it('explains the size limit when php rejects an oversized upload', function () {
    $user = User::factory()->create();
    $tmp = tempnam(sys_get_temp_dir(), 'big');
    file_put_contents($tmp, '');
    $file = new UploadedFile($tmp, 'big.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->actingAs($user)
        ->from('/settings/profile')
        ->post(route('avatar.store'), ['avatar' => $file])
        ->assertSessionHasErrors(['avatar' => 'The picture must be 2 MB or smaller.']);
});
