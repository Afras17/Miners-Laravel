<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// AC-5: a real upload (no Storage::fake) lands under storage/app/private, never public/.
it('writes the uploaded avatar to the private disk, outside public/', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('avatar.store'), ['avatar' => UploadedFile::fake()->image('a.jpg')])
        ->assertSessionHasNoErrors();

    $path = $user->fresh()->avatar_path;

    try {
        expect(is_file(storage_path('app/private/'.$path)))->toBeTrue()
            ->and(is_file(storage_path('app/public/'.$path)))->toBeFalse()
            ->and(is_file(public_path($path)))->toBeFalse()
            ->and(is_file(public_path('storage/'.$path)))->toBeFalse();
    } finally {
        foreach (['local', 'public'] as $disk) {
            Storage::disk($disk)->delete($path);
        }
    }
});
