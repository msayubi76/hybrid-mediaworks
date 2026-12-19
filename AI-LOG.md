# AI-LOG

Agent: Claude Code. Rules the agent follows: [`CLAUDE.md`](CLAUDE.md).
Short log of the plan I gave the agent, where it went wrong, and what I corrected.

## Setup and planning

- Gave the agent the assignment PDF and had it explain each part back in plain words before any
  code, so I could check it understood the traps (float rounding, raw-body HMAC, out-of-order
  events, insert-only vs. "mark superseded").
- Agent spotted that "mark the previous run superseded" conflicts with insert-only; we agreed to
  derive superseded state from the newer run's `supersedes_id` (unique) instead of an UPDATE.
- **Correction:** the agent's first explanation assumed SQLite for the insert-only triggers. I
  told it the app runs on MySQL. We settled on MySQL for the app and SQLite in-memory for tests,
  with triggers for both drivers, and `RESTRICT` foreign keys because MySQL cascades skip triggers.
- Chose Vue + Inertia with a minimal manual install over the starter kit, to avoid generated code
  I can't explain.
- Wrote `CLAUDE.md` with the money, webhook, insert-only, security and data-exposure rules before
  any feature code. Had the agent keep these log files updated per part; I review them.
- Asked that all commits use my git identity.

## Inertia + auth

- Plan given: minimal manual Inertia v3 + Vue 3 install, small session login (Form Request,
  throttled), `is_admin` flag kept out of `$fillable`, `can:admin` gate, shared props with no email.
- Inertia v3 was newer than the agent's experience, so it read the installed package source
  (middleware stub, root view component, config) before wiring it up instead of guessing the API.
- Caught by tests: the agent turned on `Model::shouldBeStrict()`, which immediately
  exposed a bug in its own code: freshly created users had no in-memory `is_admin`, so the
  shared-props code read a missing attribute. Fixed with a model `$attributes` default.
- Caught by tests: "Vite manifest not found". The suite would have broken on a fresh
  clone without `npm run build`. Fixed with `withoutVite()` in the base `TestCase`, and added
  "no built frontend assets" to the test rules in `CLAUDE.md`.

## Part 1: Allocation engine

- Plan given: test-first. Tests for the four brief examples, the rounding rules, zero/missing
  weights, validation and randomized invariants first, committed red; then the calculator.
- Before coding I made the gap decisions myself (missing weight = 0, integer-only weights,
  duplicate ids rejected, overflow throws) after the agent listed what the brief leaves open.
- Inconsistency caught: the agent's own `CLAUDE.md` said "never commit a red suite",
  which contradicts the test-first commit we agreed. The rule now has an explicit TDD exception
  (a red `test:` commit only right before the `feat:` commit that turns it green).
- Implementation passed all tests on the first run. To check the tests were not too weak, the
  agent deliberately broke the code twice and re-ran: tie-break by highest id instead of lowest
  (7 tests failed), and skipping the leftover-cent step (10 failed). Then restored it.
- Agent's own checklist for the code: no float anywhere (`intdiv`/`%` only), overflow guards before
  the multiplication and the weight sum, `fromArray` rejects `2.0` and `"2"` (not cast).

## Part 2: Payment webhook

- Plan given: schema commit first (pools, members, contributions, status enum), then failing
  feature tests (the four the brief requires plus raw-body signature, empty secret, job retry,
  amount mismatch, unknown contribution, invalid payloads, rate limit, log hygiene), then code.
- Gap decisions proposed by the agent (amount must match exactly, unknown contribution recorded
  and ignored, unknown type is 422, empty secret rejects everything); listed in NOTES.md for my review.
- **Agent mistake:** while checking the migrations on SQLite, the agent ran
  `migrate:fresh --database=sqlite`, which used the MySQL database name `teampool` as a file path
  and created a 118 KB SQLite file in the project root. It got into the schema commit. The agent
  noticed it in `git status` before pushing and removed it from the commit.
- Implementation passed all tests on the first run. To check the tests, the agent broke three
  safety checks and re-ran: allow `refunded → paid` (3 tests failed), sign re-encoded JSON instead
  of the raw body (1 failed), plain `insert` instead of `insertOrIgnore` (1 failed). Then restored.
- Not yet verified on MySQL (server not running at the time); tests ran on SQLite.

