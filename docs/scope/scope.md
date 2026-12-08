# Scope: MM Miners

A small Laravel app (take home for MM International) where a signed in user manages their own mining machines: register, log in with TOTP 2FA, add miners, change the pool URL of their own miners only (validated, rate limited, audit logged), and upload a profile picture that can never run as code. It ships with a code review write up, a deploy and backup README section, and an AI workflow README section. The brief in `docs/brief/task.md` is the source of truth; `docs/brief/research.md` holds the verified tech notes `/architect` should start from.

**Build approach:** Tracer Bullet (prove one real thread through every layer first, then thicken it one strand at a time).
**Workflow:** Beta (after `/develop`, run `/check verify`, then `/test`). The project default level of rigor. `/architect` is the recommended first stop for a feature with a real decision, but skippable when you already know the build. Any feature can carry its own tag (e.g. `· GA`) to do more or less.

_These are recommendations to keep your build orderly, not requirements. Skip anything that does not fit: if you already know how to build a feature, use `/develop` and skip `/architect`. You decide when a feature is `done`._

_Test first rule (Assumed, see below): in every slice, write the failing feature test for its Done when line before the code, then make it pass. Row 7 only confirms the two proofs the brief names are present and green._

## At a glance

| # | Feature | Phase | Status |
|---|---------|-------|--------|
| 1 | Stack & architecture | Foundation | planned |
| 2 | Coding standards & tooling | Foundation | planned |
| 3 | Data model | Foundation | planned |
| 4 | Sign up, log in, and TOTP 2FA | Slice 1 | in-progress |
| 5 | Miners: add and change own pool URL | Slice 2 | in-progress |
| 6 | Hardened profile picture upload | Slice 3 | in-progress |
| 7 | Required feature tests (brief proofs) | Slice 4 | planned |
| 8 | Code review write up (Part 2) | Deliverables | planned |
| 9 | Deploy and backup README (Part 3) | Deliverables | planned |
| 10 | AI workflow README (Part 4) | Deliverables | planned |

## Foundations

### 1. Stack & architecture · needs a decision
Decide the stack inside the brief's limit (Laravel 11 or newer) and scaffold a runnable skeleton with its starter auth, so every later slice builds on real structure.
**Done when:** the stack and version choice is recorded in a spec (with the reason for the version), and the empty app boots, migrates, and runs its default test suite green.
- [ ] Decide the stack (spec): `/architect stack & architecture`
spec [0001](../specs/0001-laravel-livewire-stack/index.md) (Proposed)

### 2. Coding standards & tooling
Capture conventions and the test and format tooling from the real scaffolded project, so all later code follows one style.
**Done when:** root `AGENTS.md` reflects the real stack and commands, and format and test commands run clean.
- [ ] Capture conventions + tooling choices: `/audit`

### 3. Data model · needs a decision
The three things the app stores: users (with 2FA secrets and an avatar reference), miners owned by a user, and an insert only audit log of pool changes.
**Done when:** migrations create users, miners (name, IP address, pool URL, worker name, owner), and pool change audit entries (user, time, old value, new value, IP), with ownership enforced by a foreign key.
- [ ] Design it (spec): `/architect data model`
spec [0003](../specs/0003-miners-own-pool-changes.md) (`miners`, `audit_logs`) · [0004](../specs/0004-hardened-profile-picture-upload.md) (`users.avatar_path`) · [0002](../specs/0002-auth-totp-2fa.md) (kit `users` 2FA columns) (Proposed)

## Slice 1: Sign up, log in, and 2FA

### 4. Sign up, log in, and TOTP 2FA · needs a decision
Real registration and login, plus TOTP two factor auth with confirmation and recovery codes. This slice is the walking skeleton: a real user reaches a real, protected page.
**Done when:** a user can register, log in, enable 2FA by confirming a code, and must pass the 2FA challenge on next login; guests are redirected away from protected pages; a feature test covers each of these.
- [ ] Design it (spec): `/architect sign up, log in, and TOTP 2FA`
spec [0002](../specs/0002-auth-totp-2fa.md) (Proposed)

