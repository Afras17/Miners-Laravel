# 0003. Miners with owner only pool URL changes and an insert only audit log

**Date**: 2026-12-08
**Status**: Accepted
**Scope**: row 5, Miners (and the `miners`/`audit_logs` part of row 3, Data model) ([scope](../scope/scope.md))

## Summary

A signed in user can add a miner (name, IP address, pool URL, worker name) and change the pool URL of their own miners only. Another user's miner gets a 403 (forbidden) from a policy, pool URLs must be a real `stratum+tcp://` or `stratum+ssl://` address with a host and a port, the change endpoint allows 10 requests a minute per user, and every real change writes one audit row (user, time, old value, new value, IP) in the same database transaction as the change. You build it test first: the Pest tests below come before the code. You were not available, so every choice the brief does not settle is marked **Assumed** for you to confirm or change.

## Context

This is scope row 5, the core of the brief and where most of the grading weight sits. It also settles the two tables scope row 3 lists for this slice (`miners` and `audit_logs`); the `users` columns belong to the auth spec (0002, 2FA columns from the kit) and the avatar spec (0004, which owns the `avatar_path` migration).

The forces are security, not scale: one user type, a handful of rows, SQLite. The brief grades ownership (a user must never touch another user's miner), input validation (pool URL scheme, IP address), rate limiting, a trustworthy audit trail, and mass assignment. Part 2 of the brief shows the broken version of this exact endpoint (`Miner::find` with no owner check, raw request fields, an extra `worker` write, no log, no limit), so this design must also read as the fixed version of that snippet.

Constraints from spec 0001 (in force): Laravel 13, plain controllers with form requests, one `MinerPolicy`, a shared `StratumUrl` rule, `throttle:pool-updates` defined in `AppServiceProvider::boot()`, 403 for another user's miner, custom insert only `audit_logs` table, Pest tests. This feature assumes the starter kit auth from spec 0002 (written in parallel); it needs only the `auth` middleware and a `users.id`.

## Requirements

**User stories**:
- As a signed in user, I want to add my mining machines so that I can manage them in one place.
- As a signed in user, I want to point one of my miners at a different pool so that it mines where I choose, and nobody else can do that for me.
- As the account owner, I want every pool change recorded with who, when, from where, and what changed so that a hijacked miner can be traced.

**Acceptance criteria**:
- **AC-1**: A guest who requests any miner route (`GET /miners`, `POST /miners`, `PATCH /miners/{miner}/pool`) is redirected to the login page and nothing is written.
- **AC-2**: A signed in user can add a miner with name, IP address, pool URL, and worker name; the miner is owned by that user even if the form posts a `user_id`.
- **AC-3**: The miner list shows only the signed in user's miners, paginated (25 per page), with every field HTML escaped.
- **AC-4**: Adding a miner rejects a missing field, an IP address that is not a valid IPv4 or IPv6 address, an invalid worker name, and a pool URL that fails AC-6; nothing is saved.
- **AC-5**: A user can change the pool URL of their own miner; only `pool_url` changes, even if the request also sends `worker`, `name`, `ip_address`, or `user_id`.
- **AC-6**: A pool URL is accepted only if it starts with `stratum+tcp://` or `stratum+ssl://` (lowercase), has a valid host (hostname, IPv4, or bracketed IPv6) and a port from 1 to 65535, has no user info, path, query, fragment, or whitespace, and is at most 255 characters. Anything else is a validation error and changes nothing.
- **AC-7**: Changing the pool URL of another user's miner returns 403, leaves the miner unchanged, and writes no audit row. A miner id that does not exist returns 404.
- **AC-8**: The pool change endpoint allows 10 requests per minute per user; the 11th within the minute returns 429 and changes nothing. One user hitting the limit does not limit another user.
- **AC-9**: Every successful pool change writes exactly one `audit_logs` row with the acting user's id, the miner id, the old value, the new value, the request IP, and the time. Submitting the same URL the miner already has writes nothing.
- **AC-10**: The pool update and its audit row are written in one database transaction: if the audit insert fails, the pool URL is not changed.
- **AC-11**: Audit rows are insert only: updating or deleting an `AuditLog` through the model throws, and the row stays as written.

## Options considered

### Option 1: Plain controller + form requests + policy + model hook audit row in `DB::transaction` (recommended)

`UpdateMinerPoolRequest::authorize()` checks `MinerPolicy@update` (before the rules run), `MinerController::updatePool` takes `$request->validated()`, and inside one transaction updates `pool_url` and inserts an `AuditLog`. The audit model refuses updates and deletes in its `booted()` hook.

**Pros**: every graded rule sits in one named file; matches spec 0001 and mirrors the Part 2 fix line for line; plain HTTP tests.
**Cons**: the audit write lives in the controller, so a future second writer of `pool_url` must remember to log too.

### Option 2: Eloquent observer on `Miner` writes the audit row on `updated`

**Pros**: any code path that changes `pool_url` is logged automatically.
**Cons**: the observer needs the request IP and user, so it reaches into global request state; logic is hidden from the reader of the controller; the brief names one endpoint, so the extra reach buys nothing.

### Option 3: An audit package (for example spatie/laravel-activitylog)

**Pros**: mature, generic, queryable.
**Cons**: a new dependency, a generic schema the brief did not ask for, no insert only guarantee out of the box; spec 0001 already ruled it out.

### Option 4: Database triggers that block `UPDATE`/`DELETE` on `audit_logs`

**Pros**: insert only holds even against raw queries.
**Cons**: engine specific SQL (SQLite now, MySQL or Postgres in production), harder to read in a three hour take home; production hardening is a database grant, which the Part 3 README can mention.

## Decision

**Chosen option**: Option 1: plain `MinerController` with form requests, `MinerPolicy`, the shared `StratumUrl` rule, `throttle:pool-updates`, and an insert only `AuditLog` row written inside the same `DB::transaction` as the pool change.

**Implementation skills**: `laravel-security` (`laravel/boost`, `.claude/skills/laravel-security/`)

## Rationale

The brief grades visible, explainable security controls, and spec 0001 already fixed the shape (controllers, policy, form requests, one rule, custom audit table). Option 1 puts each control in one obvious place and keeps the transaction boundary readable in a few lines, which is also exactly what the Part 2 write up has to show. Option 2 hides the audit write and couples a model to request state; Option 3 adds a dependency for one table; Option 4 adds database specific SQL for a guarantee that a production database grant gives more cleanly. Model hooks plus a test are the right weight here.

## Feature design

**Data model sketch**:

`miners`
| Column | Type | Rules |
|---|---|---|
| `id` | bigint, PK | |
| `user_id` | `foreignId()->constrained()->cascadeOnDelete()` | required, indexed (by the FK) |
| `name` | string(100) | required |
| `ip_address` | string(45) | required (45 fits the longest IPv6 text form) |
| `pool_url` | string(255) | required |
| `worker` | string(100) | required |
| `created_at`, `updated_at` | timestamps | |

No unique constraints (**Assumed**: two miners may share a name or IP; the brief asks for none).

`audit_logs`
| Column | Type | Rules |
|---|---|---|
| `id` | bigint, PK | |
| `user_id` | `unsignedBigInteger`, indexed, no FK | required, the acting user |
| `miner_id` | `unsignedBigInteger`, indexed, no FK | required |
| `old_value` | string(255) | required |
| `new_value` | string(255) | required |
| `ip_address` | string(45) | required |
| `created_at` | timestamp, `useCurrent()` | required; no `updated_at` |

**Assumed**: `audit_logs` ids carry no foreign key, so deleting a user (the kit has a delete account page) or a miner never deletes or rewrites the history. A cascade or `nullOnDelete` would mean the database edits audit rows, which breaks insert only.

Models:
- `Miner`: `$fillable = ['name', 'ip_address', 'pool_url', 'worker']` (never `user_id`), `belongsTo(User)`; `User` gets `hasMany(Miner)`. `MinerFactory` with defaults `pool_url = 'stratum+tcp://pool.example.com:3333'`, `worker = 'rig01'`, `ip_address = fake()->ipv4()`.
- `AuditLog`: `const UPDATED_AT = null`; `$fillable = ['user_id', 'miner_id', 'old_value', 'new_value', 'ip_address']`; `booted()` registers `updating` and `deleting` listeners that throw `LogicException('Audit log rows are insert only.')`.

**State transitions**: none. A miner has no lifecycle states; only `pool_url` changes.

**API surface** (all routes in `routes/web.php`, `web` middleware group, CSRF on every form):
| Endpoint | Method | Key inputs | Key outputs | Auth | Key errors |
|---|---|---|---|---|---|
| `/miners` (`miners.index`) | GET | `page`:int (opt) | Blade page: own miners (25 per page) + add form + a pool form per miner | `auth` | 302 to login for a guest |
| `/miners` (`miners.store`) | POST | `name`:string (req, max 100), `ip_address`:string (req, `ip`), `pool_url`:string (req, `StratumUrl`), `worker`:string (req, max 100, `regex:/^[A-Za-z0-9._-]+$/`) | 302 to `miners.index`, flash `status` | `auth` | 302 back with errors (422 for JSON) |
| `/miners/{miner}/pool` (`miners.pool.update`) | PATCH | `pool_url`:string (req, `StratumUrl`) | 302 to `miners.index`, flash `status` | `auth`, `throttle:pool-updates`, `MinerPolicy@update` | 403 not owner, 404 no such miner, 422 invalid URL, 429 limit |

Middleware order on the pool route: `['auth', 'throttle:pool-updates']`; `UpdateMinerPoolRequest::authorize()` checks the policy before validation, so a non owner gets 403 even with an invalid URL. (**Assumed**: a refused 403 still counts toward the limit, which slows id guessing.) No `verified` middleware: spec 0002 has no email verification, so every app route uses `auth` only.

`StratumUrl` (`app/Rules/StratumUrl.php`, `ValidationRule`), one rule shared by store and pool update. It fails unless all hold:
1. value is a string, at most 255 characters, no whitespace or control characters;
2. value starts with `stratum+tcp://` or `stratum+ssl://` (exact, lowercase);
3. `parse_url()` succeeds and returns `host` and `port`, and returns no `user`, `pass`, `path`, `query`, or `fragment`;
4. `port` is 1 to 65535;
5. host is a valid hostname (`filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)`), or an IPv4 address, or an IPv6 address inside brackets (`[2001:db8::1]`, brackets stripped before `FILTER_VALIDATE_IP`).
Message: `The pool URL must look like stratum+tcp://host:port or stratum+ssl://host:port.`

Rate limiter in `AppServiceProvider::boot()`:
```php
RateLimiter::for('pool-updates', fn (Request $request) =>
    Limit::perMinute(10)->by((string) $request->user()?->id ?: $request->ip()));
```

Pool update (the whole controller method, the fixed version Part 2 points at):
```php
public function updatePool(UpdateMinerPoolRequest $request, Miner $miner): RedirectResponse
{
    // ownership already checked in UpdateMinerPoolRequest::authorize()
    $new = $request->validated('pool_url');

    DB::transaction(function () use ($request, $miner, $new) {
        $miner = Miner::whereKey($miner->id)->lockForUpdate()->firstOrFail();
        $old = $miner->pool_url;
        if ($old === $new) {
            return;
        }
        $miner->update(['pool_url' => $new]);
        AuditLog::create([
            'user_id' => $request->user()->id,
            'miner_id' => $miner->id,
            'old_value' => $old,
            'new_value' => $new,
            'ip_address' => $request->ip(),
        ]);
    });

    return to_route('miners.index')->with('status', 'Pool URL updated.');
}
```
(This is the design contract for the build, not code written now.)

**Value sourcing**:
| Action | Value produced / displayed | Source |
|---|---|---|
| store | `miners.user_id` | `$request->user()->miners()->create(...)`, never input |
| store | `name`, `ip_address`, `pool_url`, `worker` | `StoreMinerRequest::validated()` |
| index | the list | `$request->user()->miners()->latest()->paginate(25)` |
| pool update | which miner | route model binding `{miner}` (404 if missing), then `MinerPolicy::update`: `$user->id === $miner->user_id` |
| pool update | new `pool_url` | `UpdateMinerPoolRequest::validated('pool_url')` (the only rule key, so extra fields are dropped) |
| pool update | `audit_logs.old_value` | `miners.pool_url` read under `lockForUpdate` inside the transaction |
| pool update | `audit_logs.new_value` | the validated `pool_url` |
| pool update | `audit_logs.user_id` | `$request->user()->id` |
| pool update | `audit_logs.miner_id` | the bound miner's id |
| pool update | `audit_logs.ip_address` | `$request->ip()` (behind a proxy needs trusted proxies, Part 3 README) |
| pool update | `audit_logs.created_at` | Eloquent timestamp at insert, app timezone UTC |
| pool update | 429 | `RateLimiter` `pool-updates`, keyed by user id |
| pool update | flash message | fixed string `Pool URL updated.` (also shown for an unchanged URL) |

**Key invariants**:
- A miner's owner is set once from the session user and never from input (`user_id` not fillable).
- Only the owner can change `pool_url`; no other miner field is writable after creation (no edit feature, scope Assumed decision 2).
- Every stored `pool_url` passed `StratumUrl`, on create and on change.
- One real pool change equals exactly one audit row, committed together or not at all.
- Audit rows are never updated or deleted through the app; no database cascade touches them.

**Security model**:
- Authenticated users only. Each user reads and writes only their own miners: list scoped through the relation, change guarded by `MinerPolicy@update` (403). No admin role.
- Validation is not authorization: the form request's `authorize()` calls `MinerPolicy@update`, and Laravel runs it before the rules, so a non owner gets 403 and never sees validation messages (the policy is the single ownership check).
- Mass assignment: explicit `$fillable` on both models; controllers use only `validated()`.
- Output: Blade `{{ }}` only, never `{!! !!}`, for every miner field.
- CSRF: `@csrf` on both forms; the pool form uses `@method('PATCH')`.
- Rate limit only on the pool route (the brief names only that endpoint; **Assumed** no limit on store).
- No compliance scope. IP addresses in the audit log are personal data in a general sense; acceptable for a demo, noted for the README.

**Configuration required**: none. No new environment variables or credentials.

**Critical test scenarios**:
- Happy path: owner changes the pool URL, one audit row with user, old, new, IP, and time, verifies **AC-5**, **AC-9**
- Failure case: audit insert throws inside the transaction, pool URL unchanged, verifies **AC-10**
- Auth/permission: a user cannot change another user's miner, gets 403, nothing changes, verifies **AC-7**

**Tests to write first** (`tests/Feature/MinerTest.php`, Pest, `RefreshDatabase` as the kit configures it; each goes red before its code exists):

```php
use App\Models\AuditLog;
use App\Models\Miner;
use App\Models\User;

const VALID_POOL = 'stratum+tcp://pool.example.com:3333';
const NEW_POOL = 'stratum+ssl://eu.pool.example.com:4444';

// AC-1
it('redirects guests away from every miner route', function () {
    $miner = Miner::factory()->create();

    $this->get('/miners')->assertRedirect('/login');
    $this->post('/miners', [])->assertRedirect('/login');
    $this->patch("/miners/{$miner->id}/pool", ['pool_url' => NEW_POOL])->assertRedirect('/login');

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(Miner::count())->toBe(1);
});

// AC-2
it('lets a user add a miner they own, ignoring a posted user_id', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->post('/miners', [
        'name' => 'Rack A1', 'ip_address' => '192.168.1.50',
        'pool_url' => VALID_POOL, 'worker' => 'acct.rig01', 'user_id' => $other->id,
    ])->assertRedirect('/miners')->assertSessionHasNoErrors();

    $miner = Miner::sole();
    expect($miner->user_id)->toBe($user->id)
        ->and($miner->ip_address)->toBe('192.168.1.50')
        ->and($miner->worker)->toBe('acct.rig01');
});

// AC-3
it('lists only the signed in user\'s miners, escaped', function () {
    $user = User::factory()->create();
    Miner::factory()->for($user)->create(['name' => '<script>alert(1)</script>']);
    Miner::factory()->create(['name' => 'Someone elses rig']);

    $this->actingAs($user)->get('/miners')
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('Someone elses rig');
});

// AC-4
it('rejects invalid miner input', function (array $override, string $field) {
    $user = User::factory()->create();
    $valid = ['name' => 'Rig', 'ip_address' => '10.0.0.5', 'pool_url' => VALID_POOL, 'worker' => 'rig01'];

    $this->actingAs($user)->post('/miners', array_merge($valid, $override))
        ->assertSessionHasErrors($field);

    expect(Miner::count())->toBe(0);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'bad ip' => [['ip_address' => '999.1.1.1'], 'ip_address'],
    'hostname as ip' => [['ip_address' => 'miner.local'], 'ip_address'],
    'worker with space' => [['worker' => 'rig 01'], 'worker'],
    'http pool' => [['pool_url' => 'http://pool.example.com:3333'], 'pool_url'],
]);

// AC-5, AC-9
it('lets a user change the pool URL of their own miner and logs it', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL, 'worker' => 'rig01']);

    $this->actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->patch("/miners/{$miner->id}/pool", [
            'pool_url' => NEW_POOL, 'worker' => 'hijack', 'user_id' => 999, 'name' => 'x',
        ])
        ->assertRedirect('/miners')
        ->assertSessionHasNoErrors();

    $miner->refresh();
    expect($miner->pool_url)->toBe(NEW_POOL)
        ->and($miner->worker)->toBe('rig01')
        ->and($miner->user_id)->toBe($user->id);

    $log = AuditLog::sole();
    expect($log->user_id)->toBe($user->id)
        ->and($log->miner_id)->toBe($miner->id)
        ->and($log->old_value)->toBe(VALID_POOL)
        ->and($log->new_value)->toBe(NEW_POOL)
        ->and($log->ip_address)->toBe('203.0.113.7')
        ->and($log->created_at)->not->toBeNull();
});

// AC-9
it('writes no audit row when the pool URL is unchanged', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($user)->patch("/miners/{$miner->id}/pool", ['pool_url' => VALID_POOL])
        ->assertRedirect('/miners');

    expect(AuditLog::count())->toBe(0);
});

// AC-7 (brief proof, keep this exact name)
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

// AC-7
it('returns 404 for a miner that does not exist', function () {
    $this->actingAs(User::factory()->create())
        ->patch('/miners/999999/pool', ['pool_url' => NEW_POOL])
        ->assertNotFound();
});

// AC-6
it('rejects pool URLs that are not a real stratum address', function (string $url) {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($user)->patch("/miners/{$miner->id}/pool", ['pool_url' => $url])
        ->assertSessionHasErrors('pool_url');

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(AuditLog::count())->toBe(0);
})->with([
    'empty' => '',
    'http scheme' => 'http://pool.example.com:3333',
    'stratum udp' => 'stratum+udp://pool.example.com:3333',
    'uppercase scheme' => 'STRATUM+TCP://pool.example.com:3333',
    'prefix only' => 'stratum+tcp://',
    'no port' => 'stratum+tcp://pool.example.com',
    'port zero' => 'stratum+tcp://pool.example.com:0',
    'port too high' => 'stratum+tcp://pool.example.com:70000',
    'no host' => 'stratum+tcp://:3333',
    'credentials' => 'stratum+tcp://user:pass@pool.example.com:3333',
    'path' => 'stratum+tcp://pool.example.com:3333/x',
    'query' => 'stratum+tcp://pool.example.com:3333?a=1',
    'whitespace' => 'stratum+tcp://pool.example.com:3333 ',
    'bad host chars' => 'stratum+tcp://pool_example!.com:3333',
    'javascript' => 'javascript:alert(1)//stratum+tcp://a.b:1',
    'too long' => 'stratum+tcp://'.str_repeat('a.', 120).'com:3333',
]);

// AC-6
it('accepts valid stratum pool URLs', function (string $url) {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($user)->patch("/miners/{$miner->id}/pool", ['pool_url' => $url])
        ->assertSessionHasNoErrors();

    expect($miner->fresh()->pool_url)->toBe($url);
})->with([
    'tcp hostname' => 'stratum+tcp://btc.pool.example.com:3333',
    'ssl hostname' => 'stratum+ssl://pool.example.com:443',
    'ipv4 host' => 'stratum+tcp://203.0.113.10:3333',
    'ipv6 host' => 'stratum+tcp://[2001:db8::1]:3333',
]);

// AC-8
it('rate limits pool changes to 10 per minute per user', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create();

    foreach (range(1, 10) as $i) {
        $this->actingAs($user)
            ->patch("/miners/{$miner->id}/pool", ['pool_url' => "stratum+tcp://pool.example.com:{$i}"])
            ->assertRedirect('/miners');
    }

    $this->actingAs($user)
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => 'stratum+tcp://pool.example.com:4000'])
        ->assertTooManyRequests();

    expect($miner->fresh()->pool_url)->toBe('stratum+tcp://pool.example.com:10');

    $other = User::factory()->create();
    $otherMiner = Miner::factory()->for($other)->create();
    $this->actingAs($other)
        ->patch("/miners/{$otherMiner->id}/pool", ['pool_url' => NEW_POOL])
        ->assertRedirect('/miners');
});

// AC-10
it('does not change the pool URL when the audit insert fails', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);
    AuditLog::creating(fn () => throw new RuntimeException('audit store down'));

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($user)
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => NEW_POOL]))
        ->toThrow(RuntimeException::class);

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(AuditLog::count())->toBe(0);
});

// AC-11
it('keeps audit rows insert only', function () {
    $log = AuditLog::create([
        'user_id' => 1, 'miner_id' => 1, 'old_value' => VALID_POOL,
        'new_value' => NEW_POOL, 'ip_address' => '127.0.0.1',
    ]);

    expect(fn () => $log->update(['new_value' => 'stratum+tcp://x.example.com:1']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and($log->fresh()->new_value)->toBe(NEW_POOL);
});
```

Notes for the build: `'uppercase scheme'` is rejected by design (**Assumed**: exact lowercase scheme, the form of every real pool address); if the kit's Pest setup does not apply `RefreshDatabase` to `Feature`, add `uses(RefreshDatabase::class)` at the top. The rate limiter needs no reset between tests (the test cache store is `array`, fresh per test), and the throwing listener in the AC-10 test dies with that test's application instance.

## Build plan

Tracer Bullet, test first: thread one real request through route, policy, model, and database, then thicken one control at a time. Each step starts by making its named test(s) fail.

1. Migration `create_miners_table` and `Miner` model (`$fillable`, `belongsTo`), `User::miners()`, `MinerFactory`; satisfies **AC-2**, **AC-5**
2. Routes (`auth` group) and `MinerController@index` + `@store` with `StoreMinerRequest` (all four fields required, `ip`, worker regex, temporarily `string` for `pool_url`), minimal Blade `miners/index.blade.php` in the kit layout with `@csrf` and `{{ }}` only, paginate 25; tests AC-1, AC-2, AC-3; satisfies **AC-1**, **AC-2**, **AC-3**
3. `MinerPolicy@update` and `MinerController@updatePool` with `UpdateMinerPoolRequest` (only `pool_url`, policy in its `authorize()`), pool form per miner with `@method('PATCH')`; tests "user can change own" (without the audit asserts yet), "user cannot change another user's miner", 404; satisfies **AC-5**, **AC-7**
4. `app/Rules/StratumUrl.php`, used by both form requests, plus the IP and worker cases; tests AC-4 and both AC-6 datasets; satisfies **AC-4**, **AC-6**
5. `pool-updates` limiter in `AppServiceProvider::boot()` and `throttle:pool-updates` on the pool route; test AC-8; satisfies **AC-8**
6. Migration `create_audit_logs_table`, `AuditLog` model (`UPDATED_AT = null`, `$fillable`, insert only hooks), and the transaction with `lockForUpdate` and the unchanged URL skip in `updatePool`; turn on the audit asserts, add the unchanged, rollback, and insert only tests; satisfies **AC-9**, **AC-10**, **AC-11**
7. Run the full suite and Pint; confirm `user cannot change another user's miner` is green by name for scope row 7; satisfies **AC-7**

## Consequences

**Positive**:
- Every graded control is one named file plus one named test, and `updatePool` is the literal fixed version for the Part 2 write up.
- History survives user and miner deletion because no foreign key cascades into `audit_logs`.

**Negative / tradeoffs**:
- Insert only is enforced at the model layer only; a raw `DB::table('audit_logs')->update()` would bypass it. Production should give the app's database user `INSERT, SELECT` only on that table (say so in the Part 3 README).
- `audit_logs` has no foreign keys, so a bad id would not be caught by the database; only the controller writes rows, so the risk is small.
- A 403 attempt still uses one of the attacker's 10 requests; a legitimate user who mistypes ids burns their own budget too.
- `lockForUpdate` is a no op on SQLite (SQLite serialises writers anyway); it matters only on MySQL or Postgres.
- Only `pool_url` is editable; fixing a typo in a name or IP needs a new miner (no delete either, per scope Assumed decision 2).

**Neutral**:
- `$request->ip()` is the proxy's address until trusted proxies are configured (spec 0001 consequence).
- Times are stored in the app timezone (UTC by default).

## Assumed decisions (made for you, please review)

1. **Shape**: single file spec covering scope row 5 and the `miners`/`audit_logs` half of row 3.
2. **IP field**: Laravel `ip` rule, IPv4 or IPv6, private ranges allowed (miners sit on a LAN).
3. **Worker name**: required, max 100, letters, digits, dot, underscore, dash (covers `account.worker`).
4. **Pool URL**: exact lowercase scheme, host and port required, no credentials, path, query, or fragment, max 255.
5. **Unchanged URL**: no update and no audit row (not a change).
6. **Audit row FKs**: none, so deletes never touch history; insert only by model hooks, not triggers.
7. **Rate limit**: only the pool route, 10/min by user id, refused 403s count.
8. **List**: one page with forms, 25 per page; no separate create or edit pages; no `verified` middleware.
9. **No uniqueness** on miner name or IP.
10. **References**: none, matching the scope and spec 0001.
11. **Cross check**: not run (you could not be asked); recommended `Another model` at the Beta tier.

## Follow-up

- [x] Linked on scope rows 5 and 3.
- [x] Assumed decisions built as written, except: ownership moved into the form request (above), `StratumUrl` became an anchored regex instead of `parse_url()`, and insert only is also enforced by database triggers (migration `2026_12_08_150000`).
- [x] Aligned with spec 0002: `auth` only, no `verified`; `/login` in the AC-1 test is the same URL as `route('login')`.
- [x] Part 3: SQLite has no grants, so the insert only triggers do this job; spec 0005 notes no trusted proxy is needed (nginx talks to PHP FPM directly).
- [x] `laravel-security` conventions are in root `AGENTS.md` `## Rules` (written by `/audit`).