## Part 3: Insert-only allocation runs

- Plan given: two test-first rounds. First the insert-only storage (model, query builder and raw SQL
  attempts must all fail; one correction per run; unique sequence; restricted deletes), then the run
  service, admin endpoints and console commands.
- Design agreed in planning: superseded state is derived from the newer run's `supersedes_id`
  instead of updating the old run, since an UPDATE would break the insert-only rule.
- **Agent mistake (test):** one test used `$line->update([...])`. With an empty `$fillable` that
  throws a mass-assignment error before the insert-only guard runs, so the test passed for the
  wrong reason. Changed it to `forceFill()->save()` so it checks the insert-only guard itself.
- Agent added things the brief did not ask for: an `InsertOnlyBuilder` (query-builder `update()`
  and `delete()` skip model events, so the model guard alone would miss them), a per-pool `sequence`
  with a unique index (so two first runs cannot both exist), and a pool row lock during creation.
- Mutation checks by the agent: counting refunded contributions in the total (3 tests failed),
  dropping the "correction needs a reason" rule (2 failed). Restored afterwards.
- Verified on the real database: the agent started XAMPP's MariaDB 10.4, ran the migrations, checked
  the 4 triggers exist, and ran the full suite (112 tests) against it. All passed.
- **My correction:** the agent put the `InsertOnlyViolation` exception in `app/Models`, which
  should hold only models. I had it moved to `app/Http/Exceptions`. Same for the `InsertOnly`
  trait: moved from `app/Models/Concerns` to `app/Http/Traits`, and `InsertOnlyBuilder` to
  `app/Http/Builders`.

## Part 4: Contributor page

- Plan given: failing tests first for own-data-only, exact prop keys, an HTML leak check, and URL
  tampering (another fan's reference, an internal numeric id, junk input); then the DTO, the scoped
  service methods, the controller and the Vue pages.
- Gap decisions proposed by the agent (listed in NOTES.md for my review): pending contributions are
  hidden, "date" is the contribution date, a detail page was added so the URL-tampering rule has a
  URL to tamper with.
- Implementation passed all tests on the first run. Mutation checks by the agent: removing the
  `user_id` filter from the detail query (1 test failed: the URL-tampering test), and sending whole
  `Contribution` models with their pool to the page (4 failed). Restored afterwards.

## Seeder and README

- Plan given: demo data the brief asks for, then a README a reviewer can follow, then actually
  follow it from a fresh clone (composer install, `.env`, migrate + seed on MariaDB, tests, server,
  queue worker, signed webhook, allocation commands, a raw `UPDATE` against the trigger).
- **Agent mistake caught by that run:** the README's PowerShell webhook example passed the JSON body
  to `php -r` as an argument. Windows PowerShell 5.1 strips the double quotes from native-command
  arguments, so the signature was computed over `{id:...}` instead of the real body and every
  request got 401. Replaced it with a native .NET `HMACSHA256` call and re-ran: 200, duplicate
  ignored (one job queued), bad signature 401, contribution became `paid`. The bash/openssl version
  was checked to produce the same signature as PHP.
- The run also showed the login page returns 500 until `npm run build` has been done (the clone
  skipped it). Expected, and the README lists the build step; tests do not need it.

## Final review

- Plan given: automated checks first (Pint, `composer audit`, `npm audit`, route list with
  middleware, strict types, float use in money code), then a manual pass against the CLAUDE.md
  rules (fillable, logging, queries in controllers, raw SQL, data sent to the browser).
- **Agent-introduced issue found:** the route list showed `/_inertia/devtools/entries`. Inertia v3
  ships devtools that switch on whenever `APP_ENV=local` and, in local, let any visitor read every
  recorded request with its page props. The agent had installed Inertia without checking its
  defaults. Fixed by publishing `config/inertia.php` with devtools off by default; the test runs in
  the local environment and was confirmed to fail with the package default. Nothing had been
  recorded on disk or committed.
- **Gap found:** the webhook failed closed on an empty secret but accepted the public placeholder
  from `.env.example`. Failing test first, then the fix.
- Smaller fixes: the two allocation console commands queried the `Pool` model directly instead of
  going through `PoolService`; `routes/webhooks.php` lacked `strict_types`; Pint reformatted
  imports in 16 files. Audits found no vulnerabilities.
