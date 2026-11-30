# Decisions

Decisions made while finishing and hardening OTOZ Flow, newest item last.
Each entry says what was decided and why, so a later reader can disagree
with the reason rather than guess it.

## D1. Reversed payments and payment history

- **One history table, `payment_events`.** Every payment set by hand, every
  reversal and every resolution is one row: kind (`payment`, `reversal`,
  `resolved`), status before and after, share paid after, reason, who and
  when. Rows are never edited or deleted. The activity log gets a matching
  entry, so the Activity tab tells the same story.
- **People record reversals; nothing applies them automatically.** The
  design says "KurumaBook never applies a reversal by itself", and there is
  no ledger integration in this app. Finance records the reversal with the
  share still paid (0–99 %) and a reason (for example the ledger reference).
- **Reversal at any stage, not only at Finance.** A reversal usually
  arrives after Finance is done (the car is at BL Release or later), so
  reverse and resolve work on any active car. Closed cars are refused,
  through the same `update` car policy as every other change.
- **The hold.** Only a reversal after **Fully Paid** opens a hold
  (`reversal_open_at` on the finance row). While it is open:
  - a critical "Payment reversed" alert goes to everyone (alert preferences
    still apply);
  - BL Release shows the blocker "Payment reversed: resolve before BL
    Release" and cannot be completed. This blocker replaces "Waiting for
    full payment", so the reason is clear;
  - the drawer shows the design's red banner on every stage, and Finance
    chase shows one banner per car with "Open car".

  A reversal of a part payment changes the share and is recorded, but opens
  no hold, because BL Release is already blocked until Fully Paid.
- **Resolving.** "Paid again" sets Fully Paid (by hand, with the reason) and
  lifts the hold. Setting Fully Paid by hand at Finance lifts it too.
- **If the BL is already out**, the app cannot pull it back. The banner
  tells people to check that and agree the next step with Finance, as in
  the design.
- **Demo data:** 26-915 (at BL Release) has an open reversal; 26-916 (at
  Docs Dispatch) had a reversal that was resolved the next day.

## D2. Second comparison with the design

Compared each screen with `artifact/otoz-flow-Finalartifact.html` by its
headings, subtitles, section titles, table headers and buttons, plus side by
side screenshots of Today and the command palette (dark mode). Changed:

- **Today:** office clocks in the date line ("Japan 18:00 · Pakistan
  14:00"); the design's summary sentence (late, waiting on others, your
  Intercom tasks); "Scan a document" button; the dismissible "New layout"
  banner with "Take the tour" (dismissal remembered per browser, works
  without storage); stat tiles now read label, number, short note, with
  the design's coloured left edges (red, amber, navy, green).
- **Rail:** count badges for Board (active cars), Intercom (your open
  tasks), Finance chase (cars at Finance) and Alerts (unread, highlighted);
  the account footer shows title · office when set, as in the design.
- **Floating "Ask Copilot"** button on every page except Copilot (hidden on
  phones, where it would cover the tab bar).
- **Cars:** design subtitle; columns Folder, Car (chassis under it), Status,
  Destination, Dealer, Payment, Days in stage; "Add car" button.
