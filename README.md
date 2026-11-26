# OTOZ Flow

Operations app for exporting used cars from Japan: every car (folder) moves
through the stages Car Sale, Data Entry, Inland, Export Cert, Insp & Ship,
Forwarder, Finance, BL Release, Docs Dispatch, Accessories and Completed,
with documents, comments, tasks, alarms and team messages around it.

Laravel 13 · Inertia 3 · Vue 3.5 + TypeScript · Tailwind 4 · MySQL ·
English and Japanese. See `PLAN.md` for the full build plan.

## Setup (local)

```bash
composer install
npm install
cp .env.example .env        # set DB_* to your own local MySQL database
php artisan key:generate
php artisan migrate:fresh --seed
composer run dev
```

This app uses its **own local database only**, never the shared otoz
database.

### Demo data

On a local machine, `php artisan migrate:fresh --seed` also loads fictional
demo data from the design file (`DemoSeeder`):

- 8 team members. Sign in as `firstname.lastname@demo.test` (for example
  `aiko.sato@demo.test`) with password `password`. Dua Zaineb is the admin.
  There is also `test@example.com` / `password`.
- 40 sample cars (folders 26-890 to 26-929), walked through their stages
  with the app's own actions: inland requests, certificate dates,
  inspection, payment, BL, courier dispatch, documents, comments and tasks.
  Some are cancelled, partially completed or fully completed, and one failed
  inspection.

Run `php artisan flow:process-alarms` afterwards to raise alarms for them.

## Checks

```bash
composer run ci:check   # Pint, ESLint, Prettier, vue-tsc and the Pest tests
```

Scheduled commands (every 15 minutes): `flow:inland-timeouts`,
`flow:process-archives`, `flow:process-alarms`.

## Known limitations

- **Reversed payments** are not tracked. Payments are set by hand (Finance →
  "Set by hand"); a reversal needs a payment ledger, which is not built.
- **OCR is not connected.** Scan & Fill uses the manual driver: you upload
  the document and type its values. A real OCR service can be added by
  binding another `App\Services\Ocr\OcrDriver` in `AppServiceProvider`.
- Copilot answers from fixed, read-only lookups, not from an AI model.
