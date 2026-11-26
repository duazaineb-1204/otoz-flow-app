# Agent harness

How Claude Code is set up to build OTOZ Flow: five subagents, guardrail
hooks, project MCP servers and the work loop. The loop itself is in
`CLAUDE.md` ("How to work"); the reasons are in `DECISIONS.md` (D7).

Everything here takes effect when Claude Code is **started in
`C:\Projects\otoz-ops\otoz-flow-app`** (that is where `.claude/` and
`.mcp.json` live).

## Agents (`.claude/agents/`)

| Agent | Model | Tools | Can change |
| --- | --- | --- | --- |
| `architect` | sonnet | Read, Grep, Glob | nothing |
| `backend-dev` | opus | Read, Grep, Glob, Edit, Write, Bash | `app/`, `database/`, `routes/`, `tests/` |
| `frontend-dev` | opus | Read, Grep, Glob, Edit, Write, Bash | `resources/` |
| `qa-tester` | sonnet | Read, Grep, Glob, Bash, Playwright browser | nothing (read-only shell) |
| `reviewer` | opus | Read, Grep, Glob, Bash | nothing (read-only shell) |

- Claude picks an agent from its `description`; you can also ask for one
  by name ("use the reviewer").
- Edit scopes are enforced, not just written in the prompt: each
  developer agent has a `PreToolUse` hook in its frontmatter that runs
  `.claude/hooks/scope-guard.cjs` with its allowed folders. qa-tester and
  reviewer have a hook (`readonly-bash.cjs`) that refuses shell commands
  that write files or change git state.

### The loop

architect → backend-dev and frontend-dev → qa-tester → reviewer → fix loop
(at most 3) → commit only after `ci:check` passes and the reviewer says
`APPROVE`. After 3 failed loops: stop, no commit, write the blocker in
`DECISIONS.md`.

## Guardrails (`.claude/settings.json`)

Two layers: **deny rules** (permissions) for the plain cases, and
**PreToolUse hooks** that also catch the same actions in other spellings
(PowerShell, `git -C`, relative paths, MCP queries).

| Guardrail | Deny rules | Hook |
| --- | --- | --- |
| `C:\Projects\otoz-ops\otoz-ops` and `C:\Projects\otoz-ops\artifact` are read-only | `Edit`/`Write`/`MultiEdit`/`NotebookEdit` on both paths | `guard.cjs`: edits there, and shell commands that write there (rm, mv, cp, redirects, `sed -i`, installs, `git -C … commit` …) |
| No `git push`, no force flags | `Bash(git push…)`, `Bash(git * --force*)`, `Bash(git reset --hard*)` | `guard.cjs`: `push`, `--force`, `--force-with-lease`, `-f` (e.g. `checkout -f`, `clean -fd`, `branch -f`), `reset --hard` |
| No reading or printing `.env` | `Read(./.env)` and variants, `cat .env`, `printenv` | `guard.cjs`: Read of `.env*` (except `.env.example`), shell reads (`cat`, `grep`, `Get-Content` …), `printenv`, `env:` listings |
| Only the local `otoz_flow` database | none | `guard.cjs`: `mysql`/`mysqldump` naming another database or none, `USE x`, `DATABASE x`, `x.table`, `DB_DATABASE=x`, a non-local `DB_HOST`/`-h`, and MySQL or Boost MCP queries on another schema |
| `ci:check` before every commit | none | `ci-before-commit.cjs`: on `git commit`, runs `composer run ci:check` (up to 15 min) and refuses the commit if it fails, showing the last lines |

A refused tool call gets exit code 2 and the reason on stderr, which
Claude sees and reports.

**Run the checks:** `php scripts/ci-check.php` is the one command for
people and agents (it runs `composer run ci:check`, finding Composer
itself). It is on the allow-list in `.claude/settings.json`, which takes
effect once you trust the folder in Claude Code.

**Test the guardrails** (no Claude needed, 43 checks):

```bash
node .claude/hooks/test-guardrails.cjs
```

## MCP servers (`.mcp.json`)

| Server | What for | Command |
| --- | --- | --- |
| `laravel-boost` | Laravel docs search, schema, read-only queries, logs, last error | `php artisan boost:mcp` (Composer dev dependency `laravel/boost`) |
| `playwright` | qa-tester's browser | `npx -y @playwright/mcp@0.0.86 --isolated` |
| `mysql` | read-only SQL on the local `otoz_flow` | `npx -y @benborla29/mcp-server-mysql@2.0.9` as user `otoz_flow_ro`; insert, update and delete switched off |

Before first use:

1. Create the read-only MySQL user (SQL in `DECISIONS.md` D7; run it
   yourself as MySQL root) and set its password in your environment:
   `setx OTOZ_FLOW_RO_PASSWORD "your-password"` (new terminals only).
2. Start `claude` in `otoz-flow-app` and approve the three servers when
   asked (or with `/mcp`). They are listed in your local, uncommitted
   `.claude/settings.local.json`.

**Check they connect:**

```powershell
claude mcp list
node .claude/hooks/check-mcp.cjs
```

`claude mcp list` shows each server as connected once approved.
`check-mcp.cjs` starts each server, does the MCP handshake and prints its
tools, without Claude.

## Adding a new agent

1. Create `.claude/agents/<name>.md`:

   ```markdown
   ---
   name: <name>
   description: When Claude should use it, in one or two sentences. Be specific; this is how it is chosen automatically.
   tools: Read, Grep, Glob            # only what it needs
   model: sonnet                      # sonnet for planning/checking, opus for writing code or reviewing
   hooks:                             # optional: enforce a scope
     PreToolUse:
       - matcher: "Edit|Write|MultiEdit|NotebookEdit"
         hooks:
           - type: command
             command: node "$CLAUDE_PROJECT_DIR/.claude/hooks/scope-guard.cjs" <folder> <folder>
   ---

   The agent's instructions: what to read, what to do, what to return.
   ```

2. If it writes code, give it a `scope-guard.cjs` hook; if it only
   inspects, give it `readonly-bash.cjs` on `Bash`.
3. Add it to the loop in `CLAUDE.md` if it has a fixed place there.
4. Add a check to `.claude/hooks/test-guardrails.cjs` if it has a new
   scope, run the script, and record the decision in `DECISIONS.md`.
5. Restart Claude Code (agents load at start-up), then `/agents` lists it.
