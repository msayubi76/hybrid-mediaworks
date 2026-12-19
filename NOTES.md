# NOTES

_Work in progress. Updated at the end of each part._

## What I built / what I skipped

- Setup: Laravel 12, MySQL for the app, SQLite in-memory for tests, Vue 3 + Inertia (minimal manual install).

## Key decisions

- **Database: MySQL for the app, SQLite in-memory for tests.** Reviewers run `php artisan test`
  from a fresh clone; SQLite in-memory needs zero setup. Anything database-specific (insert-only
  triggers) is written for both drivers so the same guarantees are tested.
- **Frontend: minimal manual Inertia + Vue install** instead of the official starter kit, to keep
  only code we wrote and can explain. Design is not judged.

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
