# Security audit (2026-12-08)

Confirmed findings only; each was reproduced with a throwaway Pest test or tinker probe (removed afterwards). Ranked.

1. **Medium: email verification drift.** `app/Models/User.php:35` implements `MustVerifyEmail` and `config/fortify.php` enables `emailVerification()`, against spec 0002 step 2 / decision 3. Effect: `/settings/security` (`routes/settings.php:11-18`, `verified`) redirects unverified users, so they cannot reach 2FA setup in the UI. Miners and avatar (`routes/web.php:9`, `auth` only) still work for them. With `MAIL_MAILER=log`, no real user can verify. Repro: `User::factory()->unverified()` → GET `/settings/security` redirects to `verification.notice`; GET `/miners` returns 200.
2. **Low: audit log is immutable only through model events.** `app/Models/AuditLog.php:31-32`. Repro: `AuditLog::whereKey($id)->update(['new_value'=>'forged'])` and `->delete()` both succeed. Not reachable over HTTP. Fix: add a DB trigger (`BEFORE UPDATE/DELETE ... RAISE(ABORT)`).
3. **Low: StratumUrl accepts non-canonical values.** `app/Rules/StratumUrl.php:33-51` validates `parse_url`, not the raw string. These pass and are stored as-is: `stratum+tcp://p.com:3333\` (trailing backslash), `:+3333`, `host.:1`, `999.999.999.999:1`, `1:1`. Fix: an anchored regex on the full string.
4. **Low: `POST /miners` has no throttle.** `routes/web.php:13`. 30 creates in a row all succeed.
5. **Low: `SESSION_SECURE_COOKIE` is not set** in `.env.example` or the spec 0005 production env, so the cookie has no `Secure` flag (`config/session.php:172`).

Held: miner IDOR (403), missing id (404), `user_id` mass assignment, extra fields dropped, CSRF, Blade escaping, the avatar attacks (PHP polyglot re-encoded, SVG/GIF rejected, 60000px header bomb rejected, private disk, forced `image/jpeg` + nosniff, old file deleted), and the login, 2FA and pool rate limits.
