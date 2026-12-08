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
    $this->actingAs($other)->get(route('avatar.show', ['user' => $this->user->id]))->assertNotFound();
});

// AC-8
it('deletes the old avatar on replace', function () {
    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('a.jpg')]);
    $old = $this->user->fresh()->avatar_path;

    $this->actingAs($this->user)->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('b.jpg')]);

    Storage::disk('local')->assertMissing($old);
    expect(Storage::disk('local')->allFiles('avatars'))->toHaveCount(1);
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
