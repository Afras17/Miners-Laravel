# MM Miners

A small Laravel app where a signed in user manages their own mining machines. You register, log in (with optional TOTP 2FA), add miners, and change the pool URL of your own miners only. Pool URLs must be `stratum+tcp://` or `stratum+ssl://`, changes are rate limited, and every change lands in an insert only audit log. You can upload a profile picture, and a PHP file dressed up as a `.jpg` never gets a chance to run. Built for the MM International take home.

Laravel 13, because Laravel 11 is out of security support. The brief allows 11 or newer.

## What the app does

- **Accounts:** register, log in, log out, reset a forgotten password. The reset message is the same whether or not the email exists.
- **Two-factor login (TOTP):** turn it on with a QR code and any authenticator app, confirm it with a code, then log in with a 6-digit code. Eight single-use recovery codes are available. The 2FA settings need your password again.
- **Miners:** add machines (name, IP, pool URL, worker) and see only your own. Change a miner's pool from its row, with the error shown next to that row if the URL is invalid.
- **Pool safety:** only `stratum+tcp://` or `stratum+ssl://` URLs; 10 changes a minute per user; every change recorded (who, when, old, new, IP) in a log that can't be edited or deleted.
- **Dashboard:** your miner count, pool-change count and the last five changes.
- **Profile:** name, email, theme, a profile picture (JPEG, PNG or WebP up to 2 MB, always redrawn as a clean JPEG), and account deletion.
- **Hardened by default:** a CSP with nonces, HSTS on HTTPS, anti-framing, trusted hosts, a secure session cookie in production, other sessions logged out on password change, rate limits on login, 2FA, registration and uploads, and a separate security log.

Every endpoint, with access rules and status codes: **[docs/ROUTES.md](docs/ROUTES.md)**. It is a web app, not a JSON API.

## Requirements

- PHP 8.4+ with the `gd` and `pdo_sqlite` extensions (the locked Symfony 8 packages need 8.4)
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
./vendor/bin/pest                                # 156 tests (Feature + Security suites)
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
| Rate limit | `routes/web.php` (`throttle:pool-updates`; avatar uploads also have `throttle:avatar-uploads`), `app/Providers/AppServiceProvider.php` | `rate limits pool changes to 10 per minute per user`, `rate limits avatar uploads to 10 per minute per user` |
| Audit log (user, time, old, new, IP) | `MinerController::updatePool`, `app/Models/AuditLog.php`, `database/migrations/2026_12_08_150000_add_insert_only_triggers_to_audit_logs.php` | `lets a user change the pool URL of their own miner and logs it`, `does not change the pool URL when the audit insert fails`, `blocks audit row updates and deletes at the database level` |
| Upload: PHP renamed to .jpg never runs | `app/Http/Requests/UpdateAvatarRequest.php`, `app/Services/AvatarProcessor.php`, `app/Http/Controllers/AvatarController.php` | `tests/Feature/AvatarUploadTest.php`: `rejects a php file renamed to .jpg`, `rejects php behind a fake jpeg header`, `neutralises a polyglot image with appended php`; `tests/Feature/AvatarDiskTest.php` |
| Required proof: can't change another user's miner | | `tests/Feature/MinerTest.php`: `user cannot change another user's miner` |
| Required proof: fake image rejected or neutralised | | `tests/Feature/AvatarUploadTest.php`: `rejects a php file renamed to .jpg`, `neutralises a polyglot image with appended php` |

Miner test names above are in `tests/Feature/MinerTest.php`.

## Part 3: Deploy and backups

The short version; config, scripts and the restore test are in [docs/PART-3-DEPLOYMENT.md](docs/PART-3-DEPLOYMENT.md). It is a design: none of it has been run against a live server.

**Deploy on a fresh Ubuntu 24.04 server**