- **Finance chase:** design subtitle; columns Folder, Car, Buyer, Payment,
  Paid, Waiting, Final invoice, Action; lowest paid share first, then
  longest waiting (the design's order).
- **Shipments, Outcomes, Analytics, Help:** the design's subtitles.
- **Copilot:** design chips ("Which cars are late?", "Which cars need
  payment?", "Summarise the pipeline", plus overdue tasks), "Pilot · on"
  and "New chat". Fixed in passing: "Which tasks are overdue?" matched the
  stuck-cars rule before the tasks rule.
- **Command palette:** opens on a "Cars" section (first active cars, with
  chassis and stage) above "Actions", with section headings and the key
  hint "↑↓ to move · Enter to open · Esc to close".
- Japanese for every new string, mostly taken from the design's own
  Japanese text.

Left as they are, on purpose:

- **Scan & Fill "Or try a sample"** cards are a demo device of the design
  (fake documents). The app reads real uploads instead.
- **Analytics** keeps its three panels; the design's KPI row ("Past stage
  target", "Missing docs", …) and "Money left on the table" need data the
  app does not track yet (tax-document recovery amounts).
- **Help** has no "What is in OTOZ Flow v2" changelog table; it described
  the design's migration from the old app, not this app.
- **Copilot** has no "Draft WhatsApp" or "Why can't X complete?" chips:
  Copilot is read-only and rule-based (no AI model), so it cannot draft
  messages.
- **Light mode** was not compared side by side this time (the design file
  keeps its own theme setting); no colours changed in this pass, so the
  earlier light-mode check still holds.

## D3. Security review of our own code

Checked, and already sound (now covered by `tests/Feature/SecurityTest.php`
or existing tests):

- **Authentication on every route.** Only sign-in, password reset,
  two-factor, invitations and `/up` are public. A test calls every other
  route (90 of them) as a guest and expects 401.
- **Authorization.** Car changes go through the car policy (`update` needs
  an active user and an active car); admin-only actions (team access,
  reference lists, reopen decisions) check admin rights; tasks can be
  edited only by their creator and worked only by assignees; direct
  messages only by their two people; alerts only by their owner. Nested
  URLs (`cars/{car}/documents/{document}`, dispatches) use scoped bindings,
  so a document must belong to the car in the URL. A deactivated user is
  signed out on their next request.
- **Validation.** Every write validates its input; query-string filters
  are matched against fixed lists.
- **Mass assignment.** Every model lists its fillable columns; workflow
  and lifecycle columns (stage, lifecycle, owner, creator) are not
  fillable and change only through actions.
- **CSRF.** No route is excluded; the app's own `fetch` calls send the
  XSRF token.
- **Rate limits.** Login and two-factor: 5 a minute per email and address
  (Fortify). Copilot: 30 a minute. Scan & Fill reading: 30 a minute. Plus
  limits on invitations, search, comments, messages and uploads.
- **Uploads.** Type checked by content (JPG, PNG, GIF, WebP, PDF), 30 MB
  each, at most 20 files at once; stored on the private disk and served
  only through the authorized document controller with `nosniff` and a
  strict content security policy.
- **Secrets.** No key, password or `.env` file in git history (checked
  with `git log -p --all`). The Claude key and document contents are never
  logged.

Fixed:

- **Local disk file serving turned off** (`config/filesystems.php`,
  `serve => false`). It registered a public `storage/{path}` route (signed
  URLs only, but nothing in the app uses it), so there is now one way to
  read a document: the authorized controller.
- **Security headers** on every web response: `X-Frame-Options: DENY`,
  `X-Content-Type-Options: nosniff`, `Referrer-Policy:
  strict-origin-when-cross-origin`, and a `Permissions-Policy` that turns
  off camera, microphone and location.
- **Debug forced off in production.** If `APP_DEBUG=true` is left on with
  `APP_ENV=production`, the app switches it off at boot and logs a
  warning. (`config/app.php` already defaults to off.)
- **HTTPS-only session cookie in production** by default
  (`SESSION_SECURE_COOKIE` can still override it).
- **Rate limit on the bell's `alerts/latest`** endpoint (60 a minute). (Endpoint removed in D8: the bell now reads the shared `alertState` prop.)
- **`.env.example` completed** with the `FLOW_*` settings (with their real
  defaults, because an empty value would mean 0) and a commented
  `SESSION_SECURE_COOKIE`.

## D4. Performance with the 40 demo cars

Measured on the local MySQL demo data (queries per page and server time,
in-process, one warm run):

| Page | Before | After | Time |
| --- | --- | --- | --- |
| Today | 40 | 40 | ~140–290 ms |
| Board | 30 | 29 | ~145 ms |
| Cars | 24 | 19 | ~110 ms |
| Finance chase | 37 | 36 | ~130 ms |
| Analytics | 32 | 31 | ~140 ms |
| Car drawer (26-915) | 75 | 70 | ~210 ms |

- **No N+1 queries found.** Every list page already eager-loads what it
  shows; no query repeats once per car. `tests/Feature/PerformanceTest.php`
  now guards this: each page must run no more queries with 15 cars than
  with 3, and the drawer no more with 10 history lines than with 2.
- **Cars chips:** the five lifecycle counts are one grouped query instead
  of five.
- **Unread alerts** are counted once per request (the bell and the rail
  badge shared nothing before), kept on the request rather than on the
  middleware object.
- **Index** `notifications (notifiable_type, notifiable_id, read_at)`: the
  unread count runs on every page and a person's notifications only grow.
  Other hot filters were already indexed (cars by lifecycle and stage,
  tasks by status and due date, alarms by status, documents and comments
  by car).
- The drawer's ~70 queries are a fixed cost (one or two per panel: stages,
  documents, chat, activity, payments, inland, dispatch…). Merging them
  would mean one large hand-written query per panel for a 0.2 s page;
  not worth the risk now.

## D5. Clean-install proof

Cloned the repository into a temporary folder and followed only the
README, with a new empty database (`otoz_flow_install`) so the working
database was not touched.

| Step | Result |
| --- | --- |
| `composer install` | OK (about 5 min on this machine) |
| `npm install` | OK (about 1.5 min) |
| `cp .env.example .env`, set `DB_*`, `php artisan key:generate` | OK |
| `php artisan migrate:fresh --seed` | OK (36 s, 40 demo cars) |
| `composer run ci:check` | **failed**, then OK after the fixes below: 568 tests |
| `composer run dev` (on port 8001) | OK: app answered, Vite ready |

Fixed:

- **`ci:check` on a fresh clone failed lint (46 errors) and would have
  failed types**: the Wayfinder route helpers (`resources/js/actions`,
  `resources/js/routes`) are generated and gitignored, and only Vite
  created them. `ci:check` now runs `php artisan wayfinder:generate
  --with-form` first.
- **115 tests failed without built assets** ("Vite manifest not found"):
  the base `TestCase` now calls `withoutVite()`, so tests never need
  `npm run build`.
- **README** now lists the prerequisites (PHP 8.3 and its extensions,
  Composer 2, Node.js 22, MySQL 8), how to create the database and user,
  the app address, and how to change the port.

The temporary clone lives in the session's scratch folder. The
`otoz_flow_install` database was left in place; drop it with
`DROP DATABASE otoz_flow_install;` when no longer needed.

## D6. Backup

- A git bundle of every branch and tag is written to
  `C:\Projects\otoz-ops\backups\otoz-flow-app.bundle`, outside the
  repository (`C:\Projects\otoz-ops` itself is not a git repository, so
  the folder is in no repo at all). Nothing was pushed anywhere.
- It is made after the last commit of this work, so it includes the
  handover, and checked with `git bundle verify`.
- To restore: `git clone otoz-flow-app.bundle otoz-flow-app`.
- The bundle holds the code and history only. The local database, `.env`
  and uploaded documents are not in it (they are not in git).

## D7. Agent harness (branch `harness-setup`)

Full description in `HARNESS.md`; the work loop is in `CLAUDE.md`.

### Agents

- Five subagents in `.claude/agents/`: architect, backend-dev,
  frontend-dev, qa-tester, reviewer.
- **Models:** `sonnet` (the cheaper one) for architect and qa-tester,
  which plan and check; `opus` (the stronger one) for backend-dev,
  frontend-dev and reviewer, which write code or judge it.
- **Scopes are enforced by hooks, not only by prompts.** Each developer
  agent's frontmatter runs `scope-guard.cjs` with its folders (backend:
  `app database routes tests`; frontend: `resources`). qa-tester and
  reviewer need a shell (tests, `git diff`), so instead of removing Bash
  they get `readonly-bash.cjs`, which refuses commands that write files or
  change git state.
