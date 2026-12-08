# MM Miners

## Stack

- **Language / Runtime**: PHP 8.4 (local and production). 8.6 prints framework deprecations, see `docs/ai-notes.md` item 2.
- **Framework**: Laravel 13, Livewire starter kit (Livewire 4, Flux, Fortify TOTP 2FA)
- **Key dependencies**: laravel/fortify, intervention/image v4 (GD), Pest 4, Pint, Larastan (level 7)
- **Data**: SQLite (`database/database.sqlite`, in memory for tests), private `local` disk for avatars
- **Package manager**: composer, plus npm for the Vite build

## Build approach

**Tracer Bullet**: prove one real thread through every layer first, then thicken it one strand at a time.

## Commands

```bash
export PATH=/opt/homebrew/opt/php@8.4/bin:$PATH   # run first, every shell
composer setup                                    # install, .env, key, migrate, npm build
php artisan migrate                               # fresh: migrate:fresh
composer dev                                      # dev server
./vendor/bin/pest                                 # tests (filter: --filter=MinerTest)
./vendor/bin/pint                                 # format (check only: --test)
./vendor/bin/phpstan analyse --memory-limit=1G    # types; default 128M crashes
npm run build                                     # needed once, or tests fail on a missing Vite manifest
```

## Specs

Stored in `docs/specs/`. Format: `docs/specs/NNNN-title.md` (or a `NNNN-title/` folder). Scope lives in `docs/scope/scope.md`.

## Workflow

1. Spec first: build only what an approved spec in `docs/specs/` says.
2. Failing Pest feature test for the slice's Done when line, before any code.
3. Code until green, then `pint` and `phpstan`.
4. `/check verify`, then `/test` (Beta tier).
5. Every time an AI suggestion turns out wrong, append it to `docs/ai-notes.md` (what it said, what was true, how you caught it).

## Rules

- Plain Laravel, folder layout exactly as spec 0001: controllers, form requests, `app/Rules/StratumUrl.php`, `MinerPolicy`, one service (`AvatarProcessor`). No repositories, actions, DTOs, or events.
- Kit pages stay Livewire; miners and avatars are plain controllers with Blade views and plain HTTP tests.
- Controllers read input only through `$request->validated()`; all validation lives in form requests.
- Every model has an explicit `$fillable`; never `$guarded = []`. `user_id` is never fillable; set the owner through `$request->user()->miners()`.
- Ownership through the policy, checked in the form request's `authorize()` (runs before validation): another user's miner gets 403. Lists read only `$request->user()->miners()`.
- Pool changes: `throttle:pool-updates` (10 a minute per user), one `audit_logs` row in the same `DB::transaction`. Audit logs are insert only: no updates, no deletes, no foreign keys.
- Avatars: content sniffed image rules, 2 MB, redrawn as JPEG by `AvatarProcessor`, random UUIDv7 name on the private disk, served with `nosniff`. Never use the client file name, never write to `public/`.
- App routes use `auth` only, never `verified`. Never hand roll auth or 2FA; keep Fortify's limits.
- Bound queries only, `{{ }}` output only, `@csrf` on every form. Secrets stay in `.env`, read through `config()`.
- Every security boundary gets a test: cross user access, bad input, escaping.

## Agent skills

- [laravel-security](.claude/skills/laravel-security/): `laravel/boost`, mass assignment, authorization, uploads, rate limits, security tests

## Git

- integration: off (you own branching, commits, and pushes)

## Context files

<!-- Nested AGENTS.md files are listed here as they are created -->

_Drafted by /audit from the repo, worth a quick human pass. Edit freely: once a line stops matching this draft, later runs treat it as curated and will flag rather than overwrite it._
