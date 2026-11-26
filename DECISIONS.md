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
- **Rate limit on the bell's `alerts/latest`** endpoint (60 a minute).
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
