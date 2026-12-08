# MM Miners

A small Laravel app where a signed in user manages their own mining machines. You register, log in (with optional TOTP 2FA), add miners, and change the pool URL of your own miners only. Pool URLs must be `stratum+tcp://` or `stratum+ssl://`, changes are rate limited, and every change lands in an insert only audit log. You can upload a profile picture, and a PHP file dressed up as a `.jpg` never gets a chance to run. Built for the MM International take home.

Laravel 13, because Laravel 11 is out of security support. The brief allows 11 or newer.

## Requirements

- PHP 8.3+ with the `gd` and `pdo_sqlite` extensions (I developed on 8.4)
- Composer
- Node 20+

## Quick start

```bash
composer setup
composer dev        # or: php artisan serve
```

Or step by step:

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm install && npm run build
composer dev        # or: php artisan serve
```

Then open the app, register, and go to **Miners**. 2FA is under **Settings → Security**.

**Database.** SQLite by default (`database/database.sqlite`; tests run in memory). MySQL or MariaDB work by setting `DB_CONNECTION` (and `DB_URL` or the `DB_*` values) in `.env`. Postgres needs one extra step: the migration that makes `audit_logs` insert only has triggers for SQLite and MySQL/MariaDB only, and stops with a clear error on any other driver until you add a Postgres trigger there.

## Tests and checks

```bash
./vendor/bin/pest                                # 109 tests
./vendor/bin/pint --test                         # code style
./vendor/bin/phpstan analyse --memory-limit=1G   # level 7; the default memory limit crashes
```

Run `npm run build` once first, or the page tests fail on a missing Vite manifest.

## Where to look

| Brief requirement | Code | Tests |
|---|---|---|
| Register and log in | Fortify via the starter kit, `config/fortify.php` | `tests/Feature/Auth/RegistrationTest.php`, `AuthenticationTest.php` |
| TOTP 2FA | `config/fortify.php` (`twoFactorAuthentication`, confirm + password), `routes/settings.php` (`/settings/security`), `app/Providers/FortifyServiceProvider.php` (5/min limit) | `tests/Feature/Auth/TwoFactorAuthenticationTest.php`, `tests/Feature/NoEmailVerificationTest.php` |
| Add a miner | `app/Http/Controllers/MinerController.php` (`store`), `app/Http/Requests/StoreMinerRequest.php`, `app/Models/Miner.php` | `lets a user add a miner they own, ignoring a posted user_id`, `rejects invalid miner input` |
| Own miners only | `app/Policies/MinerPolicy.php`, `app/Http/Requests/UpdateMinerPoolRequest.php` (`authorize()`) | `user cannot change another user's miner`, `forbids a non-owner even when the submitted pool url is invalid`, `lists only the signed in user's miners, escaped` |
| Pool URL validation | `app/Rules/StratumUrl.php` | `rejects pool URLs that are not a real stratum address`, `accepts valid stratum pool URLs` |
| Rate limit | `routes/web.php` (`throttle:pool-updates`), `app/Providers/AppServiceProvider.php` | `rate limits pool changes to 10 per minute per user` |
| Audit log (user, time, old, new, IP) | `MinerController::updatePool`, `app/Models/AuditLog.php`, `database/migrations/2026_12_08_150000_add_insert_only_triggers_to_audit_logs.php` | `lets a user change the pool URL of their own miner and logs it`, `does not change the pool URL when the audit insert fails`, `blocks audit row updates and deletes at the database level` |
| Upload: PHP renamed to .jpg never runs | `app/Http/Requests/UpdateAvatarRequest.php`, `app/Services/AvatarProcessor.php`, `app/Http/Controllers/AvatarController.php` | `tests/Feature/AvatarUploadTest.php`: `rejects a php file renamed to .jpg`, `rejects php behind a fake jpeg header`, `neutralises a polyglot image with appended php`; `tests/Feature/AvatarDiskTest.php` |
| Required proof: can't change another user's miner | | `tests/Feature/MinerTest.php`: `user cannot change another user's miner` |
| Required proof: fake image rejected or neutralised | | `tests/Feature/AvatarUploadTest.php`: `rejects a php file renamed to .jpg`, `neutralises a polyglot image with appended php` |

Miner test names above are in `tests/Feature/MinerTest.php`.

## The four parts

- [Part 1: Build](docs/PART-1-BUILD.md): how each requirement is met, with code
- [Part 2: Code review](docs/PART-2-CODE-REVIEW.md): every problem in the two snippets, and the fixed version
- [Part 3: Deploy and backups](docs/PART-3-DEPLOYMENT.md): fresh Ubuntu server, and backups the web server can't read or delete
- [Part 4: AI workflow](docs/PART-4-AI-WORKFLOW.md): the tool, one real mistake it made, and how I caught it

Planning lives in `docs/scope/scope.md` and `docs/specs/`; the review and security audit are in `docs/reviews/`.
