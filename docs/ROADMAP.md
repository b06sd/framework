# Roadmap

Where Trunk is, what happens in the next 2-4 weeks, and what the rest of the year looks like. This is a living plan, not a promise: each "Now" block gets re-decided when it's actually reached, and dates are relative to when a block starts, not fixed calendar dates.

**Decisions this roadmap assumes** (yours, made 2026-09-25 — revisit them here if they change):
* Trunk stays **0.x through the rest of this year**. No API freeze is planned; `UPGRADE.md` keeps recording breaking changes in minor releases.
* Trunk stays a **personal framework** for now: no `CONTRIBUTING.md`, no docs site, no community channel this year. Docs keep being written for you and future-you.
* Priority is **fixing and finishing what exists** over starting new capabilities, until the current cleanup is done.

## Where we are (v0.2.1, 2026-12-30)

* **Published**: `trunkphp/framework` v0.2.1 on Packagist. CI (quality, lowest-deps, real-install, real-browser, on PHP 8.4 and 8.5) is green on the release commit, and an upgrade from 0.2.0 through Packagist was checked in a clean directory.
* **Capabilities** (23): `http`, `logging`, `diagnostics`, `tusk`, `mvc`, `validation`, `console`, `cache`, `database`, `orm`, `queue`, `schedule`, `pipeline`, `mail`, `storage`, `pdf`, `rate-limit`, `observability`, `auth`, `jwt`, `api-tokens`, `health`, `openapi`.
* **Shipped since v0.1.3**: pipelines and log levels per category (0.1.4); mail, password reset and email verification, storage, PDF, exact decimals, row locking, composite keys and change listeners in the ORM (0.1.5); JWTs, API token pages, OpenAPI, validated handler parameters, strict input and `UserError` (0.2.0). 0.2.0 and 0.2.1 also fixed twelve issues found by building a real application (ServikQ) on Trunk. Details are in `CHANGELOG.md`.
* **Deliberately not built**: remember-me, two-factor, signing in through OAuth/OIDC, WebAuthn, additional queue drivers, job batches/chains, payload encryption, polymorphic relations, database-backed validation rules, an OpenTelemetry SDK adapter, Docker support.
* **Never verified**: behaviour under a real production stack (php-fpm+nginx, FrankenPHP, RoadRunner; everything so far has run under PHP's built-in server); Firefox and Safari (the browser suite only drives Chrome); performance on hardware other than the one laptop everything was benchmarked on.

## Now: pick the next block

The 0.2 block is closed. One item is still open from the v0.1.3 cleanup and needs a decision before the next block starts:

1. **Verify a real production deploy once**, at least minimally: php-fpm behind nginx (or FrankenPHP) serving a built project, confirming `HEAD` has no body, security headers are present, and the generic-error behaviour holds outside `php -S`. Skipped this block for lack of the infrastructure locally; still open.

Then re-read the list below with fresh eyes and pick what's next.

## Rest of the year: candidate capabilities, revisited each quarter

Because the goal is "stay 0.x, keep building" without a fixed 1.0 deadline, this section is a **prioritized backlog**, not a committed schedule. When the "Now" block above finishes, come back here, re-read this list with fresh eyes, and pick what's next — the order below is a starting recommendation based on what unblocks the most, not a fixed sequence.

**Worth doing, no hard dependency:**
* **A second queue driver** (Redis is the obvious first choice) — proves the `Driver` interface generalizes past the database driver, and matters if a real project ever needs it.
* **Auth: 2FA (TOTP)** — self-contained, no external dependency beyond a TOTP algorithm; remember-me cookies are a smaller version of the same session work.

**Lower priority / opportunistic:**
* Signing in through OAuth/OIDC, and WebAuthn (bigger surface, no immediate need signalled).
* Job batches/chains, payload encryption for the queue.
* An OpenTelemetry SDK adapter package (the seams already exist: `Tracer`, `Metrics`).

**Ongoing, not a milestone:** every capability that already exists keeps getting the same treatment the last review gave — fuzz and adversarial tests, measure, fix only what a failing test or a measurement justifies. Revisit `docs/HARDENING_REPORT.md`-style passes for `auth`, `orm`, `queue`, `validation` on a loose cadence (e.g., whenever a capability hasn't been touched in a while and something changed around it).

## What stays off this roadmap this year

Per the audience decision above: `CONTRIBUTING.md`, a docs site, community channels, and any external-adoption polish (badges, comparison pages, a project website). None of this blocks using Trunk yourself; revisit only if the "stays mine for now" decision changes.

## How this gets tracked

* This file is the single source of truth for "what's next" — update it at the end of each block rather than letting the plan live only in chat history.
* A block ends with a release (v0.1.3, v0.1.4, ...) or a deliberate "not now" decision, never silently.
* If a "Now" block's scope changes mid-way (a review turns up something bigger), that's a reason to update this file, not to quietly expand the block.
