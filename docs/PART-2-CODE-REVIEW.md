# Part 2: Code review

Both methods trust the request completely: who is asking, which record, what the input is, and where a file goes. Problems first, then the fixed code.

## `updatePool`

| # | Problem | Why it matters | Severity |
|---|---|---|---|
| 1 | No auth or ownership check | Any user (or a guest, if the route isn't behind `auth`) can change any miner by guessing its id. Classic IDOR: redirect someone else's hashrate to your pool. | Critical |
| 2 | `Miner::find()` can return `null` | A missing id hits `null->pool_url` and throws a 500 instead of a 404, and the error page can leak a stack trace. | Medium |
| 3 | No validation on `pool_url` | Empty, `http://`, `javascript:`, a stored XSS payload or a host with credentials all get saved. Should be `stratum+tcp://` or `stratum+ssl://` with a real host and port. | High |
| 4 | Raw `$request->x` instead of validated data | Whatever arrives is written. No single list of allowed fields, so the next edit to this method tends to widen the hole. | High |
| 5 | Writes `worker` too | The action is "change pool". An unvalidated, unrequested second field changes silently; an empty `worker` nulls it. | Medium |
| 6 | No rate limit | Lets a script iterate ids (combined with #1) or flap a pool URL thousands of times a minute. | Medium |
| 7 | No audit log | A hijacked miner can't be traced: no who, when, old value, new value, IP. The brief requires it. | High |
| 8 | No transaction | Once an audit row exists, the change and the log must commit together, or you get changes with no history. | Medium |
| 9 | No locking on the read | Two concurrent updates can both log the same "old" value. | Low |
| 10 | `back()` with no feedback | No success message, and it depends on the `Referer` header. Redirect to a named route with a status. | Low |
| 11 | Untyped `$minerId`, no return type | Route model binding gives the 404 for free and documents intent. | Low |

## `avatar`

| # | Problem | Why it matters | Severity |
|---|---|---|---|
| 1 | No validation at all | `file('avatar')` is `null` when nothing is sent, so `->move()` throws a 500. Any type of file is accepted. | High |
| 2 | Saved into `public_path('uploads')` | That folder is the web root. A file named `shell.php` is reachable by URL and PHP-FPM will run it: remote code execution. | Critical |
| 3 | Client filename used as-is | `../../` style names try path traversal; `index.php` or `.htaccess` overwrite real files; `shell.php`, `x.phtml`, `x.php.jpg` (on loose server configs) execute. | Critical |
| 4 | Names collide | Two users uploading `me.jpg` overwrite each other's pictures. | Medium |
| 5 | Extension trusted, content never checked | A PHP file renamed to `.jpg` is stored as-is. The brief's exact scenario. | High |
| 6 | SVG and HTML accepted | Served from your own origin, an SVG or HTML file runs JavaScript: stored XSS against anyone who opens it. | High |
| 7 | Polyglots survive even content checks | A real JPEG with `<?php ... ?>` appended passes MIME sniffing. Only redrawing the image removes the payload. | High |
| 8 | No size or pixel limit | Disk fill, and decompression bombs (small file, huge dimensions) exhaust memory. | Medium |
| 9 | Not linked to a user | The file is moved but nothing records whose it is, and there is no auth guard on who may upload. | Medium |
| 10 | Old picture never deleted | Orphaned files pile up and keep EXIF data (often GPS location) of every past upload. | Low |
| 11 | No served content type | Served by the web server, browsers may sniff the type. Serve through the app with a fixed `image/jpeg` and `nosniff`. | Medium |
| 12 | `back()` with no status or error feedback | Same as above. | Low |

## Fixed version

This is the code in `app/` now (specs 0003 and 0004), trimmed of comments and `@var` lines. Routes sit in the `auth` group; the pool route has `throttle:pool-updates` and the upload route `throttle:avatar-uploads` (both 10 a minute per user).

```php
// routes/web.php
Route::middleware(['auth'])->group(function () {
    Route::patch('miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-updates')
        ->name('miners.pool.update');
    Route::post('settings/avatar', [AvatarController::class, 'store'])
        ->middleware('throttle:avatar-uploads')
        ->name('avatar.store');
    Route::get('settings/avatar', [AvatarController::class, 'show'])->name('avatar.show');
});

// AppServiceProvider::boot()
RateLimiter::for('pool-updates', fn (Request $request): Limit => Limit::perMinute(10)
    ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

// UpdateMinerPoolRequest: Laravel runs authorize() before rules(), so a
// non-owner gets 403 even when the pool URL is invalid.
public function authorize(): bool
{
    return $this->user()?->can('update', $this->route('miner')) ?? false;  // MinerPolicy
}

public function rules(): array
{
    return ['pool_url' => ['required', 'string', new StratumUrl]];  // only key, so `worker` etc. are dropped
}

// MinerPolicy
public function update(User $user, Miner $miner): bool
{
    return $user->id === $miner->user_id;
}

// MinerController
public function updatePool(UpdateMinerPoolRequest $request, Miner $miner): RedirectResponse
{
    $user = $request->user();
    $new = $request->validated('pool_url');

    DB::transaction(function () use ($request, $user, $miner, $new): void {
        $locked = Miner::whereKey($miner->id)->lockForUpdate()->firstOrFail();
        $old = $locked->pool_url;

        if ($old === $new) {
            return;                              // not a change, nothing to log
        }

        $locked->update(['pool_url' => $new]);

        AuditLog::create([                       // insert only: model events + DB triggers
            'user_id' => $user->id,
            'miner_id' => $locked->id,
            'old_value' => $old,
            'new_value' => $new,
            'ip_address' => $request->ip(),
        ]);
    });

    return to_route('miners.index')->with('status', 'Pool URL updated.');
}

// StratumUrl: <= 255 chars, no whitespace or control chars, then an anchored
// regex over the whole raw string: stratum+(tcp|ssl)://, one host (hostname,
// IPv4 with octets 0-255, or [IPv6]) and a port 1-65535, nothing after it.
// parse_url() is a second check (no user/pass/path/query/fragment, port >= 1),
// and the host goes through filter_var. parse_url() alone let through
// `:3333\`, `:+3333`, `host.` and `999.999.999.999`.

// UpdateAvatarRequest::rules()
return [
    'avatar' => [
        'required',
        File::image()                                     // SVG excluded unless allowSvg
            ->types(['jpg', 'jpeg', 'png', 'webp'])       // checks content, not the extension
            ->max(2 * 1024)                               // KB
            ->dimensions(Rule::dimensions()->maxWidth(4000)->maxHeight(4000)),
    ],
];

// AvatarController
public function store(UpdateAvatarRequest $request, AvatarProcessor $processor): RedirectResponse
{
    $user = $request->user();
    $old = $user->avatar_path;
    $new = $processor->store($request->validated('avatar'));

    try {
        $user->forceFill(['avatar_path' => $new])->save();  // avatar_path is not fillable
    } catch (Throwable $e) {
        Storage::disk('local')->delete($new);               // no orphan file on disk
        throw $e;
    }

    if ($old !== null) {
        Storage::disk('local')->delete($old);               // only after the new one is saved
    }

    return back()->with('status', 'avatar-updated');
}

public function show(Request $request): BinaryFileResponse
{
    $path = $request->user()->avatar_path;                  // no id in the URL: own picture only
    abort_unless($path !== null && Storage::disk('local')->exists($path), 404);

    return response()->file(Storage::disk('local')->path($path), [
        'Content-Type' => 'image/jpeg',
        'X-Content-Type-Options' => 'nosniff',
        'Content-Disposition' => 'inline; filename="avatar.jpg"',
        'Cache-Control' => 'private, max-age=0',
    ]);
}

// AvatarProcessor::store()
try {
    $image = ImageManager::usingDriver(Driver::class)->decodePath($file->getRealPath());
    $jpeg = $image->scaleDown(512, 512)->encodeUsingFormat(Format::JPEG, quality: 85)->toString();
} catch (Throwable) {
    throw ValidationException::withMessages(['avatar' => __('The file could not be read as an image. Please upload a different JPG, PNG or WebP.')]);
}

$path = 'avatars/'.Str::uuid7().'.jpg';     // client name and extension never used
Storage::disk('local')->put($path, $jpeg);  // storage/app/private, outside public/

return $path;
```

Why it holds: ownership is checked in the form request before validation, so a non-owner always gets 403 and never sees error messages; route binding gives 404 for a missing id; only the validated `pool_url` is ever written; the change and its audit row commit together, and the database itself refuses updates and deletes on `audit_logs`. For avatars, content is checked, then the image is redrawn so only pixels survive (a polyglot loses its payload), the name is ours, the file lives outside the web root, and it is served with a fixed type and `nosniff`. As a server level backstop, nginx only passes `public/index.php` to PHP-FPM (see [Part 3](PART-3-DEPLOYMENT.md)).
