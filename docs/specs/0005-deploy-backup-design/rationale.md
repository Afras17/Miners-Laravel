# 0005. Rationale: Ubuntu deploy with encrypted, immutable off box backups

## Context

Part 3 of the brief asks for half a page on deploying this Laravel app to a fresh Ubuntu server (web server, PHP, SSL, firewall) and on backups that someone with access to the web server cannot read or delete. Spec 0001 fixes the stack: Laravel 13 (PHP 8.6 locally; this spec pins production to PHP 8.4), SQLite, avatars on the private local disk, no queue, no scheduler, and no real deployment (the README is the deliverable).

The hard part is the threat model. "Access to the web server" most plausibly means code execution as `www-data` through an app bug, and at worst root. Anything the backup job can do with the credentials on the box, the attacker can do too. So the box must not hold a way to read past backups (decryption keys, download rights) or to destroy them (delete rights, or storage the box can overwrite). Data also has a quirk: Fortify encrypts each user's TOTP secret with `APP_KEY`, so a restore without the matching `.env` silently breaks 2FA.

Forces: one person, three to four hours, a reviewer who reads half a page, cost near zero, and the scope row's own wording (encrypted, pushed by a separate identity, write only or immutable off the box).

## Options considered

### Option 1: Push, `age` public key encryption, B2 Object Lock compliance, upload only key

A root systemd timer snapshots SQLite, tars it with avatars and `.env`, encrypts to an `age` public key, and uploads with a B2 key limited to `listBuckets,writeFiles` into a bucket whose default retention is compliance mode, 30 days.

**Pros**:
- Holds against full root compromise for both reading (no private key) and deleting (no right, and compliance refuses even the account owner).
- One server, two small tools, easy to explain in half a page.

**Cons**:
- Root can stop or poison new backups; detection relies on a ping and a restore test.
- Compliance retention is irreversible and is paid for in full.

### Option 2: Pull from a separate backup host

A second machine connects over SSH to a forced command user on the web server, streams the snapshot, encrypts and stores it locally or in its own bucket. The web server holds no backup credentials at all.

**Pros**:
- The web server knows nothing about where backups live; strongest separation.
- The backup host can verify each backup as it lands.

**Cons**:
- A second server to run, patch and secure, plus SSH trust into production; more than this brief warrants.
- The backup host's own storage still needs immutability, or the problem just moves.

### Option 3: restic with an append only REST server or S3 key

restic snapshots to a `rest-server --append-only` or a bucket, with deduplication and built in pruning.

**Pros**:
- Dedup and incremental snapshots; mature tooling.

**Cons**:
- restic uses one symmetric repository password: the server that writes backups holds the key that reads them, so a root attacker who copies the password can decrypt anything they can download, and the append only server is again a second host.
- Pruning needs a separate trusted machine with delete rights.

### Option 4: AWS S3 Object Lock with a `PutObject` only IAM policy

Same shape as Option 1 on S3.

**Pros**:
- Fine grained IAM, a widely known reference design.

**Cons**:
- More setup (IAM user, policy JSON, versioning, lock config) for the same guarantee; pricier for small data.

## Rationale

Option 1 is the smallest design that meets every word of the brief against the strongest reasonable attacker (root on the box): public key encryption answers "cannot read", and a key without delete rights on a compliance locked bucket answers "cannot delete", both enforced by math and by a third party rather than by file permissions on a machine the attacker controls. It needs no second server, which keeps it honest for a one person take home. Option 2 is the better design for a team with an existing backup host and is named in the README as the upgrade path. Option 3 fails the "cannot read" half because restic's key is symmetric. Option 4 is equivalent; B2 wins on setup steps and cost only, and the README notes S3 Object Lock as a drop in alternative.

`age` over gpg: one small binary in the Ubuntu archive, one recipient line, no keyring to manage. Root over a dedicated `backup` user: the job must read `www-data` files and `.env`, and the point of separation is that the credentials are not readable by `www-data`; a root owned `0600` file achieves that with fewer moving parts. 30 days: long enough to notice a quiet breach in a monthly restore test, short enough to keep cost tiny.

## Assumed decisions (made for you, please review)

1. **Mode**: FEATURE, deliverable is a README section plus small example files under `deploy/`; nothing is deployed.
2. **Backup design**: Option 1 (age, B2 Object Lock compliance 30 days, upload only key, root systemd timer daily 03:00 UTC).
3. **Backup contents**: SQLite snapshot via `sqlite3 .backup`, `storage/app/private`, and `.env`.
4. **SQLite stays in production** at `/var/lib/mm-miners/database.sqlite`, outside the code tree.
5. **PHP 8.4 from `ppa:ondrej/php`**; Node 22 LTS from NodeSource for the asset build.
6. **certbot from apt** (not snap), nginx plugin, HTTP to HTTPS redirect.
7. **Deploy by `git pull` in place** by the `deploy` user, artisan run as `www-data` via narrow sudo rules.
8. **No queue worker, no cron** (spec 0001).
9. **Alerting** by an optional dead man's switch ping; monthly restore test on your laptop.
10. **References**: none, matching the project. **Cross check** and **tool discovery**: not run, you could not be asked.
