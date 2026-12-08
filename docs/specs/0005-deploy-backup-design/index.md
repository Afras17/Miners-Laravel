# 0005. Ubuntu deploy with encrypted, immutable off box backups

**Date**: 2026-12-08
**Status**: Proposed
**Scope**: row 9, Deploy and backup README (Part 3) ([scope](../../scope/scope.md))

## Summary

You deploy MM Miners on one fresh Ubuntu 24.04 server with nginx, PHP FPM 8.4 and a free Let's Encrypt certificate, behind a firewall that opens only SSH (rate limited), HTTP and HTTPS. Backups are encrypted on the server with an `age` public key (a key that can lock data but never unlock it), then pushed by root on a timer to a Backblaze B2 bucket with Object Lock in compliance mode (no one can delete a file until its 30 day lock ends) using a key that may only upload. So someone who takes over the web server, even as root, cannot read old backups (no private key, no download right) or delete them (no delete right, and the lock forbids it anyway). This is a README deliverable (scope row 9): a half page section plus a few short example config files. You were not available, so every choice below is marked **Assumed**.

## Requirements

**User stories**:
- As the reviewer, I want half a page that says exactly how this app goes onto a fresh Ubuntu server, so I can judge the candidate's ops security.
- As the owner, I want backups that survive a web server compromise, so a breach cannot also wipe or leak my history.

