# 0001. Laravel 13 monolith with the Livewire starter kit

**Date**: 2026-12-08
**Status**: Accepted
**Scope**: row 1, Stack & architecture ([scope](../../scope/scope.md))

## Summary

You build MM Miners as one small Laravel 13 app on PHP 8.4 locally and on the production server (spec 0005), started from the official Livewire starter kit, which already gives you sign up, log in and TOTP two factor auth (a six digit code from an authenticator app). SQLite holds the data locally and in tests, Pest runs the tests, and intervention/image redraws every uploaded picture so nothing hidden inside it can survive. Everything else (miners, pool changes, the audit log, avatars) is plain Laravel controllers, form requests and one policy, kept as small as the brief allows. You were not available, so every choice below is marked **Assumed** for you to confirm or change.

## Decision

**Chosen option**: Option 1: Laravel 13 + Livewire starter kit (Fortify auth), plain controllers for the app's own features.

You use the starter kit only for what it ships (auth, 2FA, settings pages, layout) and write the brief's features as ordinary HTTP controllers so ownership, validation, rate limiting and audit logging are each visible in one place and testable with plain feature tests.

**Implementation skills**: `laravel-security` (`laravel/boost`, `.claude/skills/laravel-security/`)

## Proposed stack

| Layer | Choice | Reason |
|---|---|---|
| Pattern | One monolith, no API layer, server rendered | A three to four hour take home with one user type needs nothing more. |
| Language | PHP 8.4 locally via Homebrew `php@8.4` (8.6 emits framework deprecations); PHP 8.4 in production from `ppa:ondrej/php` (spec 0005) | Both satisfy Laravel 13's `^8.3`; Homebrew `php` has GD built in. |
| Framework | Laravel 13 | Current release; Laravel 11 lost security support in Q1 2026, so you state this in the README as why "11 or newer" became 13. |
| Starter kit | Official Livewire starter kit (Livewire 4 + Flux free components + Tailwind), Laravel's own auth, not WorkOS | Ships Fortify login, register and TOTP 2FA with recovery codes; no third party account needed. |
| Auth and 2FA | laravel/fortify as the kit configures it, `Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])` | Proven library; never roll your own auth. |
| Primary DB | SQLite (file `database/database.sqlite` locally, in memory for tests) | Fixed constraint; zero setup for the reviewer. |
| ORM | Eloquent | Plain CRUD, no reporting queries. |
| Sessions, cache | Laravel defaults on the database driver | Nothing to run; no measured need for Redis. |
| Background jobs | None; nothing is queued | Every action is fast and synchronous. |
| File storage | Private `local` disk (root `storage/app/private`), avatars under `avatars/` | Outside the web root, so no uploaded file can ever be requested directly or executed. |
| Image handling | intervention/image v4 with the GD driver | Decodes and redraws the image as a fresh JPEG, which destroys any appended or embedded payload. |
| Audit log | Custom insert only `audit_logs` table and `AuditLog` model | Fewer moving parts and easier to explain than an activity log package. |
| Tests | Pest (version the kit ships, with PHPUnit underneath) | Ships with the kit; reads clearly for the two named proofs. |
| Formatting | Laravel Pint (ships with Laravel) | No extra tooling; row 2 (`/audit`) records the commands. |
| Frontend build | Vite + npm, as the kit ships | Needed once (`npm run build`) so pages and feature tests can render the layout. |
| Hosting | Not deployed. The README (Part 3) describes Ubuntu + nginx + PHP FPM 8.4 + Let's Encrypt + ufw | The brief asks only for the write up. |
| Observability | Laravel's default file log | A local demo app; the audit table is the only record the brief asks for. |

## Conventions the build follows

**Folder layout (Assumed).** Only these additions to the kit's default tree:

| Path | Holds |
|---|---|
| `app/Models/Miner.php`, `app/Models/AuditLog.php` | Models, each with an explicit `$fillable`; never `$guarded = []`. |
| `app/Http/Controllers/MinerController.php` | `index`, `store`, `updatePool`. |
| `app/Http/Controllers/AvatarController.php` | `store` (upload) and `show` (serve). |
| `app/Http/Requests/StoreMinerRequest.php`, `UpdateMinerPoolRequest.php`, `UpdateAvatarRequest.php` | All validation. Controllers use only `$request->validated()`. |
| `app/Rules/StratumUrl.php` | One rule shared by create and pool change: scheme must be `stratum+tcp://` or `stratum+ssl://`, a host is required. |
| `app/Policies/MinerPolicy.php` | `update` returns `$user->id === $miner->user_id`. Auto discovered. |
| `app/Services/AvatarProcessor.php` | The only service: decode, redraw as JPEG, store under a random name, delete the old file. |
| `resources/views/miners/*.blade.php` | Plain Blade pages inside the kit layout, forms with `@csrf`. |
| `tests/Feature/*` | Per slice: `Auth/RegistrationTest.php`, `Auth/AuthenticationTest.php`, `Auth/TwoFactorAuthenticationTest.php` (spec 0002), `MinerTest.php` (spec 0003), `AvatarUploadTest.php` and `AvatarDiskTest.php` (spec 0004). |

No repositories, no actions folder, no DTOs, no events. Pool change logic stays in the controller inside one `DB::transaction`, since it is three lines.

