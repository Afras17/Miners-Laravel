# Part 3: Deploying MM Miners and backing it up

## Deploy on a fresh Ubuntu 24.04 server

- **Host first.** Create a `deploy` user with SSH key login only; turn off root and password login (`PermitRootLogin no`, `PasswordAuthentication no`, `AllowUsers deploy`). Install fail2ban for SSH and leave unattended security upgrades on, with the PHP archive added so PHP fixes land too.
- **Firewall.** UFW denies all incoming traffic except SSH (rate limited with `ufw limit 22/tcp`), 80 and 443.
- **PHP.** Ubuntu 24.04 ships PHP 8.3, so I'd install PHP 8.4 FPM from `ppa:ondrej/php`, with the `sqlite3`, `gd` (avatars), `mbstring`, `xml`, `curl`, `intl` and `zip` extensions. Node 22 is only needed to build the frontend assets.
- **Web server.** nginx serves `public/`. Only `public/index.php` is passed to PHP-FPM. Any other `.php` path returns 404, and dotfiles are denied, so even a file someone manages to upload can never run.
- **SSL.** certbot's nginx plugin gets a free Let's Encrypt certificate and redirects HTTP to HTTPS. The packaged timer renews it.
- **Permissions.** The code belongs to `deploy` and `www-data` can only read it. `www-data` can write to just `storage/`, `bootstrap/cache/` and the SQLite file, which lives outside the code tree in `/var/lib/mm-miners/`. `.env` is `0640 deploy:www-data` and sets `SESSION_SECURE_COOKIE=true` (session cookie only over HTTPS). Avatars stay on the private disk and never go under `public/`.
- **Deploy steps.** `git pull`, `composer install --no-dev`, build the assets, run `artisan migrate --force` and `artisan optimize` as `www-data`, then reload PHP-FPM. The app queues nothing and schedules nothing, so it needs no queue worker and no cron.

## Backups the web server can't read or delete

The rule: if the web server is compromised, even as root, the attacker gets whatever the backup job can do. So the server must have no way to read old backups and no way to delete them.

- **Can't read.** Every night a root systemd timer takes a consistent SQLite snapshot (`sqlite3 .backup`). It tars that with the private avatars and `.env`, then encrypts it with an **`age` public key**. `.env` is in there because `APP_KEY` decrypts the 2FA secrets; restore without it and 2FA breaks. The matching private key never touches the server. It lives in my password manager, with one copy on paper. With only the public key, the server can encrypt but never decrypt.
- **Can't delete.** The encrypted file goes to a **Backblaze B2 bucket with Object Lock in compliance mode, 30 days**. The server's B2 key may only `listBuckets,writeFiles`: it has no read, delete or retention rights. Compliance mode refuses deletes even from the account owner until the lock runs out. A lifecycle rule clears old copies after that.
- **Separate identity.** The B2 key sits in `/etc/mm-backup/b2.env` (`root:root 0600`), never in `.env`. That means `www-data`, the user an app bug would hand an attacker, can't even see it.
- **Proof it works.** Once a month, on my laptop, I'd download the newest backup with a separate read-only key, decrypt it, run `PRAGMA integrity_check`, start the app against it, log in with 2FA and check that an avatar loads. A ping to a dead man's switch (e.g. healthchecks.io) alerts me if a nightly run is missed.
- **Honest limits.** Root on the box can still stop *future* backups or read the *live* data. The missed-ping alert and the monthly restore test are how I'd notice. The stronger setup is a separate host that pulls the backups, but that's a second server to run, so it's the upgrade path, not the starting point.

---

## Appendix: config and commands

None of this has been run against a live server; read it as a design. The `b2` flags follow the v4 CLI.

**nginx** (`/etc/nginx/sites-available/mm-miners`; certbot adds the 443 and redirect parts):

```nginx
server {
    listen 80;
    server_name $DOMAIN;
    root /var/www/mm-miners/public;
    index index.php;
    server_tokens off;
    client_max_body_size 3m;

    location / { try_files $uri $uri/ /index.php?$query_string; }

    # Only the front controller reaches PHP (an exact = match beats the regex below)
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ \.php$ { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
```

**Catch-all for unknown hosts** (`/etc/nginx/sites-available/00-default`; security finding #45). A request whose `Host` is not `$DOMAIN` never reaches PHP. The app also rejects it (`trustHosts` in `bootstrap/app.php` answers 400), and reset links are always built from `APP_URL`:

```nginx
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    listen 443 ssl default_server;
    listen [::]:443 ssl default_server;
    server_name _;
    ssl_reject_handshake on;   # nginx 1.19.4+: no certificate needed for the catch-all
    return 444;                # close the connection without a response
}
```

The app sends CSP, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `nosniff`, and HSTS on HTTPS requests (`App\Http\Middleware\SecurityHeaders`), and the session cookie is `Secure` by default when `APP_ENV=production`. Also set `expose_php = Off` in `/etc/php/8.4/fpm/php.ini`.

**Firewall and TLS:**

```sh
ufw default deny incoming && ufw default allow outgoing
ufw limit 22/tcp && ufw allow 80,443/tcp && ufw enable   # allow 22 before enabling
certbot --nginx -d $DOMAIN --redirect -m $EMAIL --agree-tos
```

**Bucket setup** (once, from my laptop with the master key; file lock can't be turned off later):

```sh
# bucket created private with --file-lock-enabled, then:
b2 bucket update --default-retention-mode compliance --default-retention-period "30 days" $B2_BUCKET
# lifecycle: daysFromUploadingToHiding 30, daysFromHidingToDeleting 1
b2 key create --bucket $B2_BUCKET mm-backup-push listBuckets,writeFiles   # goes on the server
# a second key, listBuckets,listFiles,readFiles, stays on my laptop for restores
```

**Backup script** (`/usr/local/sbin/mm-backup`, `root:root 0755`):

```bash
#!/usr/bin/env bash
set -euo pipefail
umask 077
NAME="mm-miners-$(date -u +%Y%m%dT%H%M%SZ).tar.gz.age"
TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT

sqlite3 /var/lib/mm-miners/database.sqlite ".backup $TMP/database.sqlite"
tar -czf - -C "$TMP" database.sqlite \
           -C /var/www/mm-miners storage/app/private .env \
  | age -R /etc/mm-backup/age-recipient.txt -o "$TMP/$NAME"

b2 file upload --no-progress "$B2_BUCKET" "$TMP/$NAME" "$NAME"
if [ -n "${HEALTHCHECK_URL:-}" ]; then curl -fsS "$HEALTHCHECK_URL" >/dev/null; fi
```

**systemd** (`/etc/systemd/system/`, then `systemctl enable --now mm-backup.timer`):

```ini
# mm-backup.service
[Service]
Type=oneshot
User=root
EnvironmentFile=/etc/mm-backup/b2.env
ExecStart=/usr/local/sbin/mm-backup

# mm-backup.timer
[Timer]
OnCalendar=*-*-* 03:00:00 UTC
Persistent=true
[Install]
WantedBy=timers.target
```

**Restore test** (monthly, on my laptop): authorize with the read key; `b2 ls b2://$B2_BUCKET`; `b2 file download b2://$B2_BUCKET/$NAME ./$NAME`; `age -d -i ~/mm-backup-key.txt $NAME | tar -xzf - -C ./restore`; `sqlite3 ./restore/database.sqlite "PRAGMA integrity_check"` must print `ok`; then run the app against the restored files and log in with 2FA.