**Acceptance criteria**:
- **AC-1**: The README section covers web server, PHP, SSL and firewall setup for Ubuntu 24.04, in about half a page, and names: nginx sends only `public/index.php` to PHP FPM and returns 404 for every other `.php` path; the PHP 8.4 source (the `ppa:ondrej/php` package archive, since 24.04 ships 8.3; production pins 8.4 while local dev runs 8.6, both inside Laravel 13's `^8.3`); certbot with HTTP to HTTPS redirect; UFW `limit 22/tcp`, allow 80 and 443, deny everything else incoming.
- **AC-2**: It names the host hardening: a `deploy` user (SSH key only, no root login, no password login), fail2ban on SSH, unattended security upgrades.
- **AC-3**: It states the file ownership model: code owned by `deploy`, read only to `www-data`; only `storage/`, `bootstrap/cache/` and the SQLite directory writable by `www-data`; `.env` mode `0640 deploy:www-data`.
- **AC-4**: It states that no queue worker and no scheduler cron are needed (spec 0001: nothing is queued or scheduled).
- **AC-5**: Backups are encrypted on the server to an `age` public key whose private key never touches the server.
- **AC-6**: Backups are pushed by a separate identity (a root systemd timer whose B2 credentials live in a root only file the `www-data` user cannot read), never by the app.
- **AC-7**: Storage is off box and immutable: a B2 bucket with Object Lock, default retention compliance mode 30 days, and an upload key with only `listBuckets,writeFiles` (no `readFiles`, `deleteFiles`, `writeFileRetentions`, `bypassGovernance`).
- **AC-8**: The README gives a restore test procedure, run monthly, that proves a backup decrypts and the restored app logs in with 2FA and shows an avatar.
- **AC-9**: Each backup contains a consistent SQLite snapshot, the private avatar files, and `.env` (it holds `APP_KEY`, which decrypts the stored 2FA secrets; without it restored 2FA breaks).
- **AC-10**: The README states the honest limits: a root attacker can stop future backups or read live data on the box; detection is the missed backup alert and the monthly restore test.

## Decision

**Chosen option**: Option 1: Push from the server, `age` public key encryption, Backblaze B2 Object Lock (compliance) with an upload only key.

A root systemd timer snapshots, tars, encrypts to a public key and uploads with a key that cannot read or delete, into a bucket that refuses deletion for 30 days. (Pull from a separate host and restic append only were weighed and rejected, see rationale.)

**Implementation skills**: `laravel-security` (`.claude/skills/laravel-security/`, only if installed by row 2), consulted for `.env` and file permission wording.

## Feature design

**Data model sketch** (no database change; these are the artifacts and their homes, all **Assumed**):

| Item | Location | Owner and mode |
|---|---|---|
| App code (git checkout) | `/var/www/mm-miners` | `deploy:www-data`, dirs `0750`, files `0640` |
| Runtime writable | `storage/`, `bootstrap/cache/` | `www-data:www-data`, dirs `0770`, files `0660` |
| SQLite DB | `/var/lib/mm-miners/database.sqlite` (outside the code tree, `DB_DATABASE` points here) | dir `0770` and file `0660`, `www-data:www-data` |
| `.env` | `/var/www/mm-miners/.env` | `deploy:www-data` `0640` |
| Backup script | `/usr/local/sbin/mm-backup` | `root:root` `0755` |
| Backup secrets | `/etc/mm-backup/b2.env` (`B2_APPLICATION_KEY_ID`, `B2_APPLICATION_KEY`, `B2_BUCKET`, optional `HEALTHCHECK_URL`) | `root:root` `0600` |
| Age recipient | `/etc/mm-backup/age-recipient.txt` (public key only) | `root:root` `0644` |
| Age private key | offline only: your password manager plus one paper copy | never on the server |
| Restore read key | B2 key `listBuckets,listFiles,readFiles`, kept only on your laptop | never on the server |
| Backup object | `mm-miners-<UTC yyyymmddThhmmssZ>.tar.gz.age` in the bucket | locked 30 days, compliance |

**State transitions**: backup object: uploaded (locked) → lock expires at day 30 → lifecycle hides it at day 30 and deletes it one day later. No step can run earlier.

**Interface surface** (operator commands, not HTTP; exact text for the README and `deploy/` files):

| Step | Command or config | Runs as | Fails how |
|---|---|---|---|
| PHP | `add-apt-repository ppa:ondrej/php` then `apt install php8.4-fpm php8.4-cli php8.4-sqlite3 php8.4-gd php8.4-mbstring php8.4-xml php8.4-curl php8.4-intl php8.4-zip unzip sqlite3` | root | missing `gd` makes avatar upload 500 |
| nginx site | `root /var/www/mm-miners/public;` · `location / { try_files $uri $uri/ /index.php?$query_string; }` · `location = /index.php { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $realpath_root/index.php; fastcgi_pass unix:/run/php/php8.4-fpm.sock; }` · `location ~ \.php$ { return 404; }` · `location ~ /\.(?!well-known) { deny all; }` · `server_tokens off;` · `client_max_body_size 3m;` | root | an exact `=` match wins over the regex, so only the front controller reaches PHP |
| TLS | `apt install certbot python3-certbot-nginx` then `certbot --nginx -d $DOMAIN --redirect -m $EMAIL --agree-tos`; renewal by the packaged `certbot.timer` | root | `certbot renew --dry-run` must pass |
| Firewall | `ufw default deny incoming` · `ufw default allow outgoing` · `ufw limit 22/tcp` · `ufw allow 80,443/tcp` · `ufw enable` | root | allow 22 before enable or you lock yourself out |
| SSH | `PermitRootLogin no`, `PasswordAuthentication no`, `AllowUsers deploy` | root | test a second session before closing the first |
| fail2ban | `apt install fail2ban`; the Debian default enables the `sshd` jail on the systemd backend; check `fail2ban-client status sshd` | root | some 24.04 installs fail to start it; verify status, do not assume |
| Updates | `unattended-upgrades` (on by default on Ubuntu server); add the ondrej PPA origin to `50unattended-upgrades` so PHP security fixes also land | root | confirm the origin label with `apt-cache policy` |
| Deploy | `git pull` · `composer install --no-dev --optimize-autoloader` · `npm ci && npm run build` (Node 22 LTS from NodeSource; 24.04's Node 18 is too old for current Vite) · `sudo -u www-data php artisan migrate --force` · `sudo -u www-data php artisan optimize` · `sudo systemctl reload php8.4-fpm` | `deploy`, with sudo limited to those two artisan calls as `www-data` and the one reload | artisan as `www-data` so cache and log files keep the right owner |
| Backup | `mm-backup.timer` daily 03:00 UTC, `Persistent=true`, runs `mm-backup.service` (`Type=oneshot`, `User=root`, `EnvironmentFile=/etc/mm-backup/b2.env`) | root | non zero exit, no ping |
| Backup pipeline | `umask 077` · `sqlite3 /var/lib/mm-miners/database.sqlite ".backup $TMP/database.sqlite"` · `tar -czf - (snapshot, storage/app/private, .env)` piped to `age -R /etc/mm-backup/age-recipient.txt -o $TMP/$NAME` · `b2 file upload --no-progress $B2_BUCKET $TMP/$NAME $NAME` · remove `$TMP` · `curl -fsS $HEALTHCHECK_URL` if set | root | `set -euo pipefail`; any step failing skips the ping |
| Bucket setup (once, from your laptop with a master key) | create bucket private with `--file-lock-enabled`; `b2 bucket update --default-retention-mode compliance --default-retention-period "30 days"`; lifecycle `daysFromUploadingToHiding 30, daysFromHidingToDeleting 1`; `b2 key create --bucket $B2_BUCKET mm-backup-push listBuckets,writeFiles`; a second key `listBuckets,listFiles,readFiles` for restore | you | file lock cannot be turned off later; compliance cannot be shortened (that is the point) |

**Value sourcing**:

| Action | Value | Source |
|---|---|---|
| nginx, certbot | `$DOMAIN`, `$EMAIL` | placeholders in the README; you fill them |
| App runtime | `APP_KEY`, `DB_DATABASE`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://$DOMAIN` | `.env` on the server |
| Backup upload | key id, key, bucket name | `/etc/mm-backup/b2.env` from the bucket setup step |
| Encryption | recipient public key | `/etc/mm-backup/age-recipient.txt`, made once with `age-keygen` on your laptop |
| Object name | timestamp | `date -u +%Y%m%dT%H%M%SZ` at run time |
| Lock length | 30 days | bucket default retention (this spec) |
| Missed backup alert | ping URL | optional `HEALTHCHECK_URL` (any dead man's switch service, e.g. healthchecks.io) |
| Restore | private key, read key | your laptop only |
| Client IP for the audit log | `$request->ip()` | nginx talks to PHP FPM directly with no proxy in front, so no trusted proxy config is needed; add it only if a CDN or load balancer is put in front |

**Key invariants**:
- The server never holds the `age` private key or any B2 key with `readFiles`, `deleteFiles`, `writeFileRetentions` or `bypassGovernance`.
- `www-data` can read no file under `/etc/mm-backup/b2.env` and can write no file under the code tree except `storage/` and `bootstrap/cache/`.
- PHP executes only `public/index.php`; uploaded avatars sit under `storage/app/private`, never under `public/`.
- B2 credentials never go in `.env` (`www-data` can read `.env`).

**Security model**:
- `www-data` (the web attacker's identity): reads code and `.env`, writes runtime dirs and the DB. Cannot read backup credentials, cannot reach old backups.
- `root` (a full compromise): can stop future backups, read live data, upload junk, or hide objects; cannot decrypt old backups and cannot delete any object before its lock ends, because the key lacks the rights and compliance mode refuses even the account owner.
- You (laptop): the only holder of the private key and the read key; the B2 master key stays in your password manager, never on the server.

**Configuration required**:
- `B2_APPLICATION_KEY_ID`, `B2_APPLICATION_KEY`: the upload only key (in `/etc/mm-backup/b2.env`, not `.env`).
- `B2_BUCKET`: bucket name.
- `HEALTHCHECK_URL` (optional): dead man's switch ping.
- Prerequisite: a Backblaze B2 account, created by you before the bucket step.

**Critical test scenarios** (paper checks, since nothing is deployed):
- Happy path: the restore procedure below, end to end, verifies **AC-8**, **AC-9**.
- Failure case: with the upload key, `b2 file download` and `b2 rm` (or `b2 delete-file-version`) both return an unauthorized error, verifies **AC-7**.
- Auth/permission: `sudo -u www-data cat /etc/mm-backup/b2.env` is denied; `curl https://$DOMAIN/foo.php` and `/storage/../.env` style paths return 404, verifies **AC-1**, **AC-3**, **AC-6**.

**Restore test procedure** (monthly, and after any backup change; runs on your laptop):
1. `b2 account authorize` with the read key; `b2 ls b2://$B2_BUCKET` and pick the newest object (also confirms yesterday's backup exists).
2. `b2 file download b2://$B2_BUCKET/$NAME ./$NAME`.
3. `age -d -i ~/mm-backup-key.txt $NAME | tar -xzf - -C ./restore`.
4. `sqlite3 ./restore/database.sqlite "PRAGMA integrity_check"` prints `ok`.
5. Point a local checkout at the restored DB, `.env` and `storage/app/private`; `php artisan serve`; log in as a known user, pass the 2FA challenge (proves `APP_KEY` is right), open the avatar, see the miners and an audit row.
6. Write the date and object name in a restore log. A failed step is an incident: fix before the next day's backup.

## Build plan

Tracer Bullet for a doc deliverable: a thin README section first, then thicken it with the example files.

1. Write the half page README section "Deploy and backups" in five short blocks (server and PHP, nginx, TLS and firewall, hardening and permissions, backups and restore), satisfies **AC-1**, **AC-2**, **AC-3**, **AC-4**, **AC-5**, **AC-6**, **AC-7**, **AC-10**.
2. Add `deploy/nginx-mm-miners.conf` (the server block above), linked from the README, satisfies **AC-1**.
3. Add `deploy/mm-backup` (the pipeline above, about 20 lines) plus `deploy/mm-backup.service` and `deploy/mm-backup.timer`, linked from the README, satisfies **AC-5**, **AC-6**, **AC-9**.
4. Add the restore procedure as a short numbered list under the README section (or `deploy/RESTORE.md` if it pushes the section past half a page), satisfies **AC-8**.
5. Self check: shellcheck the backup script, and run `nginx -t` on the conf in a throwaway `nginx` container if Docker is at hand; state in the README that the files are untested against a live server, satisfies **AC-1**, **AC-9**.

## Consequences

**Positive**:
- Survives a full root compromise for confidentiality (public key only) and for deletion (no right plus compliance lock).
- One server, one bucket, two small tools (`age`, `b2`); costs cents a month.
- The restore test proves the one thing that matters, that `APP_KEY` and data come back together.

**Negative / tradeoffs**:
- A root attacker can silently stop new backups; you only learn from the missed ping or the monthly test.
- Compliance mode is irreversible: a wrong retention value can only be fixed by waiting it out; storage for 30 days of daily copies is always paid.
- Lose the offline private key and every backup is useless; keep two copies.
- `.env` (with `APP_KEY`) sits in the backup; it is encrypted, but the private key now protects your app secrets too.
- SQLite in production is fine at this size, but the README notes a move to MySQL or Postgres would swap the snapshot step for `mysqldump --single-transaction` or `pg_dump`.
- Git pull in place means a few seconds of mixed code during deploy; acceptable for a demo (a release folder plus symlink switch is the upgrade).

**Neutral**:
- Example files are written but never run on a real server; reviewers should read them as a design.
- Flag spellings follow the `b2` CLI v4 docs; older CLI versions use camelCase or `create-key` style names.

## Follow-up

- [x] Linked on scope row 9.
- [ ] Confirm or change the Assumed decisions in `rationale.md`, then tick scope row 9's decision box.
- [ ] Cross check not run (you could not be asked); `Another model` is recommended at the Beta tier.
- [ ] If you ever deploy for real, run the restore test once before trusting it, and fill `HEALTHCHECK_URL`.

## Rationale

Reasoning and options: see [rationale.md](rationale.md).
