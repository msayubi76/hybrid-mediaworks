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
