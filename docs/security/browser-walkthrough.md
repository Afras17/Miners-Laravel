# Manual browser walkthrough (2026-12-08)

Run by hand in Chrome against `php artisan serve` (local) plus `curl` against a production-mode copy (`APP_ENV=production APP_DEBUG=false`). Test accounts were throwaway local users. TOTP codes came from the stored secret, the same way an authenticator app computes them.

| # | Scenario | Result |
|---|---|---|
| 1 | Register a new account | PASS, lands on the dashboard |
| 2 | Log out, then open `/dashboard` | PASS, redirected to `/login` |
| 3 | Log in with a wrong password | PASS, "These credentials do not match our records." |
| 4 | Open the 2FA settings page after a fresh login | PASS, sent to confirm password first |
| 5 | Enable 2FA: QR code and setup key shown; wrong code | PASS, "code was invalid" |
| 6 | Enable 2FA with the correct code | PASS, enabled; recovery codes offered |
| 7 | Log in with password only, then open `/miners` | PASS, back to login (no access before TOTP) |
| 8 | 2FA challenge with a wrong code | PASS, rejected |
| 9 | 2FA challenge with the correct code | PASS, redirected to the page asked for |
| 10 | Log in with a recovery code | PASS |
| 11 | Reuse the same recovery code | PASS, rejected (single use) |
| 12 | Disable 2FA (after password confirm) | PASS |
| 13 | Add a miner | PASS |
| 14 | Change pool to `http://…` | PASS, error shown under that miner's row |
| 15 | Change pool to `stratum+ssl://…:4444` | PASS, saved, TLS badge, dashboard shows old → new |
| 16 | Other user's miner is not listed | PASS |
| 17 | Forged PATCH to another user's miner | PASS, 403, record unchanged |
| 18 | PATCH to a miner id that does not exist | PASS, 404 |
| 19 | 12 pool changes inside a minute | PASS, 429 after 10 |
| 20 | Audit log row per change | PASS: user, old, new, IP, time |
| 21 | CSRF: no token, `Sec-Fetch-Site` cross-site / same-site / absent, foreign `Origin` | PASS, 419 for every case. Laravel 13 accepts a same-origin browser request without a token (`PreventRequestForgery`); browsers set that header and pages cannot forge it |
| 22 | Upload JPEG, PNG, WebP | PASS, each re-encoded and served as `image/jpeg` with `nosniff` |
| 23 | Upload PHP renamed to `.jpg` | PASS, rejected |
| 24 | Upload GIF + PHP polyglot named `.jpg` | PASS, rejected |
| 25 | Upload SVG with `<script>` | PASS, rejected |
| 26 | Upload 3 MB JPEG | PASS, rejected. **Bug found and fixed:** the message was a vague "failed to upload"; it now says "The picture must be 2 MB or smaller." (test: `explains the size limit when php rejects an oversized upload`) |
| 27 | Open the avatar URL logged out | PASS, redirected to login |

Also fixed during this run: a hidden "Remove passkey" dialog still rendered on the security page after passkeys were turned off; it is now behind the same feature check.