**Another user's miner gets 403, through the policy (Assumed).** Why: a policy makes ownership an explicit, named rule (checked in `UpdateMinerPoolRequest::authorize()`, which runs before validation) that the Part 2 fix can show in one line, and with sequential ids a 404 would hide nothing real. The miner list itself is always read through `$request->user()->miners()`, so other users' miners are never shown.

**Rate limits (Assumed).**

| Limiter | Limit | Key | Defined in |
|---|---|---|---|
| `pool-updates` on `PATCH /miners/{miner}/pool` | 10 per minute | user id | `AppServiceProvider::boot()` via `RateLimiter::for()`, applied as `throttle:pool-updates` |
| `login` | 5 per minute | email plus IP | the kit's Fortify setup; its throttle response now also fires `Lockout` for the security log |
| `two-factor` | 5 per minute | the pending login session id | the kit's Fortify setup; its throttle response now also fires `Lockout` for the security log |

Added after the build: `avatar-uploads` on `POST /settings/avatar`, 10 per minute per user, defined beside `pool-updates`. Nothing else is rate limited by the app.

**Audit log is insert only (Assumed).** `AuditLog` has no `updated_at`, and its `booted()` hook throws on `updating` and `deleting`. A row is written in the same transaction as the pool change, with user, old value, new value, `$request->ip()` and the created time. Columns are settled in spec 0003 (scope row 3 has no spec of its own).

**Avatars (Assumed).** Validation: `required`, `File::image()` limited to `jpg,jpeg,png,webp` (content sniffed, SVG excluded), max 2 MB, max 4000 by 4000 pixels. Then `AvatarProcessor` decodes with GD, scales down to fit 512 by 512, encodes JPEG at quality 85, and stores it as `avatars/<uuid7>.jpg`; a file GD cannot decode is a 422. `users.avatar_path` keeps only that path (its migration is owned by spec 0004). `GET /settings/avatar` (`auth` only, own avatar) streams it with `Content-Type: image/jpeg` and `X-Content-Type-Options: nosniff`. The client file name is never used.

**Mass assignment.** Miners are created through `$request->user()->miners()->create($request->validated())`, so the owner never comes from input; the pool change updates `pool_url` only.

## Consequences

**Positive**:
- Auth and 2FA cost almost no build time and are a library the reviewer already trusts.
- Each security rule the brief grades sits in one obvious file (policy, form request, rule, limiter, service), which also makes the Part 2 write up easy to match.
- SQLite and no queue or cache server means the reviewer runs it with `composer install`, `npm run build`, `php artisan migrate`.

**Negative / tradeoffs**:
- Two UI styles live side by side: the kit's Livewire pages and your plain Blade miner pages. Acceptable for a backend focused task, but it looks less uniform.
- Livewire, Flux and Vite add a Node build step just to render the layout; feature tests fail with a missing Vite manifest until you run `npm run build` once.
- SQLite differs from a production database (looser types, single writer). Fine here, but the README should say production would use MySQL or Postgres.
- `$request->ip()` is only correct behind a proxy once trusted proxies are configured; note this in the Part 3 README.
- GD needs the PHP `gd` extension; Homebrew `php@8.4` has it; on the server it is the `php8.4-gd` package (spec 0005).

**Neutral**:
- The intervention/image v4 API differs from v3 (`ImageManager::usingDriver(Driver::class)->decode(...)`, `encodeUsingFormat(Format::JPEG, quality: 85)` per `docs/brief/research.md`); check the exact calls against the installed version when you build.
- Password reset stays as the kit ships it; mail goes to the log driver. No email verification: `User` does not implement `MustVerifyEmail`, and every app route uses `auth` only, never `verified` (spec 0002).

## Assumed decisions (made for you, please review)

You were unavailable, so each of these was decided from the brief and research notes:

1. **Mode**: ARCHITECTURE (stack) decision, greenfield, decision only (no build plan; `/develop` derives the scaffold steps).
2. **Shape**: directory spec, because it is the foundation every later spec builds on.
3. **Plain controllers, not Livewire components, for miners and avatars**, so the brief's "rate limit the endpoint" maps to a real route and tests are plain HTTP tests.
4. **403 via policy** for another user's miner (reason above).
5. **Rate limits**: 10 per minute per user on pool changes; Fortify defaults for login and 2FA.
6. **Folder layout**: exactly the table above; one service only.
7. **Avatar limits**: 2 MB, 4000 by 4000 max in, 512 by 512 JPEG out, UUIDv7 name.
8. **Laravel's own auth in the kit, not WorkOS.**
9. **No extra packages** beyond the kit and intervention/image (no Larastan, no activity log, no Redis).
10. **References**: none, keep it clean (matches the scope's choice).
11. **Agent Skill and MCP discovery**: not run (you could not be asked); left as a follow up.
12. **Cross check**: not run (you could not be asked); recommended `Another model` at the Beta tier.

## Follow-up

- [x] Linked on scope row 1.
- [x] Assumed decisions accepted; scope row 1's decision box is ticked.
- [ ] Run the cross check (`Another model` recommended for a Beta foundation spec) before building.
- [x] Laravel Boost's security guidelines were added as the `laravel-security` skill.
- [x] `laravel-security` conventions are in root `AGENTS.md` `## Rules`.
- [x] Data model (scope row 3) is split across specs, no separate data model spec: `users` 2FA columns in 0002 (kit migration), `miners` and `audit_logs` in 0003, `users.avatar_path` in 0004.

## Rationale

Reasoning and options: see [rationale.md](rationale.md).
