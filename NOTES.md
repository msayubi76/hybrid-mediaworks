# NOTES

_Work in progress. Updated at the end of each part._

## What I built / what I skipped

- Setup: Laravel 12, MySQL for the app, SQLite in-memory for tests, Vue 3 + Inertia (minimal manual install).
- Part 1: `App\Services\Allocation\AllocationCalculator` (plain PHP, no framework), with
  `MemberWeight` (input value object), `AllocationResult` (output DTO) and `InvalidAllocationInput`.
  35 unit tests, including 500 randomized invariant checks.
- Part 2: `POST /webhooks/payments` → `VerifyWebhookSignature` middleware → `PaymentWebhookRequest`
  → `PaymentWebhookController` → `PaymentService::receiveWebhook()` (store + queue) →
  `ProcessPaymentEvent` job → `PaymentService::processEvent()`. 22 feature tests + enum transition tests.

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
- [ ] With more time: replay protection. The brief's signature does not cover a timestamp, so an
  old signed event could be replayed; idempotency makes replaying the *same* event harmless, but a
  signed timestamp header with a 5-minute window would be the proper fix.
- [ ] With more time: allow-list the provider's IP ranges; alert on repeated 401s.

## Next steps with more time

- _TBD_

## Time spent

- _TBD (filled in by me)_