## Slice 2: Miners

### 5. Miners: add and change own pool URL · needs a decision
A signed in user adds a miner and changes the pool URL of their own miners only. This is the core of the brief and where most of the grading weight sits.
**Done when:** a user can add a miner and list only their own; changing another user's miner is refused (403 or 404) and changes nothing; pool URLs that do not start with `stratum+tcp://` or `stratum+ssl://` are rejected; the pool change endpoint is rate limited per user; every successful pool change writes one audit entry with user, time, old value, new value, and IP; only allowed fields can be mass assigned.
- [ ] Design it (spec): `/architect miners: add and change own pool URL`
spec [0003](../specs/0003-miners-own-pool-changes.md) (In Progress) · code in `app/Http/Controllers/MinerController.php`, `tests/Feature/MinerTest.php`

## Slice 3: Profile picture

### 6. Hardened profile picture upload · in-progress
Profile picture upload where a PHP file renamed to `.jpg` can never run, shown clearly in code.
**Done when:** only real images within size limits are accepted (content checked, not the extension); accepted images are re encoded so any hidden payload is destroyed; files get a random server chosen name and live outside the web root; they are served through the app with a safe content type and `nosniff`; a PHP payload named `.jpg` is rejected or neutralised, proven by a feature test.
- [ ] Design it (spec): `/architect hardened profile picture upload`
spec [0004](../specs/0004-hardened-profile-picture-upload.md) (In Progress) · code in `app/Http/Controllers/AvatarController.php`, `app/Services/AvatarProcessor.php`, `app/Http/Requests/UpdateAvatarRequest.php`, `tests/Feature/AvatarUploadTest.php`

## Slice 4: Brief proofs

### 7. Required feature tests (brief proofs)
Confirm the two proofs the brief asks for by name exist, are clearly named, and pass. They are written test first inside rows 5 and 6; this row is the final check, not new code.
**Done when:** the suite contains a clearly named test proving a user cannot change another user's miner, and one proving a fake image is rejected or neutralised, and the whole suite passes.
- [ ] Confirm and close: `/test required feature tests`

## Deliverables

### 8. Code review write up (Part 2)
List every problem in the brief's `updatePool` and `avatar` snippets and give a fixed version that matches how rows 5 and 6 were built.
**Done when:** a doc lists each issue (missing auth and ownership check, null miner, no validation, mass field write, no audit log, no rate limit, unsafe client file name, upload into the public folder, no type or size checks, and the rest found on review) with a fixed version of both methods.
- [ ] Write it: `/develop code review write up`

### 9. Deploy and backup README (Part 3) · needs a decision
Half a page on deploying to a fresh Ubuntu server and on backups that someone with web server access cannot read or delete.
**Done when:** the README covers web server, PHP, SSL, and firewall setup, plus a backup design where backups are encrypted, pushed by a separate identity, and stored write only or immutable off the box, so web server access cannot read or delete them.
- [ ] Design it (spec): `/architect deploy and backup README`
spec [0005](../specs/0005-deploy-backup-design/index.md) (Proposed)

### 10. AI workflow README (Part 4)
A short README section on the AI tool used, one real example where the AI got something wrong, and how it was caught.
**Done when:** the section names the tool, gives one real, specific mistake from this build, and says how it was caught (test, review, or docs check). Write it last, from real events in the build.
- [ ] Write it: `/develop AI workflow README`

## Deferred
Nothing. The brief is the whole scope; no extra features are planned (keep it simple on purpose).

## Assumed decisions (made for you, please review)

The skill normally asks you these as decision panels. You were not available, so each was decided from the brief and is marked **Assumed** until you confirm or change it.

