# NOTES

_Work in progress. Updated at the end of each part._

## What I built / what I skipped

- Setup: Laravel 12, MySQL for the app, SQLite in-memory for tests, Vue 3 + Inertia (minimal manual install).
- Part 1: `App\Services\Allocation\AllocationCalculator` (plain PHP, no framework), with
  `MemberWeight` (input value object), `AllocationResult` (output DTO) and `InvalidAllocationInput`.
  35 unit tests, including 500 randomized invariant checks.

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

## Security checklist

- [x] `.env` git-ignored; `.env.example` holds a dummy `WEBHOOK_SECRET` only.
- [x] Login: Form Request validation, throttled (5/min), same error for unknown email and wrong
  password (no account enumeration), session regenerated on login, invalidated on logout.
- [x] `is_admin` not mass assignable; admin actions go through the `admin` gate.
- [x] Shared Inertia props expose only the user's name and admin flag (no email, no id). Tested.
- [x] `Model::shouldBeStrict()` outside production (catches silent mass-assignment drops, N+1).

## Next steps with more time

- _TBD_

## Time spent

- _TBD (filled in by me)_