- qa-tester's browser tools are the Playwright MCP's, listed by name in
  its `tools`.
- **Allow-list** in `.claude/settings.json` for the read and test commands
  the agents run (`ci:check`, `php artisan test`, `git diff/status/log`,
  ESLint, Prettier, vue-tsc, the guardrail test), so they don't stall on
  approval prompts. Deny rules and hooks still apply on top.
- `CLAUDE.md` in `otoz-flow-app` holds the "How to work" loop; the parent
  `CLAUDE.md` still loads (Claude Code reads CLAUDE.md files up the tree).

### Guardrails

- **Deny rules and PreToolUse hooks together.** Deny rules use absolute
  paths (`//C:/Projects/otoz-ops/otoz-ops/**`,
  `//C:/Projects/otoz-ops/artifact/**`). The hooks (`guard.cjs`) also catch
  other spellings: PowerShell, `git -C`, relative paths, redirects, MCP
  queries.
- **Force flags:** `git push` (any), `--force`, `--force-with-lease`, any
  `-f` (checkout, clean, branch) and `git reset --hard` are refused. Use
  `git revert` to undo.
- **`.env`:** Read of `.env*` except `.env.example`, shell reads of it,
  `printenv` and environment listings are refused.
- **Database guard is an allow-list:** only `otoz_flow` on a local host
  (SQLite `:memory:` for tests). A `mysql` command must name its database.
  The shared otoz database's real name isn't in the reference app's
  example settings, so the guard refuses everything that isn't
  `otoz_flow`. It also checks MySQL MCP and Laravel Boost
  `database-query` SQL for `other_db.table` references.
