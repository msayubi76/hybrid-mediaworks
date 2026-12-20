# NOTES

## What I built / what I skipped

- Setup: Laravel 12, MySQL for the app, SQLite in-memory for tests, Vue 3 + Inertia (minimal manual install).
- Part 1: `App\Services\Allocation\AllocationCalculator` (plain PHP, no framework), with
  `MemberWeight` (input value object), `AllocationResult` (output DTO) and `InvalidAllocationInput`.
  35 unit tests, including 500 randomized invariant checks.
- Part 2: `POST /webhooks/payments` → `VerifyWebhookSignature` middleware → `PaymentWebhookRequest`
  → `PaymentWebhookController` → `PaymentService::receiveWebhook()` (store + queue) →
  `ProcessPaymentEvent` job → `PaymentService::processEvent()`. 22 feature tests + enum transition tests.
- Part 3: `AllocationRunService` (create, current, history, reproduce), insert-only `AllocationRun`
  and `AllocationLine`, admin JSON endpoints `GET|POST /admin/pools/{pool}/allocation-runs`, and
  artisan commands `allocation:run {pool} [--reason=]` and `allocation:history {pool}`.
  Whole suite also verified against MariaDB 10.4 (XAMPP), not only SQLite.
- Part 4: "My contributions" (`GET /contributions`) and a detail page (`GET /contributions/{reference}`),
  Vue + Inertia, backed by `PaymentService::contributionsForFan()` / `contributionForFan()`.
- Demo seeder (1 pool, 3 members weighted 1/1/2, 2 fans, 1 admin, contributions in every status,
  fixed references for the README webhook example) and a README covering setup, demo accounts and
  how to try each part. The README steps were run end to end from a fresh clone on MariaDB.

Skipped on purpose:

- **Admin UI for allocation runs.** Runs are created and viewed through the admin JSON endpoint
  and the artisan commands; the brief asks for "an endpoint or command".
- **Sign-up and checkout.** Fans cannot register or start a payment in the app; the seeder creates
  accounts and contributions, and payments arrive only by webhook from the (fake) provider.
- **Webhook replay protection.** The brief's signature covers only the body, with no timestamp, so
  an old signed event could be re-sent. Re-sending the same event is harmless (idempotent); a
  signed timestamp with a short window is listed under next steps.
- **Pagination on "My contributions".** Not needed at demo size; needed once a fan has hundreds of rows.

## Key decisions

- **Database: MySQL for the app, SQLite in-memory for tests.** Reviewers run `php artisan test`
  from a fresh clone; SQLite in-memory needs zero setup. Anything database-specific (insert-only
  triggers) is written for both drivers so the same guarantees are tested.
- **Frontend: minimal manual Inertia + Vue install** instead of the official starter kit, to keep
  only code we wrote and can explain. Design is not judged.

### Rounding (Part 1)

- **Largest remainder method, integer-only.** Each member gets `intdiv(total * weight, sumW)`;
  the remainder is `(total * weight) % sumW`. Remainders all share the denominator `sumW`, so
  comparing the integer remainders is the same as comparing the fractional parts, with no floats.
- Leftover cents (always fewer than the number of members) go one each to the largest remainders;
  ties go to the lowest member id. Input order never matters, so a run is reproducible from its snapshot.
- Rules I chose where the brief was silent:
  - Missing weight = 0. The equal split only applies when *every* weight is 0 or missing.
  - Weights must be real integers. `1.5`, `2.0` and `"2"` are rejected rather than silently
    rounded or cast, because a weight changes who gets money.
  - Duplicate member ids are rejected (the tie-break needs unique ids).
  - Total 0 is valid (everyone gets 0). No members returns an empty result, as the brief says;
    callers that store money (Part 3) must refuse to create a run with no members, so the cents are not lost.
  - Overflow: if `total * weight` or the weight sum would exceed `PHP_INT_MAX` (PHP would silently
    turn it into a float), the calculator throws instead of returning a wrong amount.
