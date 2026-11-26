# OTOZ Flow

Operations app for exporting used cars from Japan: every car (folder) moves
through the stages Car Sale, Data Entry, Inland, Export Cert, Insp & Ship,
Forwarder, Finance, BL Release, Docs Dispatch, Accessories and Completed,
with documents, comments, tasks, alarms and team messages around it.

Laravel 13 · Inertia 3 · Vue 3.5 + TypeScript · Tailwind 4 · MySQL ·
English and Japanese. See `PLAN.md` for the full build plan.

## Setup (local)

You need PHP 8.3 (with the `pdo_mysql`, `pdo_sqlite` (tests), `mbstring`,
`fileinfo`, `gd`, `intl` and `zip` extensions), Composer 2, Node.js 22 with
npm, and MySQL 8.

Create an empty database and a user for it, for example in the MySQL shell
(choose your own password):

```sql
CREATE DATABASE otoz_flow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'otoz_flow'@'localhost' IDENTIFIED BY 'choose-a-password';
GRANT ALL PRIVILEGES ON otoz_flow.* TO 'otoz_flow'@'localhost';
```

Then:

```bash
composer install
npm install
cp .env.example .env        # set DB_* to your own local MySQL database
php artisan key:generate
php artisan migrate:fresh --seed
composer run dev
```

`composer run dev` starts the app at http://127.0.0.1:8000 together with
Vite and the queue worker. Use `PORT=8001 composer run dev` if port 8000 is
taken (Vite moves to the next free port by itself).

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

### Scan & Fill (document reading)

Scan & Fill reads export certificates, inspection certificates, auction
sheets and B/L copies, and suggests the values for the car's fields. Set in
`.env`:

```dotenv
OCR_DRIVER=claude          # claude = read with the Claude API; fake = fixed sample values
ANTHROPIC_API_KEY=         # your Claude API key (never commit it)
ANTHROPIC_MODEL=           # optional; empty uses claude-opus-5-5
```

- The reader only suggests values. They appear pre-filled and editable,
  values the reader was unsure about must be ticked as checked, and nothing
  is saved until you press **Apply**.
- If the key is missing or reading fails, the page says why (in English and
  Japanese) and you can type the values by hand.
- Files: JPG, PNG, GIF, WebP or PDF, up to 30 MB. Only people who may
  upload documents to the car can read one.
- Tests always use `OCR_DRIVER=fake` (set in `phpunit.xml`) and never call
  the API.

**Privacy:** with `OCR_DRIVER=claude`, the uploaded document is sent to the
Claude API (Anthropic) to be read. Don't use it for documents that must not
leave your systems. The app never logs the API key or the document
contents; on an error it logs only the error type.

## Checks

```bash
composer run ci:check   # Pint, ESLint, Prettier, vue-tsc and the Pest tests
```

Scheduled commands (every 15 minutes): `flow:inland-timeouts`,
`flow:process-archives`, `flow:process-alarms`.

## Known limitations

- **Reversed payments** are not tracked. Payments are set by hand (Finance →
  "Set by hand"); a reversal needs a payment ledger, which is not built.
- Copilot answers from fixed, read-only lookups, not from an AI model.