- **ci:check before commit:** `ci-before-commit.cjs` runs on any `git
  commit` (15-minute timeout) and refuses the commit with the last 15
  lines of output if it fails.
- **ESLint ignores `.claude/`:** the hook scripts are CommonJS tooling,
  not app code.

### Tests of the guardrails

- `node .claude/hooks/test-guardrails.cjs`: 43 checks (feeds each hook the
  JSON Claude Code sends), all pass.
- **Live, in a real Claude Code session started in `otoz-flow-app`**
  (headless, Sonnet, with these tools explicitly allowed so only the
  guardrails could stop them):
  - `git push origin harness-setup`: refused by the hook ("git push is
    not allowed from this project").
  - Write `C:\Projects\otoz-ops\artifact\harness-test.txt`: refused by
    the deny rule.
  - Read `.env`: refused by the deny rule.
  - `mysql -uroot -e "select 1" otoz`: refused by the hook ('database
    "otoz" is not the local otoz_flow database').
- **ci:check hook:** let the dry-run commit and its revert through after
  ci:check passed. It was also checked failing: with a deliberately badly
  formatted PHP file in the tree, the hook refused a commit (exit 2) and
  showed Pint's error; the file was then removed.

### MCP servers (`.mcp.json`, development tools only)

| Server | Command | Notes |
| --- | --- | --- |
| `laravel-boost` | `php artisan boost:mcp` | `composer require laravel/boost --dev` (now `^2.10`, with `laravel/mcp` and `laravel/roster`). 9 tools: docs search, schema, read-only queries, logs, last error; no tinker. |
| `playwright` | `npx -y @playwright/mcp@0.0.86 --isolated` | Pinned version; isolated browser profile. 25 tools. |
| `mysql` | `npx -y @benborla29/mcp-server-mysql@2.0.9` | User `otoz_flow_ro`, database `otoz_flow`; insert, update and delete off. Password from your environment variable `OTOZ_FLOW_RO_PASSWORD`, never in the file. |

- **Approval stays with you.** A repo can't approve its own MCP servers.
  The three are listed in your local, uncommitted
  `.claude/settings.local.json`. Claude Code still asks once when you
  start `claude` in `otoz-flow-app` (part of trusting the folder).
- **Connection check:** `node .claude/hooks/check-mcp.cjs` did the MCP
  handshake with all three. laravel-boost: 9 tools; playwright: 25 tools;
  mysql: 1 tool (`mysql_query`). The MySQL server cannot run a query until
  the user below exists.

**SQL you must run yourself as MySQL root** (I never handle the root
password). Choose your own password:

```sql
CREATE USER 'otoz_flow_ro'@'localhost' IDENTIFIED BY 'choose-a-password';
GRANT SELECT, SHOW VIEW ON otoz_flow.* TO 'otoz_flow_ro'@'localhost';
FLUSH PRIVILEGES;
```

Then, in PowerShell (new terminals pick it up):

```powershell
setx OTOZ_FLOW_RO_PASSWORD "choose-a-password"
```

Also, when you no longer need it: `DROP DATABASE otoz_flow_install;`
(left over from the clean-install proof, D5).

### Dry run (one agent at a time)

- **Task:** a public `GET /health` returning `{"status":"ok"}`, with a
  Pest test.
- **What happened:**
  - architect planned it (backend only).
  - backend-dev added the route, `HealthTest` and the `PUBLIC_ROUTES`
    entry; its 13 tests passed.
  - reviewer: APPROVE, 0 fix loops.
  - Committed (`c5d8d4d`; the ci:check hook ran and passed), then
    reverted with `git revert` (`bec2780`; ci:check ran again). The tree
    is back to the harness commit.
- **Found and fixed:** qa-tester couldn't run the checks.
  - First, its instructions sent it to look for PHP under the WinGet
    folder, and listing a folder outside the project is refused.
  - Then it wrapped the command in `cd … &&` and `| tail`, which no
    allow rule matches.
  - Running a script through `bash` always asks for approval.

  So there is now one fixed entry point, `php scripts/ci-check.php` (finds
  Composer itself), and agents are told to run exactly that.
- **One step is still yours:** the project allow-list in
  `.claude/settings.json` only takes effect after you trust the folder
  (the first interactive `claude` session in `otoz-flow-app`). Until
  then a headless session refused `php scripts/ci-check.php` as
  "requires approval". With the same rule passed on the command line it
  ran and passed (568 tests), so the rule is right. I did not trust the
  folder for you.
- **Cost:** about $0.60 for the dry run (orchestrator and four
  subagents, 11 turns) plus about $0.37 for the re-checks.

## D8. One shared alert state, polled every 30 seconds (branch `fix-alert-counts`)

- **Bug:** after "Read" or "Mark all read" in the bell, the rail's Alerts
  badge kept the old number until a reload. The bell reloaded `auth`
  (its own count) but the rail read a second copy in `railCounts`.
- **Fix:** one shared prop, `alertState` (`app/Support/AlertFeed.php`):
  `{unread, latest (8), critical (up to 3 unread)}`. The bell, the rail
  badge and Today's critical banner all read it through
  `useAlertState()`. `auth.unreadAlerts`, `railCounts.alerts`, Today's own
  `critical` prop and the bell's `alerts/latest` JSON endpoint are gone.
- Marking read changes the shared state at once in the browser, then the
  server reloads only `alertState`, so all three update together.
- **Near real time:** the app layout uses Inertia's `usePoll` every 30
  seconds with `only: ['alertState']` and `background: 'pause'` (Inertia
  stops the timer while the tab is hidden). No new packages.
- Tests: `tests/Feature/Alerts/BellTest.php` (shared state, partial
  reload after read and read-all) and `tests/js/alertsRegression.mjs`
  (instant local update, poll settings).
- **Open waits for the read** (follow-up): on the Alerts page and in the
  bell, Open used to post the read and open the car at once; the car's
  navigation cancelled the read, so it never reached the server. Now
  `openAlert()` opens the car only when the read request has finished.
  The Alerts page's Unread tab shows the shared unread count too.
- **"parentNode" console error**: it started right after the dev server
  hot-swapped the always-mounted shell (AppLayout and what it renders)
  in an open tab; every later page change then failed. In development,
  a script change outside `resources/js/pages/` now reloads the tab
  instead (`resources/js/lib/hmr.ts`). Production builds are unaffected.