- Known property: largest remainder can show the "Alabama paradox" (adding a member can change
  others' leftover cents). Acceptable here: deterministic and within one cent of the exact share.

### Webhooks (Part 2)

- **Signature:** `hash_hmac('sha256', $request->getContent(), secret)` on the raw bytes, compared
  with `hash_equals`. Checked in middleware before validation, storage or dispatch. An empty
  `WEBHOOK_SECRET` rejects everything (fail closed), otherwise anyone could sign with `''`.
- **Idempotency:** `webhook_events.event_id` has a unique index; the event is stored with
  `insertOrIgnore`, and the job is queued only when the row was actually inserted. Two
  simultaneous deliveries of the same event cannot both insert, so it is processed once. Duplicates
  still get `200` so the provider stops retrying.
- **Job retries:** the job carries only the event id. `processEvent()` locks the event row and
  skips it if `processed_at` is set, so a retried job applies nothing twice.
- **Out of order:** statuses are a small state machine in `ContributionStatus::canTransitionTo()`:
  `pending → paid`, `pending → refunded`, `paid → refunded`. `refunded` is terminal, so a refund
  that arrives first wins and a late success is recorded as `ignored`. The contribution row is
  locked (`lockForUpdate`) while the transition is applied.
- **Fast 200:** the controller only validates, inserts one row and queues a job.
- Rules I chose where the brief was silent:
  - Event amount must equal the contribution amount; otherwise outcome `amount_mismatch` and
    nothing changes (no partial payments or partial refunds).
  - Unknown contribution reference: answer 200, store outcome `unknown_contribution`, change nothing.
  - Unknown event type or malformed body (signed): `422`. Amounts must be real JSON integers
    (`integer:strict`), so `"100"` and `100.0` are rejected.
  - Each event's outcome (`applied`, `ignored`, `unknown_contribution`, `amount_mismatch`) is
    stored for support and auditing. The raw payload is never stored or logged.
- Routes live in `routes/webhooks.php`, outside the `web` group: no session, cookies or CSRF.
  Errors there always render as JSON.

### Insert-only runs (Part 3)

- **Two layers.** Application: the `InsertOnly` trait throws on the model `updating`/`deleting`
  events, and swaps in an `InsertOnlyBuilder` that throws on query-builder `update`, `delete`,
  `increment`, `upsert`, `touch`, `truncate` and friends (those skip model events). Database:
  `BEFORE UPDATE` and `BEFORE DELETE` triggers on both tables abort the statement, so a script, a
  console session or a bug that bypasses Eloquent is still stopped.
- **Why triggers:** they are the only database-native way to forbid UPDATE/DELETE for every client
  on MySQL/MariaDB and SQLite. The migration writes MySQL syntax (`SIGNAL SQLSTATE '45000'`) or
  SQLite syntax (`RAISE(ABORT)`) depending on the driver, so the tests exercise the real guarantee.
  In production I would also give the app's DB user only `SELECT, INSERT` on these tables.
- **Gaps triggers do not cover:** `TRUNCATE` and `DROP` (DDL, no row triggers). Covered by the
  grants above, not by this repo.
- **`RESTRICT` foreign keys only:** MySQL cascading actions do not fire triggers, so a cascade could
  silently delete lines. Pools, members and users referenced by a run cannot be deleted.
- **Superseded without an UPDATE:** a run is superseded when another run's `supersedes_id` points at
  it. `supersedes_id` is unique (a run can be corrected once, history is a single chain) and
  `(pool_id, sequence)` is unique (no two runs in the same slot). Creating a run locks the pool row,
  so two admins clicking at once are serialised; the unique indexes are the backstop.
- **Correction flow:** creating a run for a pool that already has one automatically supersedes the
  current run and requires a reason. Only paid contributions are summed (refunded and pending excluded).
- **Snapshot:** each run stores `{method, total_cents, members: [{id, name, weight}]}`.
  `reproduce()` recomputes from the snapshot, not today's data, and a test changes a member's
  weight afterwards to prove it. Member names shown in history come from the snapshot too.
- **Service boundaries:** `AllocationRunService` gets the paid total from
  `PaymentService::paidTotalForPool()` and members from `PoolService::memberWeights()`; it never
  reads `contributions` or `members` directly.
- A pool with no members is rejected (nothing stored), so cents are never allocated to nobody. A
  pool with members but no paid money gets a valid zero run.
- Admin endpoints are JSON only (no admin UI); `POST` is throttled to 10/min. Runs created from the
  console have no `created_by_user_id` (shell access = trusted operator).

### Contributor page (Part 4)

- **Only allowed fields:** the service returns a `ContributionSummary` DTO whose `toArray()` is the
  exact browser shape: `reference, pool_name, amount_cents, date, status`. No model is passed to
  Inertia. The query itself selects only the columns needed.
- **Scoped queries, not checks after loading:** both service methods filter by `user_id` in SQL,
  so another fan's row is never even loaded. Another fan's reference and a non-existent reference
  both return 404, so the response does not reveal that the reference exists.
- **No guessable ids:** URLs use the public reference (`c_` + ULID). The route only matches that
  format, so `/contributions/17` (an internal id) or junk input is a 404 before any query.
- **Tests:** exact top-level prop keys (`errors`, `auth`, `contributions`) and exact row keys; the
  rendered HTML (which embeds the Inertia page JSON) contains no emails, no other fan's reference
  or amount, no allocation amount, no member name or weight, and no `id`/`user_id`/`pool_id` keys.
  Changing the URL to another fan's reference is tested.
- Rules I chose where the brief was silent:
  - The page lists **paid and refunded** contributions only, as the brief's status list says.
    Pending ones (payment not confirmed) are hidden, on the list and the detail page.
  - "Date" is the date the contribution was made (`created_at`). It always exists, unlike
    `paid_at`, which is empty when a refund arrived before the success event.
  - `pool_name` comes from `PoolService::namesByIds()`, not a join on the pools table.
- Amounts are formatted in the browser with integer math (`resources/js/utils/money.js`), no floats.

## Security checklist

- [x] `.env` git-ignored; `.env.example` holds a dummy `WEBHOOK_SECRET` only.
- [x] Login: Form Request validation, throttled (5/min), same error for unknown email and wrong
  password (no account enumeration), session regenerated on login, invalidated on logout.
- [x] `is_admin` not mass assignable; admin actions go through the `admin` gate.
- [x] Shared Inertia props expose only the user's name and admin flag (no email, no id). Tested.
- [x] `Model::shouldBeStrict()` outside production (catches silent mass-assignment drops, N+1).
- [x] Webhook: raw-body HMAC, `hash_equals`, 401 before any processing, fail closed on empty secret.
- [x] Webhook rate limited (60/min per IP), counted before the signature check.
- [x] Unique constraints on `webhook_events.event_id` and `contributions.reference`.
- [x] `Contribution` and `WebhookEvent` have empty `$fillable`: money, owner and status never come
  from input. Foreign keys `RESTRICT` deletes.
- [x] Logs carry event id, type and outcome only. A test asserts the signature, secret, amount and
  user email never reach the logs. Rejected signatures log the caller IP for abuse tracing.
- [x] Admin run endpoints behind `auth` + `can:admin`, checked again in the Form Request. Tested
  for fan (403) and guest (redirect).
- [x] Insert-only enforced in app and database; unique `supersedes_id` and `(pool_id, sequence)`.
- [x] Fans only reach their own contributions: queries scoped by `user_id`, public references in
  URLs, route pattern rejects anything else. URL tampering tested.
- [x] Minimal data to the browser: explicit DTO arrays, exact-keys tests, HTML leak test.
- [x] Webhook also fails closed while `WEBHOOK_SECRET` still holds the public placeholder from
  `.env.example` (found in the final review; tested).
- [x] Inertia v3 devtools forced off in `config/inertia.php`. The package default turns them on
  whenever `APP_ENV=local` and serves recorded requests, page props included, to any visitor at
  `/_inertia/devtools/entries` (found in the final review; tested).
- [x] `composer audit` and `npm audit`: no known vulnerabilities. Code style: Laravel Pint.
- [ ] With more time: replay protection. The brief's signature does not cover a timestamp, so an
  old signed event could be replayed; idempotency makes replaying the *same* event harmless, but a
  signed timestamp header with a 5-minute window would be the proper fix.
- [ ] With more time: allow-list the provider's IP ranges; alert on repeated 401s.

## Next steps with more time

- Signed timestamp on webhooks (replay window) and an alert on bursts of 401s.
- Reconciliation job: compare our contribution statuses with the provider's API daily, so a lost
  webhook cannot leave a payment `pending` forever.
- Admin UI for allocation runs (today: JSON endpoint and console commands only), with a diff view
  between a correction run and the run it supersedes.
- Pagination on "My contributions" once a fan can have hundreds of rows.
- Per-contribution currency if pools ever accept more than one currency (today: one implied currency).
- CI pipeline: run the suite on both SQLite and MySQL, plus Pint and the audits.

## Time spent

- About 5 hours (planning, building with the agent, reviewing and testing).
