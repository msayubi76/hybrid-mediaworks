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

## Next steps with more time

- _TBD_

## Time spent

- _TBD (filled in by me)_
