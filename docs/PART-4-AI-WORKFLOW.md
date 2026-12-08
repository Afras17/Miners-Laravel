# Part 4: AI workflow

## Tool

Claude Code running Claude Opus, driven by skills checked into `.claude/skills/`:

- **JS Mastery workflow skills:** `scope`, `architect`, `audit`, `develop`, `check`, `test`, `document`, `sync`. They turn the brief into a scope, write a spec per slice, build it, then verify it against the spec.
- **obra/superpowers:** test driven development and "verify before you say it's done" (`sp-test-driven-development`, `sp-verification-before-completion`).
- **Laravel Boost's `laravel-security` rules:** mass assignment, authorization, uploads, rate limits.
- **Two review subagents** (`.claude/agents/`): `code-reviewer` and `security-auditor`, run against the finished build.

The project context the agent reads is `AGENTS.md` (with a one line `CLAUDE.md` pointer) and `design.md`, all checked in.

### Where the skills come from

None of these were written for this project; they are copies, kept so the workflow can be read and rerun. Licenses are the upstream ones.

| In this repo | Source | Notes |
|---|---|---|
| `.claude/skills/{scope,architect,audit,develop,check,test,debug,document,sync}` | JS Mastery skills, https://github.com/JavaScript-Mastery-Pro/skills (`@jsmastery/skills` 2.0.0, MIT) | unmodified |
| `.claude/skills/sp-*` | obra/superpowers, https://github.com/obra/superpowers (`brainstorming`, `test-driven-development`, `verification-before-completion`, `writing-plans`) | unmodified, renamed with an `sp-` prefix |
| `.claude/agents/code-reviewer.md` | obra/superpowers, `requesting-code-review/code-reviewer.md` | unmodified |
| `.claude/skills/laravel-security/rules.md` | Laravel Boost guidelines, https://github.com/laravel/boost (`laravel-security` and `testing-security`) | the two files joined into one |
| `.claude/agents/security-auditor.md` | wshobson/agents, https://github.com/wshobson/agents (`comprehensive-review` security auditor) | unmodified |

## Process

- The brief became a scope (`docs/scope/scope.md`) and one spec per slice (`docs/specs/`), each with acceptance criteria and the tests that prove them.
- Every slice started with a failing Pest test, then code until green, then `pint` and `phpstan` (level 7).
- I read every spec claim against the installed code (vendor source, `php -r` probes) instead of trusting it.
- After the build, a fresh code review and a security audit ran over the whole diff. Every confirmed finding got a test that failed first, then a fix ([review](reviews/2026-12-08-main.md), [audit](reviews/security-audit.md)).
- Every time the AI turned out wrong, it went into `docs/ai-notes.md`: what it said, what was true, how it was caught.

## The main example: the ownership check ran too late

**What the AI did.** Spec 0003 (AI drafted) said the policy check "runs before validation results are used", and the build agent followed it: `authorize(): true` in `UpdateMinerPoolRequest`, and `Gate::authorize('update', $miner)` inside the controller. The test for the brief's main proof (another user's miner gets 403) passed.

**What was actually true.** Laravel validates a form request while it resolves the controller's arguments, before the controller body runs. So when a non owner sent an *invalid* pool URL, they got a 302 back with validation errors, not a 403. Nothing was saved and no audit row was written, but the non owner got validation messages instead of a refusal, which broke the spec's own AC-7.

**How it was caught.** The build agent did find it, with a throwaway probe test, but its report filed it as "open, for /architect" and moved on. I caught it reading that report. I turned the probe into a real test that failed first:

```php
// tests/Feature/MinerTest.php
it('forbids a non-owner even when the submitted pool url is invalid', function () {
    $owner = User::factory()->create();
    $miner = Miner::factory()->for($owner)->create(['pool_url' => VALID_POOL]);

    $this->actingAs(User::factory()->create())
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => 'http://not-stratum'])
        ->assertForbidden();

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(AuditLog::count())->toBe(0);
});
```

**The fix.** The policy check moved into `UpdateMinerPoolRequest::authorize()`, which Laravel runs before the rules. The `Gate::authorize()` line left the controller.

## Other real catches

All recorded in `docs/ai-notes.md` as they happened:

- **Email verification blocked 2FA.** Spec 0002 claimed the kit had no email verification. It did (`MustVerifyEmail` plus Fortify's `emailVerification()`). Dropping `verified` from `routes/web.php` wasn't enough: the code review agent found `/settings/security`, the 2FA page, still behind `verified`, and with mail going to the log no new user could ever reach it. Reproduced with an unverified factory user getting a 302, then verification was removed fully.
- **"The starter kits ship Pest."** They don't. The stable package installed Laravel 12 with no Fortify, and `main` ships PHPUnit. Caught by running `php artisan --version` and reading `composer.json` right after scaffolding.
- **`StratumUrl` trusted `parse_url()`.** The security audit showed it accepted `:3333\`, `:+3333`, `host.` and `999.999.999.999`. Replaced with an anchored regex on the raw string.
- **"The audit log is insert only."** Only model events guarded it, so a query builder `update()` or `delete()` went straight through. Fixed with database triggers.
- **Which rule stops a fake JPEG header.** The spec credited `finfo`. A probe showed finfo calls it `image/jpeg`; the `dimensions` rule is what rejects it.
- **Tests that couldn't fail.** The review found two (one checked config, one passed a route parameter that doesn't exist). Both were rewritten and then proved by breaking the code and watching them go red.
- **A test that expected a trailing space to be rejected.** Laravel's `TrimStrings` middleware removes it before validation runs. Caught when that one dataset case stayed green.
