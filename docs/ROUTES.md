# Routes reference

MM Miners is a server-rendered web app (Blade, Livewire), not a JSON API. Every endpoint below is a normal browser route. It uses the session cookie and needs a CSRF token on every `POST`, `PATCH` and `DELETE`. Built from `php artisan route:list`; run it for the live list.

**Middleware key**
- **auth**: logged in.
- **guest**: logged out.
- **confirm**: password re-entered in the last 3 hours.
- **throttle**: rate limited.

## Miners

| Method | Path | Name | Access | What it does |
|---|---|---|---|---|
| GET | `/miners` | `miners.index` | auth | Lists **your** miners only, paginated, with an add form and a pool-change form per row. |
| POST | `/miners` | `miners.store` | auth | Adds a miner. Fields: `name` (max 100), `ip_address` (IPv4/IPv6), `pool_url` (stratum rule), `worker` (`A-Z a-z 0-9 . _ -`, max 100). The owner is always you; `user_id` in the body is ignored. |
| PATCH | `/miners/{miner}/pool` | `miners.pool.update` | auth, throttle 10/min per user | Changes `pool_url` only. Another user's miner returns **403**, checked before validation. An unknown id returns **404**. Each success writes one `audit_logs` row (user, time, old URL, new URL, IP) in the same transaction. Over the limit returns **429**. |

**Pool URL rule** (`app/Rules/StratumUrl.php`): only `stratum+tcp://host:port` or `stratum+ssl://host:port`. Credentials, path, query, fragment, whitespace, CRLF and other schemes are rejected.

## Profile picture

| Method | Path | Name | Access | What it does |
|---|---|---|---|---|
| POST | `/settings/avatar` | `avatar.store` | auth, throttle 10/min per user | Field `avatar`: JPEG, PNG or WebP, at most 2 MB and 4000×4000. The type is checked from the file content, not the name. The image is redrawn into a fresh 512px JPEG with a random UUIDv7 name on the private disk. Anything else, including PHP renamed to `.jpg`, SVG and polyglots, is rejected or neutralised. |
| GET | `/settings/avatar` | `avatar.show` | auth | Returns **your own** picture as `image/jpeg` with `X-Content-Type-Options: nosniff`, or **404** if you have none. The URL has no id, so there is no way to request someone else's picture. |

## Pages

| Method | Path | Name | Access |
|---|---|---|---|
| GET | `/` | `home` | anyone |
| GET | `/dashboard` | `dashboard` | auth: miner count, pool-change count, last 5 changes from your own audit log |
| GET | `/settings/profile` | `profile.edit` | auth: name, email, picture, delete account |
| GET | `/settings/security` | `security.edit` | auth, confirm: change password, 2FA |
| GET | `/settings/appearance` | `appearance.edit` | auth: light or dark theme |

## Authentication (Laravel Fortify)

| Method | Path | Name | Access |
|---|---|---|---|
| GET, POST | `/register` | `register`, `register.store` | guest; POST throttled 5/min per IP |
| GET, POST | `/login` | `login`, `login.store` | guest; POST throttled 5/min per email+IP |
| POST | `/logout` | `logout` | auth |
| GET, POST | `/forgot-password` | `password.request`, `password.email` | guest. Same neutral answer whether or not the email exists |
| GET | `/reset-password/{token}` | `password.reset` | guest |
| POST | `/reset-password` | `password.update` | guest |
| GET, POST | `/user/confirm-password` | `password.confirm`, `password.confirm.store` | auth |
| GET | `/user/confirmed-password-status` | `password.confirmation` | auth |

## Two-factor authentication (TOTP)

| Method | Path | Name | Access | What it does |
|---|---|---|---|---|
| POST | `/user/two-factor-authentication` | `two-factor.enable` | auth, confirm | Creates an encrypted secret and 8 recovery codes. 2FA stays pending until confirmed. |
| GET | `/user/two-factor-qr-code` | `two-factor.qr-code` | auth, confirm | QR code for the authenticator app. |
| GET | `/user/two-factor-secret-key` | `two-factor.secret-key` | auth, confirm | Setup key, for manual entry. |
| POST | `/user/confirmed-two-factor-authentication` | `two-factor.confirm` | auth, confirm | A valid 6-digit code turns 2FA on. |
| GET, POST | `/user/two-factor-recovery-codes` | `two-factor.recovery-codes`, `two-factor.regenerate-recovery-codes` | auth, confirm | Shows or regenerates the recovery codes. |
| DELETE | `/user/two-factor-authentication` | `two-factor.disable` | auth, confirm | Turns 2FA off. |
| GET, POST | `/two-factor-challenge` | `two-factor.login`, `two-factor.login.store` | guest (mid-login); POST throttled 5/min | Second login step. Takes `code` or `recovery_code`; each recovery code works once. |

## Status codes you will see

| Code | Meaning |
|---|---|
| 302 | Success (redirect with a flash message), or validation errors sent back to the form |
| 400 | Request for a host other than `APP_URL` (trusted hosts) |
| 403 | Changing a miner you do not own |
| 404 | Unknown miner, or no picture |
| 419 | Missing or invalid CSRF token, or a cross-site request |
| 429 | Rate limit hit (`Retry-After` header set) |
