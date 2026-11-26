# CLAUDE.md (otoz-flow-app)

The parent `C:\Projects\otoz-ops\CLAUDE.md` also applies: the stack, and
the rule that `C:\Projects\otoz-ops\otoz-ops` and
`C:\Projects\otoz-ops\artifact` are read-only references. This file adds
how work is done in this app. The harness itself is described in
`HARNESS.md`; decisions go in `DECISIONS.md`.

## Ground rules

- Only the local MySQL database `otoz_flow`. Never the shared otoz
  database. Tests use SQLite in memory.
- Never read or print `.env`; use `.env.example` for variable names.
- Never push. Never use git force flags or `git reset --hard`.
- Every feature is full-stack: migration, model, validation, action,
  authorization, route, page, en + ja strings, tests.
- `composer run ci:check` must pass before every commit (a hook runs it
  and refuses the commit otherwise).

## How to work

For every PLAN.md step (or any feature request), run the agents in
`.claude/agents/` in this order:

1. **architect** turns the step into backend and frontend tasks with
   acceptance criteria, says whether they are independent, and writes the
   QA checklist.
2. **backend-dev** (edits `app/`, `database/`, `routes/`, `tests/`) and
   **frontend-dev** (edits `resources/`) build their tasks. Run them in
   parallel only when the architect says the tasks are independent and
   the user has not asked for one agent at a time; otherwise backend
   first, then frontend with the backend's report.
3. **qa-tester** runs `composer run ci:check` and clicks through the
   checklist in English and 日本語, and returns a bug list.
4. **reviewer** reads the diff and returns `APPROVE` or `FIXES`.
5. **Fix loop**: send the bugs and fixes back to the developer agent that
   owns the file, then qa-tester and reviewer again. **At most 3 fix
   loops.** If it is still not approved after the third, stop, do not
   commit, and write the blocker in `DECISIONS.md` (what is wrong, what
   was tried, what is needed).
6. **Commit** only after `composer run ci:check` passes and the reviewer
   returned `APPROVE`. One commit per step, message starting with the
   step number.

The main session orchestrates: it passes each agent's report to the next
and does not write feature code itself.
