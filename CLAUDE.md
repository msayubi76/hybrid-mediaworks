# CLAUDE.md — rules for the coding agent

Project: **TeamPool** (fictional take-home). Fans contribute money to a team pool, a fake
payment provider confirms payments by webhook, and an allocation run splits the pool between
members (athletes) by weight. Treat it as if it handled **real money for real users, some of
them minors**.

Stack: Laravel 12, PHP 8.2, MySQL (app), SQLite in-memory (tests), Vue 3 + Inertia.

These rules are not optional. If a rule blocks a task, stop and ask; do not work around it.

## Workflow

- Plan first, then code. Explain the plan before touching files for a new part.
- Tests first for business logic (TDD): write the failing test, then the code.
- `php artisan test` must pass before every commit. Never commit a red suite, with one exception:
  a `test:` commit that only adds the failing tests for the very next `feat:` commit (TDD).
  The `feat:` commit must turn the whole suite green.
- Small commits, one logical step each, Conventional Commits style (`feat:`, `test:`, `fix:`, `docs:`, `chore:`).
- Commits are authored by the developer's git identity. Never change git config or the author.
- At the end of each part, update `NOTES.md` (decisions, security) and `AI-LOG.md` (plan given,
  where the agent went wrong, what the developer corrected) in the same commit. Log only real
  events. Never invent mistakes or corrections.
- Do not add packages without saying why. Prefer what Laravel already ships.

## Money

- Money is **always an integer number of cents**. Column type: unsigned big integer. PHP type: `int`.
- **No floats anywhere in money math**, not even as intermediate values. No `round()`, `floor()`
  on floats, no `/` producing a float. Use `intdiv()` and `%`.
- Allocation parts must always sum exactly to the total. Assert that invariant in tests.
- Rounding rule: largest remainder method, ties broken by lowest member id. Deterministic.

## Architecture

- **Thin controllers**: validate (Form Request) → call one service method → return response.
  No business logic, no queries beyond route-model binding in controllers.
- Business logic lives in services: `app/Services/Allocation`, `app/Services/Payments`, etc.
- **Each service owns its tables.** A service never queries another service's tables directly;
  it calls that service's public method (e.g. Allocation asks Payments for the paid total).
- Statuses are **PHP backed enums** (`app/Enums`), cast on the model. No magic strings.
- Use small readonly DTOs / value objects where data crosses a boundary.
- `declare(strict_types=1);` in new PHP files. Type every parameter and return.

## Webhooks (payment provider)

- Verify `X-Signature = hex(HMAC-SHA256(raw_body, WEBHOOK_SECRET))` on the **raw body**
  (`$request->getContent()`), never on re-encoded JSON.
- Compare with `hash_equals()` only. Reject with 401 **before** any parsing, DB write or job dispatch.
- Idempotency is enforced by a **database unique constraint** on the provider event id, not by a
  "check then insert" in PHP alone.
- `refunded` is a terminal state: no event may move a contribution out of it.
- Controller responds 200 fast; processing happens in a queued job.
- Endpoint is rate limited.

## Insert-only records

- Allocation runs and lines are insert-only: blocked in the model (updating/deleting throw) **and**
  in the database (triggers for MySQL and SQLite).
- Never "mark" an old run by updating it. Superseded state is derived from a newer run's `supersedes_id`.
- Foreign keys pointing at insert-only tables use `RESTRICT`, never `CASCADE`
  (MySQL cascades do not fire triggers).

## Security

- Authorization on every route: policies or scoped queries (`$user->contributions()->...`).
  Admin actions behind admin middleware/gate. Fans only ever reach their own data.
- Every input goes through a Form Request with explicit rules.
- Every model sets `$fillable` deliberately. Never `$guarded = []`. Never put `is_admin`,
  `status`, `user_id` or amounts in `$fillable` for user-facing input.
- No raw SQL built from input. Use the query builder / Eloquent bindings.
- Unique constraints wherever a duplicate would be dangerous (event ids, contribution refs, `supersedes_id`).
- **Never log** full payloads, emails, secrets, signatures or tokens. Log ids and event types only.
- No secrets in the repo. `.env` is ignored; `.env.example` has dummy values only.

## Data sent to the browser (Inertia)

- **Never pass whole models or collections of models to `Inertia::render`.** Map to explicit
  arrays with only the fields the page needs.
- Never send: other users' data, emails (including in shared props), member weights, allocation
  amounts to fans, internal ids the page does not need.
- Every page that shows user data has a test asserting the **exact** set of prop keys.
- Use public ULIDs, not auto-increment ids, in any URL a fan can see.

## Tests

- PHPUnit. Unit tests for services, feature tests for HTTP.
- Cover the tricky cases, not only the happy path: duplicates, out-of-order events, bad
  signatures, other user's ids, invalid input, insert-only violations.
- Tests must pass from a fresh clone with no extra setup (SQLite in-memory, queue `sync`, no
  built frontend assets).
