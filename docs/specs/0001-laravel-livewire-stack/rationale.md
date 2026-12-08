# 0001. Rationale: Laravel 13 monolith with the Livewire starter kit

## Context

The brief asks for a Laravel 11 or newer app, built in three to four hours, where a signed in user manages their own mining machines. Grading leans on security: TOTP 2FA, ownership checks, pool URL validation, a rate limited pool endpoint, an audit log of every pool change, and an upload that can never run as PHP. Two feature tests must prove ownership and the fake image case.

Fixed constraints: Laravel 13 on PHP 8.4 locally (Homebrew `php@8.4`; 8.6 emits framework deprecations) and in production (spec 0005), SQLite for local and tests, Pest, intervention/image v4 with GD, a custom insert only audit table, and avatars on a private disk served through a controller. There is one developer, one user role, no tenants, no scale target, and no live deployment (Part 3 is a write up only). The reviewer must be able to clone and run it with no external accounts.

Left undecided, every slice would pick its own folder layout, refusal code and limits, and the Part 2 "fixed version" could drift from the real code.

## Options considered

### Option 1: Laravel 13 + Livewire starter kit, plain controllers for app features

Kit provides Fortify auth, 2FA and settings in Livewire; miners and avatars are controllers, form requests and a policy.

**Pros**:
- 2FA with confirmation and recovery codes for free.
- Security rules land in standard Laravel places a reviewer scans quickly.

**Cons**:
- Mixed UI styles (Livewire settings pages, Blade miner pages).
- Node build step only to render the layout.

### Option 2: Laravel 13 + Livewire starter kit, everything in Livewire components

Miners and avatar upload as Livewire components too.

**Pros**:
- One uniform UI style.

**Cons**:
- All actions go through `/livewire/update`, so "rate limit the endpoint" needs limiter calls inside component methods instead of route middleware.
- Tests use Livewire's test helper rather than plain HTTP requests, which reads less directly as proof for a reviewer.

### Option 3: Bare Laravel 13 + Fortify installed by hand, Blade only, no starter kit

**Pros**:
- No Livewire, Flux or Node; smallest dependency tree.

**Cons**:
- You write every auth and 2FA view (enable, QR code, confirm, challenge, recovery codes) yourself, eating most of the time budget for no grading gain.

## Rationale

The time budget and the security weighting decide it. Option 3 spends the hours on auth screens instead of the graded parts. Between Options 1 and 2, the brief speaks in HTTP terms (an endpoint, rate limiting it, the Part 2 controller methods), so plain controllers keep the real code and the code review fix identical in shape, and the two required proofs become simple HTTP feature tests. The cost is a mixed UI, which matters little in a backend focused take home.

On refusal: a scoped query returning 404 was the runner up. It hides existence, but miner ids are sequential so existence is not secret, and the explicit policy is the clearer artifact for a reviewer and matches the `laravel-security` rule to authorize with policies.

On rate limits: 10 per minute per user stops scripted pool flipping while never touching a human editing a few miners; keying by user id (not IP) avoids grouping users behind one network, as the `laravel-security` rules warn.
