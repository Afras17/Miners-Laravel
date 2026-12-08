# Security testing plan

Standard: **OWASP ASVS 5.0, Level 2**, mapped to **OWASP Top 10:2025**. Test guide: OWASP WSTG v4.2 and the OWASP Cheat Sheet Series (Laravel, File Upload, Authentication, MFA, Session Management, Logging, CSRF, HTTP Headers).

## Tools
| Tool | Purpose |
|---|---|
| gitleaks | secrets in working tree + full git history |
| semgrep (p/php, p/owasp-top-ten, p/secrets, p/security-audit) | static analysis |
| composer audit / npm audit | dependency CVEs |
| nuclei (exposure, misconfig, laravel tags) | running-app scan for exposed files/debug endpoints |
| curl / Pest | manual checks for headers, cookies, authn/authz/upload abuse |

## Checklist (47 items)
Results are in `results.md`.

**AuthN (V6 / A07):** 1 uniform login/reset responses (enumeration) · 2 brute-force throttle per email+IP · 3 password policy ≥8 + uncompromised · 4 session ID regenerated on login · 5 logout invalidates server session · 6 remember-me rotation/revocation · 7 password change logs out other sessions
**2FA (V6 / A07):** 8 no access between password and TOTP step · 9 TOTP replay blocked · 10 recovery code single-use · 11 challenge rate-limited · 12 disable/regenerate needs password confirm · 13 secret encrypted at rest, not re-exposed
**AuthZ (V8 / A01):** 14 IDOR on miners/avatars · 15 mass assignment (user_id etc.) · 16 forced browsing to others' uploads · 17 binding/ID mismatch
**Input (V1, V2 / A05):** 18 stratum URL: javascript:, file:, CRLF, internal hosts · 19 stored XSS in name/worker, no `{!! !!}` · 20 SQLi (raw queries, sort params)
**Upload (V5):** 21 php-as-jpg · 22 polyglot re-encoded · 23 SVG rejected · 24 GD not ImageMagick · 25 decompression bomb · 26 EXIF stripped · 27 path traversal · 28 served with correct type + nosniff, never executed
**CSRF & headers (V3 / A02):** 29 419 without token · 30 CSP · 31 HSTS · 32 clickjacking · 33 Referrer-/Permissions-Policy · 34 cookie flags · 35 CORS
**Errors (V13, V16 / A02, A10):** 36 no stack trace with APP_DEBUG=false · 37 no /_ignition, /telescope etc.
**Logging (V16 / A09):** 38 security events logged without secrets · 39 audit rows append-only
**Secrets & supply chain (V13 / A03, A04):** 40 .env never in git · 41 /.env, /.git, /storage not served · 42 APP_KEY per env · 43 composer/npm audit clean
**Misc:** 44 open redirect · 45 host-header injection · 46 rate-limit bypass via X-Forwarded-For · 47 constant-time comparisons
