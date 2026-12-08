# 0002. Sign up, log in, and TOTP 2FA from the starter kit's Fortify setup

**Date**: 2026-12-08
**Status**: Accepted
**Scope**: row 4, Sign up, log in, and TOTP 2FA ([scope](../scope/scope.md))

## Summary

You get sign up, log in and TOTP two factor auth (a six digit code from an authenticator app) from the Livewire starter kit, which runs on Laravel Fortify (Laravel's own auth backend). You keep the kit's setup, make sure 2FA needs a confirmed code before it switches on, and keep the kit's limits of 5 tries a minute on login and on the 2FA code screen. You write the Pest tests below first, then make them pass; almost no new app code is needed. You were not available, so every choice here is marked **Assumed** for you to confirm or change.

## Context

The brief (Part 1, item 1) asks that users can register and log in, plus TOTP 2FA or a README note on how you would add it. Scope row 4 is the walking skeleton: a real user reaches a real, protected page, and every later slice (miners, avatar) sits behind that login. It is graded on correctness and security, inside a three to four hour budget.

Spec 0001 already fixed the stack: Laravel 13, PHP 8.4 locally and in production (spec 0005), the official Livewire starter kit with Fortify configured as `Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])`, SQLite, and Pest. It also recorded Fortify's default limits for login and the 2FA challenge. What is left is how this feature uses that: whether 2FA is optional or forced, what has to be proven by tests, and which kit defaults to keep untouched.

The forces: the secret behind a TOTP code must never leak (it lets anyone mint codes forever), a lost phone must not lock the user out, a stolen password alone must not get past 2FA, and the code screen must not be brute forced (a six digit code has only a million values). Without a decision, the build either rewrites auth the kit already ships, or skips the tests that prove the 2FA flow really holds.

There is no code yet (0 source files). This feature depends on scope row 1 (the scaffold from spec 0001) being in place.

## Requirements

**User stories**:
- As a visitor, I want to create an account and log in, so that I can manage my own miners.
- As a user, I want to turn on 2FA with my authenticator app and get recovery codes, so that a stolen password is not enough to get into my account.
- As a user with 2FA on, I want to enter a code (or a recovery code if I lost my phone) after my password, so that only I can finish logging in.

**Acceptance criteria**:
- **AC-1**: A visitor can register with name, email and password (confirmed), is logged in afterwards, and lands on the dashboard.
- **AC-2**: A registered user without 2FA can log in with the right email and password; a wrong password does not log them in and shows a validation error; a logged in user can log out.
- **AC-3**: A guest who requests a protected page (the dashboard, and every later app page) is redirected to the login page.
- **AC-4**: A logged in user can start 2FA setup only after confirming their password; starting setup stores a secret and 8 recovery codes but leaves 2FA off (`two_factor_confirmed_at` is null) until they confirm.
- **AC-5**: Confirming setup with a valid current TOTP code turns 2FA on (`two_factor_confirmed_at` is set); an invalid code is rejected and 2FA stays off.
- **AC-6**: A user with confirmed 2FA who submits the right password is not logged in yet; they are sent to `/two-factor-challenge` and only a valid TOTP code there logs them in.
- **AC-7**: An invalid code at the challenge does not log the user in.
- **AC-8**: A valid recovery code at the challenge logs the user in once; that code is then replaced and cannot be used again.
- **AC-9**: Login is limited to 5 attempts per minute per email plus IP; the 6th attempt gets HTTP 429.
- **AC-10**: The 2FA challenge is limited to 5 attempts per minute per pending login; the 6th attempt gets HTTP 429.
- **AC-11**: The 2FA secret and recovery codes are stored encrypted (never the plain value in the database) and never appear when a user is turned into an array or JSON.

## Options considered

### Option 1: Keep the kit's Fortify 2FA as shipped, opt in per user

Each user turns 2FA on from the kit's settings page. Fortify handles the secret, QR code, confirmation, recovery codes, challenge and limits. You add tests and check the config.

**Pros**:
- Close to zero new code; every part is a library the reviewer already trusts.
- Matches the brief exactly ("add 2FA"), nothing extra.

**Cons**:
- A user who never turns 2FA on is protected by a password only.

### Option 2: Kit's Fortify 2FA, forced for every user

Same as Option 1, plus a middleware that sends any user without confirmed 2FA to the setup page before any app page.

**Pros**:
- Every account that can change a pool URL has a second factor.

**Cons**:
- One more middleware, one more redirect loop to test, and the miner and avatar tests must set up 2FA for every user they create.
- Goes beyond what the brief asks.

### Option 3: Write TOTP yourself with a TOTP library

Use `pragmarx/google2fa` directly: your own secret column, QR page, verification and recovery codes.

**Pros**:
- Every line is yours to show the reviewer.

**Cons**:
- Rebuilds what the kit already ships, eats most of the time budget, and adds the exact risks (secret storage, replay, recovery code reuse) that a proven library already handles.

## Decision

**Chosen option**: Option 1: Keep the kit's Fortify 2FA as shipped, opt in per user.

You rely on the starter kit's Fortify setup for registration, login, logout and TOTP 2FA, confirm its config matches this spec, and prove each acceptance criterion with Pest feature tests written before any change.

**Implementation skills**: `laravel-security` (`laravel/boost`, `.claude/skills/laravel-security/`)

## Rationale

The time budget and the "never roll your own auth" rule decide it. Option 3 spends the budget rebuilding the riskiest part of the app. Between Options 1 and 2, the brief asks only to add 2FA, and the scope's simplicity rule says build only what it asks; forcing 2FA would also make every later miner and avatar test set up 2FA first, which slows the slices that carry most of the grading weight. Opt in 2FA with confirmation, recovery codes and rate limits is the standard, defensible shape. Option 2 is the runner up and is a one middleware change later if you want it.

Confirmation (`confirm => true`) matters because without it 2FA would switch on before the user proves their app holds the secret, and a typo would lock them out. Password confirmation (`confirmPassword => true`) stops someone at an unlocked, logged in browser from replacing the user's 2FA secret. Both are already in spec 0001's Fortify config; this spec makes them tested facts.

The limits follow the `laravel-security` rule: login keyed by email plus IP (so one shared network is not locked out as a whole, and one account is not locked out from everywhere), and the challenge keyed by the pending login in the session, so a password thief cannot cycle codes. Five a minute makes guessing a six digit code hopeless.

## Feature design

**Data model sketch**:

No new table and no new migration in this feature. The kit's users migration already carries these columns (spec 0001; full users table owned by the data model, scope row 3):

| Table | Column | Type | Null | Notes |
|---|---|---|---|---|
| users | id | integer, PK | no | |
| users | name | string | no | |
| users | email | string, unique | no | |
| users | password | string | no | bcrypt hash via the `hashed` cast |
| users | two_factor_secret | text | yes | Fortify encrypts it with `APP_KEY` |
| users | two_factor_recovery_codes | text | yes | encrypted JSON list of 8 codes |
| users | two_factor_confirmed_at | timestamp | yes | null means 2FA is off |
| users | remember_token | string | yes | |

Sessions live in the `sessions` table (database driver, spec 0001). Rate limiter counters live in the cache (database store; array store in tests).

**State transitions** (a user's 2FA):

`off` (secret null) → `pending` (secret and codes set, `two_factor_confirmed_at` null, via enable after password confirm) → `on` (`two_factor_confirmed_at` set, via a valid code) → `off` (disable clears all three columns). A login challenge is required only in state `on`.

**API surface** (all routes from Fortify and the kit; none written by you):

| Endpoint | Method | Key inputs | Key outputs | Auth | Key errors |
|---|---|---|---|---|---|
| `/register` | POST | name:string (req), email:string (req), password:string (req), password_confirmation:string (req) | redirect to dashboard, logged in | guest | 422 taken email or weak password |
| `/login` | POST | email:string (req), password:string (req), remember:bool (opt) | redirect to dashboard, or to `/two-factor-challenge` if 2FA on | guest, `throttle:login` | 422 bad credentials, 429 too many |
| `/two-factor-challenge` | POST | code:string (one of), recovery_code:string (one of) | redirect to dashboard, logged in | guest with pending `login.id` in session, `throttle:two-factor` | 422 invalid code, 429 too many |
| `/logout` | POST | none | redirect to `/` | authenticated | none |
| `/user/confirm-password` | POST | password:string (req) | sets `auth.password_confirmed_at` in session | authenticated | 422 wrong password |
| `/user/two-factor-authentication` | POST | none | secret and recovery codes stored, state `pending` | authenticated, `password.confirm` | redirect to confirm password if not recent |
| `/user/confirmed-two-factor-authentication` | POST | code:string (req) | state `on` | authenticated, `password.confirm` | 422 invalid code |
| `/user/two-factor-authentication` | DELETE | none | state `off` | authenticated, `password.confirm` | none |
| `/user/two-factor-qr-code`, `/user/two-factor-recovery-codes` | GET | none | QR SVG, list of codes | authenticated, `password.confirm` | none |
| `/dashboard` (`settings/two-factor` page too) | GET | none | page | authenticated | redirect to `/login` for guests |

The kit's Livewire settings page calls the same Fortify actions; the tests hit the HTTP routes above directly so they read as plain proofs.

**Value sourcing**:

| Action | Value produced / displayed | Source |
|---|---|---|
| Register | password hash | input `password`, hashed by the `hashed` cast |
| Enable 2FA | TOTP secret | generated by Fortify (`pragmarx/google2fa`), stored encrypted in `two_factor_secret` |
| Enable 2FA | 8 recovery codes | generated by Fortify, stored encrypted in `two_factor_recovery_codes` |
| Enable 2FA | QR code issuer label | `config('app.name')` from `APP_NAME` |
| Confirm 2FA | confirmed time | server clock, `two_factor_confirmed_at` |
| Login | which user is pending 2FA | session `login.id` and `login.remember`, set by Fortify after the password check |
| Challenge | expected code | derived from decrypted `two_factor_secret` and the server clock (30 second steps) |
| Login limiter | limiter key | input `email` lowercased plus `$request->ip()` |
| Challenge limiter | limiter key | session `login.id` |
| Tests | a valid current code | `app(Google2FA::class)->getCurrentOtp(<decrypted secret>)`, decrypted the same way Fortify does (check the installed version: `Fortify::currentEncrypter()` or `decrypt()`) |

**Key invariants**:
- 2FA counts as on only when `two_factor_confirmed_at` is not null.
- With 2FA on, no session is authenticated until a valid code or an unused recovery code is accepted.
- A recovery code works once; Fortify replaces it after use.
- The secret and recovery codes are only ever stored encrypted and are in `User::$hidden`.
- Changing 2FA state needs a password confirmation from the last few minutes (Fortify's `password_timeout`, default 3 hours; kept as shipped).

**Security model**:
- One role (user). A user reads and changes only their own 2FA settings; all 2FA routes act on `$request->user()`, never an id from input.
- Guests reach only register, login, challenge and password reset pages; everything else is behind `auth`.
- Secrets are encrypted with `APP_KEY`; rotating or losing `APP_KEY` breaks every user's 2FA (note in the Part 3 README).
- Forms carry `@csrf` (kit default). No compliance scope (no payments or regulated data).

**Configuration required**:
- None new. Existing `APP_KEY` encrypts the 2FA secret; existing `APP_NAME` labels the QR code.

**Tests to write first** (Pest, written failing before any change; the kit already ships similar tests, so keep or adjust them to match these names and assertions):

`tests/Feature/Auth/RegistrationTest.php`
1. `it('registers a new user and logs them in')`: POST `/register` with valid data; assert redirect to `route('dashboard')`, `assertAuthenticated()`, user row exists. AC-1
2. `it('rejects registration with an email that is already taken')`: assert session error on `email`, `assertGuest()`. AC-1

`tests/Feature/Auth/AuthenticationTest.php`
3. `it('logs in a user without 2FA')`: POST `/login`; redirect to dashboard, `assertAuthenticatedAs($user)`. AC-2
4. `it('does not log in with a wrong password')`: session error on `email`, `assertGuest()`. AC-2
5. `it('logs a user out')`: POST `/logout`; `assertGuest()`. AC-2
6. `it('redirects guests away from protected pages')`: GET `/dashboard` and `/settings/two-factor` as a guest; `assertRedirect(route('login'))`. AC-3
7. `it('rate limits login after 5 attempts')`: 5 wrong password POSTs, then a 6th; assert status 429. AC-9

`tests/Feature/Auth/TwoFactorAuthenticationTest.php`
8. `it('requires a recent password confirmation to enable 2FA')`: POST `/user/two-factor-authentication` without `auth.password_confirmed_at`; assert redirect to the confirm password route and `two_factor_secret` still null. AC-4
9. `it('enables 2FA as pending until a code is confirmed')`: with `withSession(['auth.password_confirmed_at' => time()])`, POST enable; assert secret and recovery codes set, `two_factor_confirmed_at` null, and a password login now goes straight to the dashboard (no challenge). AC-4
10. `it('turns 2FA on with a valid code')`: POST `/user/confirmed-two-factor-authentication` with the current code; `two_factor_confirmed_at` not null. AC-5
11. `it('keeps 2FA off with an invalid code')`: POST with `000000`; session error on `code`, `two_factor_confirmed_at` null. AC-5
12. `it('sends a user with 2FA on to the challenge instead of logging them in')`: POST `/login`; `assertRedirect('/two-factor-challenge')`, `assertGuest()`. AC-6
13. `it('logs in with a valid TOTP code at the challenge')`: POST `/login`, then POST `/two-factor-challenge` with the current code; `assertAuthenticatedAs($user)`. AC-6
14. `it('rejects an invalid TOTP code at the challenge')`: POST `/login`, then challenge with a wrong code; `assertGuest()`. AC-7
15. `it('logs in once with a recovery code and then refuses it')`: login plus challenge with `recovery_code`; authenticated, code no longer in `$user->fresh()->recoveryCodes()`; log out, login again, same code; `assertGuest()`. AC-8
16. `it('rate limits the 2FA challenge after 5 attempts')`: POST `/login`, then 5 wrong codes, then a 6th; assert status 429. AC-10
17. `it('stores 2FA secrets encrypted and hides them')`: raw `DB::table('users')` value of `two_factor_secret` differs from the decrypted secret; `$user->toArray()` has no `two_factor_secret` or `two_factor_recovery_codes` key. AC-11

Shared helper (in `tests/Pest.php`): `userWithConfirmedTwoFactor()` that creates a user, enables and confirms 2FA through Fortify's actions, and returns the user; and `currentOtp(User $user)` that returns the current code. Tests reset the limiter between cases (array cache, fresh per test).

**Critical test scenarios**:
- Happy path: register, log in, enable and confirm 2FA, log in again through the challenge (tests 1, 3, 9, 10, 13), verifies **AC-1**, **AC-2**, **AC-4**, **AC-5**, **AC-6**
- Failure case: a stolen password without the code, a wrong code, a reused recovery code, and brute force on both screens all fail (tests 12, 14, 15, 7, 16), verifies **AC-6**, **AC-7**, **AC-8**, **AC-9**, **AC-10**
- Auth/permission: a guest gets redirected to login from any protected page; enabling 2FA without a recent password is refused (tests 6, 8), verifies **AC-3**, **AC-4**

## Build plan

Tracer Bullet: this slice is the thread itself (a real user through a real login to a real protected page), so you prove that end to end first, then thicken it with 2FA and limits. Each step writes its failing tests first.

1. Write tests 1 to 6 (register, login, logout, guest redirect) and run them against the scaffold from scope row 1; fix anything red, satisfies **AC-1**, **AC-2**, **AC-3**
2. Check `config/fortify.php` features: `registration()`, `resetPasswords()`, and `twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])`; leave `emailVerification` off for login (the `User` model does not implement `MustVerifyEmail`), satisfies **AC-1**, **AC-4**
3. Check `App\Models\User` uses `TwoFactorAuthenticatable`, has `two_factor_secret` and `two_factor_recovery_codes` in `$hidden`, and keeps an explicit `$fillable` of name, email, password, satisfies **AC-11**
4. Add the two test helpers to `tests/Pest.php`, then write tests 8 to 15 and 17; make them pass (no app change expected beyond steps 2 and 3), satisfies **AC-4**, **AC-5**, **AC-6**, **AC-7**, **AC-8**, **AC-11**
5. Check `FortifyServiceProvider::boot()` defines `login` (5 per minute by lowercased email plus IP) and `two-factor` (5 per minute by session `login.id`), and `config/fortify.php` `limiters` names both; write tests 7 and 16 and make them pass, satisfies **AC-9**, **AC-10**
6. Make sure the dashboard and settings routes sit in the `auth` middleware group so every later slice's routes can join that group; app routes use `auth` only, never `verified` (drop the kit's `verified` from the dashboard route; it is a no op without `MustVerifyEmail`), satisfies **AC-3**
7. Run the whole suite and Pint; all green, satisfies **AC-1** to **AC-11**

## Consequences

**Positive**:
- Auth and 2FA cost little build time and sit on a library the reviewer trusts.
- Seventeen named tests make each security property of login a checked fact, not a claim.
- Later slices get a ready `auth` group to put their routes in.

**Negative / tradeoffs**:
- 2FA is opt in, so an account that never turns it on is password only.
- The kit's Livewire settings page and Fortify's HTTP routes are two ways into the same actions; tests cover the HTTP routes, so a broken Livewire page could slip past them (a manual click through before submitting catches it).
- Losing or rotating `APP_KEY` makes every stored 2FA secret unreadable.
- `$request->ip()` in the login limiter key is only right behind a proxy once trusted proxies are set (spec 0001 already notes this).

**Neutral**:
- Password reset stays as the kit ships it, with mail on the log driver. Email verification was removed after the build (the kit did ship it, and it blocked `/settings/security`; see `docs/ai-notes.md` item 7 and `tests/Feature/NoEmailVerificationTest.php`).
- Fortify's internal names (`Fortify::currentEncrypter()`, `replaceRecoveryCode()`, route names) can shift between versions; check them against the installed version when writing the tests.

## Follow-up

- [x] Assumed decisions accepted.
- [ ] Run the cross check (`Another model` recommended at the Beta tier) before building.
- [x] Linked on scope row 4.
- [x] Scope row 4's decision box is ticked.
- [x] Part 3: the encrypted backup includes `.env`, because `APP_KEY` decrypts every 2FA secret.

## Assumed decisions (made for you, please review)

1. **Opt in 2FA**, not forced for every user (runner up: force it with one middleware).
2. **Keep Fortify's defaults**: 5 per minute on login (email plus IP) and on the challenge (pending login); 8 recovery codes; password confirm timeout as shipped.
3. **No email verification gate**: every app route (this spec, 0003, 0004) uses `auth` only, never `verified`.
4. **Tests hit Fortify's HTTP routes**, not the Livewire component, so they read as plain HTTP proofs (matches spec 0001).
5. **No new migration**; 2FA columns come from the kit.
6. **Shape**: one file spec; **References**: none.
7. **Tool discovery and cross check**: not run (you could not be asked).
