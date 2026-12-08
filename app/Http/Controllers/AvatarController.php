<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAvatarRequest;
use App\Models\User;
use App\Services\AvatarProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class AvatarController extends Controller
{
    public function store(UpdateAvatarRequest $request, AvatarProcessor $processor): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $old = $user->avatar_path;

        /** @var UploadedFile $file */
        $file = $request->validated('avatar');

        $new = $processor->store($file);

        try {
            // avatar_path is not fillable; only this line ever sets it.
            $user->forceFill(['avatar_path' => $new])->save();
        } catch (Throwable $e) {
            Storage::disk('local')->delete($new); // no orphan file on disk
            throw $e;
        }

        if ($old !== null) {
            Storage::disk('local')->delete($old); // only after the new one is saved
        }

        return back()->with('status', 'avatar-updated');
    }

    /**
     * Always the signed in user's own picture: there is no id in the URL.
     */
    public function show(Request $request): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $path = $user->avatar_path;

        abort_unless($path !== null && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="avatar.jpg"',
            'Cache-Control' => 'private, max-age=0',
        ]);
    }
}
