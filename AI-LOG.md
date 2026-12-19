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