1. **Mode and route:** plan, greenfield (no code and no scope existed).
2. **MVP boundary:** exactly Parts 1 to 4 of the brief, nothing more. No miner delete, no miner edit beyond the pool URL, no admin panel, no email verification or password reset beyond what the starter auth gives for free.
3. **2FA:** build real TOTP 2FA rather than only explaining it in the README (the brief allows either; building it scores better and the starter auth makes it cheap).
4. **Build approach:** Tracer Bullet, because a graded take home should be real and working end to end, just narrow.
5. **Workflow tier:** Beta for the whole project (correctness and security are graded, no scale needs). No per feature tier overrides.
6. **Build order:** stack and skeleton, then auth and 2FA, then miners (policy, validation, rate limit, audit log), then avatar hardening, then the brief's named tests, then Parts 2, 3, 4.
7. **Test first:** each slice writes its failing feature test before the code. Row 7 is a closing check, not a separate test build.
8. **Ownership refusal:** either 403 or 404 counts as correct for another user's miner; `/architect` picks one.
9. **Audit log edits:** only pool URL changes are logged (as the brief says), not miner creation.
10. **Design system:** no separate design system row; the starter kit's UI is enough for a graded backend focused task.
11. **Monetization, analytics, SEO, i18n, accessibility target, legal pages:** none; this is a private, auth walled demo app.
12. **Deadline:** submit a public GitHub repo within 3 days of 2026-12-08; aim for the brief's 3 to 4 hours.
13. **References:** none, keep the scope clean (the recommended default).
14. **Part 3 needs a decision:** marked as needs a decision because the backup isolation design (who can write, who can delete) is load bearing.

## Legend

**The decision box.** Every feature carries exactly one, the sub-task whose label ends with `(spec)`. Its wording varies (`Design it (spec)` normally, `Decide the stack (spec)` on Stack & architecture), so skills locate it by that `(spec)` suffix, never by an exact label. Every other box is an execution box and `/architect` never ticks one.

**Feature lifecycle**: the scope updates as a feature moves; each row is what it shows and who sets it:

| State | Set by | The feature shows |
|---|---|---|
| `planned` · needs a decision | `/scope` | one box: `Design it (spec): /architect <feature>` |
| `in-progress` (designed) | **`/architect` at spec capture** | `Design it` ticked; spec linked; `Build it: /develop <feature>` + **2 to 5 milestones**; the tier's closing boxes (`Verify it` Alpha+, `Test it` Beta+, `Review it` + `Document it` GA); any surfaced follow-up enrolled |
| `in-progress` (building) | `/develop` | milestone sub-boxes tick one by one; code pointer filled |
| `in-progress` (verified) | `/check verify` | `Build it` + milestones ticked; `Verify it` ticked |
| `done` | **you, when you decide it is** (any skill sets it when you say so); `/sync` reconciles | boxes you ran ticked, skipped ones marked skipped; the tier's last stage (`Prototype` → after `/develop`; `Alpha` → after `/check verify`; `Beta`/`GA` → after `/test`) is the suggested point to call it done; `/sync` captures conventions |

- **Next step** = the first unticked box (always a command or a tracked milestone).
- **needs a decision** = run `/architect` first; otherwise straight to `/develop` (or `/audit` for standards & tooling). The tag drops once the spec is captured.
- **Atomic build tasks live in the spec's `## Build plan`, not here**: the scope carries only the milestone rollup.
- **Status** `planned` → `in-progress` → `done`, plus `existing` (pre-workflow) and `dropped` (de-scoped, kept for history).
- **Approach tag** beside a heading (e.g. `· Facade`) overrides the project default for that feature; no tag = inherits it.
- **Workflow tier tag** beside a heading (e.g. `· GA`, `· Prototype`) sets that one feature's rigor above or below the project default; no tag inherits the default. It decides the feature's check boxes and each skill's next suggestion.
- **Workflow** (header line) is the project default, what runs after `/develop`: **Prototype** = nothing (trust develop's own build time self check); **Alpha** = `/check verify`; **Beta** = `/check verify` then `/test`; **GA** = adds a fresh model `/check review` then `/document`. A feature built on an unratified decision (an `Assumed` spec) stays flagged, but that never blocks `done`.
- **Pointer line** (`spec <n> · code in <path>`): the spec link added by `/architect`, the code path by `/develop`.
