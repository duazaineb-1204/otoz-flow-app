# OTOZ Flow: handover

## What the app does

OTOZ Flow runs the export of used cars from Japan. Each car (a "folder",
for example 26-915) moves through fixed stages:

Car Sale → Data Entry → (Inland) → Export Cert → Insp & Ship → Forwarder →
Finance → BL Release → Docs Dispatch → Accessories → Completed

For every car the app knows what is still missing, what blocks the next
stage, and who works on it. Around the cars it offers:

- **Today**: what needs you now (late cars, critical alerts, your tasks,
  ships leaving this week).
- **Board** and **Cars**: every car by stage, or searchable in every
  lifecycle (active, partially or fully completed, cancelled, re-auction,
  archive).
- **Car drawer**: one panel per car with stage work, documents, chat
  (comments with @mentions), activity history and details. Panels for
  inland transport, inspection failure and repair, payment history and
  reversals, courier dispatch and closing claims.
- **Scan & Fill**: upload a certificate, auction sheet or B/L; Claude reads
  it and suggests the field values; a person checks and applies them.
- **Intercom**: tasks between people, with a daily brief.
- **Finance chase**, **Shipments**, **Outcomes**, **Analytics**: the lists
  and numbers each team chases.
- **Alerts**: alarms checked every 15 minutes (missing documents,
  expiring certificates, late replies, reversed payments…), a bell
  pop-up, and email for critical alerts.
- **Team**: people by office, channels and direct messages.
- **Copilot**: read-only answers about cars, payments and tasks, from fixed
  lookups (no AI model).
- English and Japanese everywhere; light and dark mode; works on phones.

## How to run it

Full steps are in `README.md`. In short:

```bash
composer install
npm install
cp .env.example .env          # then set DB_* (and optionally the Claude key)
php artisan key:generate
php artisan migrate:fresh --seed
composer run dev              # http://127.0.0.1:8000
```

`composer run ci:check` runs every check (Pint, ESLint, Prettier, vue-tsc,
Pest).

### Logins (local demo data only)

| Who | Email | Password |
| --- | --- | --- |
| Test admin | `test@example.com` | `password` |
| Dua Zaineb (operations lead, admin) | `dua.zaineb@demo.test` | `password` |
| Aiko Sato (Export Cert, Japan) | `aiko.sato@demo.test` | `password` |
| Bilal Khan (Finance, Pakistan) | `bilal.khan@demo.test` | `password` |
| Others | `firstname.lastname@demo.test` | `password` |

These accounts exist only in the local demo seed. All names, dealers and
cars are fictional (from the design file).

### Suggested demo (10 steps, about 10 minutes)

1. **Sign in** as `test@example.com`. Today shows the late cars, critical
   alerts and the office clocks. Switch **EN / 日本語** at the top.
2. **Board**: cars by stage; filter *Late* and *Blocked*.
3. **Open 26-915** (BL Release): the drawer says *Blocked: payment
   reversed*, with the red banner and the payment history.
4. **Finance chase**: the same reversal banner, the lowest paid cars first,
   and the recent payment history. In 26-915 press **Paid again** with a
   reason: the hold lifts and BL Release can be completed.
5. **Open a car at Data Entry** (26-893): fill a field, see "what to do
   now" update, then complete the stage.
6. **Documents tab** of any car: upload a PDF, see versions and the cover
   photo.
7. **Chat tab**: write a comment with `@Aiko`; sign in as
   `aiko.sato@demo.test` to see the alert in the bell.
8. **Scan & Fill**: pick a car, upload a B/L, check the suggested values
   (the unsure one needs a tick), apply.
9. **Intercom**: create a task for someone; **Team → Messages**: send a
   direct message.
10. **Copilot**: ask "Which cars are late?" and "Where is 26-915?"; then
    **Analytics** and **Outcomes** for the numbers.

## Architecture (one page)

- **Stack:** Laravel 13 (PHP 8.3), Inertia 3, Vue 3.5 + TypeScript,
  Tailwind 4, reka-ui components, vue-i18n (en, ja), MySQL 8. Tests run on
  SQLite in memory with Pest 4. Same stack and versions as the reference
  app.
- **One source of truth for the workflow:**
  - `app/Support/StageCatalog.php`: the stages, their order and targets.
  - `app/Services/Flow/StageFields.php`: every field of every stage, its
    type and when it shows or locks.
  - `app/Services/Flow/StageRules.php`: what each stage needs, what blocks
    it, which stages apply to a car. It reads a plain snapshot
    (`CarState`, built by `CarStateBuilder`), so rules are easy to test.
- **Changes go through actions** (`app/Actions/*`): create car, complete
  stage, update field, inland requests, inspection failure, payments and
  reversals, dispatches, documents, comments, tasks, lifecycle. Each
  action checks the rules, writes in a transaction and logs activity.
  Controllers only validate, authorize (car policy) and call an action.
- **Reading:** query classes in `app/Services/Flow/Query` build each page's
  data (board cards, the car drawer) with eager loading. A test keeps the
  query count flat as data grows.
- **Alerts:** `AlarmEngine` (every 15 minutes) and the actions send
  `FlowAlert` notifications (database, plus email for critical ones),
  filtered by each person's preferences. Outside production, email goes
  only to a safe address or the log.
- **Documents:** private disk, served only through an authorized
  controller; duplicates detected by checksum.
- **Scan & Fill:** `DocumentReader` with two drivers, `claude` (Claude API
  through the official PHP SDK) and `fake` (tests).
- **Frontend:** `resources/js/pages/*` (one page per screen),
  `components/car/*` (the drawer), `components/shell/*` (rail, top bar,
  palette, bell), `locales/en.json` and `ja.json`. Route helpers are
  generated by Wayfinder.
- **Scheduled commands:** `flow:inland-timeouts`, `flow:process-archives`,
  `flow:process-alarms` (every 15 minutes).

Decisions and their reasons are in `DECISIONS.md`; the original build plan
is in `PLAN.md`.

## Known limitations

- Payments are set by hand; there is no accounting-ledger integration, so
  reversals are recorded by a person (see DECISIONS.md D1).
- Scan & Fill sends documents to the Claude API; without a key it explains
  that and values are typed by hand.
- Copilot is rule-based and read-only: it cannot draft messages or answer
  free-form questions outside its lookups.
- Analytics has no "money left on the table" panel: tax-document recovery
  amounts are not tracked.
- The design's Scan & Fill sample documents and Help changelog were not
  built (DECISIONS.md D2).
- No deployment setup is included (the reference app's AWS workflow was
  out of scope).

## Environment variables

Names only; see `.env.example` for defaults and comments.

- App: `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`,
  `APP_LOCALE`, `APP_FALLBACK_LOCALE`
- Database: `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
  `DB_USERNAME`, `DB_PASSWORD`
- Session, cache, queue: `SESSION_DRIVER`, `SESSION_LIFETIME`,
  `SESSION_SECURE_COOKIE`, `CACHE_STORE`, `QUEUE_CONNECTION`
- Mail: `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
  `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`,
  `FLOW_MAIL_SAFE_TO`
- Documents: `FILESYSTEM_DISK`, `FLOW_DOCUMENTS_DISK` (and `AWS_*` if an
  S3 disk is used)
- Document reading: `OCR_DRIVER`, `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL`
- Business rules: `FLOW_ARCHIVE_RETENTION_MONTHS`,
  `FLOW_LATE_AFTER_WORKING_DAYS`, `FLOW_LENIENT_DEADLINE_EXTRA_DURATION`,
  `FLOW_LENIENT_DEADLINE_EXTRA_UNIT`