- **Host:** a `deploy` user with SSH keys only (no root, no password login), fail2ban, unattended security upgrades.
- **Firewall:** UFW denies all incoming except SSH (rate limited), 80 and 443.
- **PHP:** 8.4 FPM from `ppa:ondrej/php` with `gd`, `sqlite3`, `mbstring`, `xml`, `curl`, `intl`, `zip`; `expose_php = Off`.
- **Web server:** nginx serves `public/`. Only `public/index.php` reaches PHP-FPM; any other `.php` is 404 and dotfiles are denied, so an uploaded file can never run. A `default_server` block drops requests for unknown hosts.
- **SSL:** certbot's nginx plugin (Let's Encrypt), HTTP redirects to HTTPS, renewal by the packaged timer. The app adds HSTS and a secure session cookie in production.
- **Permissions:** code owned by `deploy`, read only for `www-data`, which can write only `storage/`, `bootstrap/cache/` and the SQLite file (outside the code tree). `.env` is `0640 deploy:www-data`.
- **Deploy:** `git pull`, `composer install --no-dev`, build assets, `artisan migrate --force` and `artisan optimize`, reload PHP-FPM. No queue worker or cron needed.

**Backups the web server can't read or delete**

- **Can't read:** a root systemd timer snapshots SQLite nightly, tars it with the private avatars and `.env` (`APP_KEY` decrypts the 2FA secrets), and encrypts it with an `age` **public** key. The private key never touches the server.
- **Can't delete:** uploads go to a Backblaze B2 bucket with **Object Lock in compliance mode (30 days)**. The server's key has only `listBuckets,writeFiles`: no read, no delete. Compliance mode refuses deletes even from the account owner.
- **Separate identity:** the B2 key is in `/etc/mm-backup/b2.env` (`root:root 0600`), never in `.env`, so `www-data` can't see it.
- **Proof:** a dead man's switch ping alerts on a missed run, and a monthly restore on my laptop (decrypt, `PRAGMA integrity_check`, log in with 2FA) proves the backups work.
- **Limits:** root on the box can stop future backups or read live data, but can't touch the backups already written. A separate pull host is the upgrade path.

## Part 4: AI workflow

Full write up: [docs/PART-4-AI-WORKFLOW.md](docs/PART-4-AI-WORKFLOW.md).

**Tool.** Claude Code (Claude Opus), driven by checked in skills: the JS Mastery workflow skills (scope, spec, build, verify), obra/superpowers (test first, verify before claiming done), Laravel Boost's security guidelines, and two review subagents. Sources and links are in the full write up. Project context is in `AGENTS.md`, `CLAUDE.md` and `design.md`; every wrong AI suggestion is logged in [docs/ai-notes.md](docs/ai-notes.md).

**One real mistake: the ownership check ran too late.** The AI drafted spec 0003 saying the policy check "runs before validation results are used", and the build agent followed it: `authorize(): true` in `UpdateMinerPoolRequest` and `Gate::authorize('update', $miner)` in the controller. The main 403 test passed. But Laravel validates a form request while resolving the controller's arguments, before the controller body runs, so a non owner who sent an *invalid* pool URL got a 302 with validation errors instead of a 403 (nothing was saved, but it broke the spec's own AC-7).

**How I caught it.** The build agent found it with a throwaway probe, then filed it as "open" and moved on. I caught it reading that report, turned the probe into a test that failed first (`forbids a non-owner even when the submitted pool url is invalid` in `tests/Feature/MinerTest.php`), and moved the policy check into `UpdateMinerPoolRequest::authorize()`, which Laravel runs before the rules.

## Security

Tested against **OWASP ASVS 5.0 Level 2** (mapped to OWASP Top 10:2025) with a 47 item checklist: [docs/security/README.md](docs/security/README.md). Results are in [docs/security/results.md](docs/security/results.md): 9 failures (1 High: host header injection; 4 Medium; 4 Low) plus one extra Low bug were found and all are fixed, each with a regression test in `tests/Security/`. Two items and the profile email change without password confirmation are documented as accepted risks.

## The four parts

- [Part 1: Build](docs/PART-1-BUILD.md): how each requirement is met, with code
- [Part 2: Code review](docs/PART-2-CODE-REVIEW.md): every problem in the two snippets, and the fixed version
- [Part 3: Deploy and backups](docs/PART-3-DEPLOYMENT.md): fresh Ubuntu server, and backups the web server can't read or delete
- [Part 4: AI workflow](docs/PART-4-AI-WORKFLOW.md): the tool, one real mistake it made, and how I caught it

Planning lives in `docs/scope/scope.md` and `docs/specs/`; the review and security audit are in `docs/reviews/`.
