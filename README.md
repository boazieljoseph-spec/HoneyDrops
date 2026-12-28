# Honey Drops

Modern site for **Honey Drops** (El-Shaddai Literature Ministries, Chennai):

- `api/` — Laravel 12 REST API + MySQL (`honeydropsdb`), JWT admin, PDF/JSON import
- `web/` — React 18 + TypeScript + Vite site with a parallax front end and `/admin` panel
- `openspec/` — full spec sheet (project context, capability specs, change record)

## Run locally (start both)

```bash
# terminal 1 — API (http://127.0.0.1:8000)
cd api
php artisan serve --host=127.0.0.1 --port=8000

# terminal 2 — Web (http://127.0.0.1:5173)
cd web
npm run dev
```

Prerequisites: PHP 8.2+, MySQL/MariaDB (XAMPP) running on `127.0.0.1:3306`, Node 20+.

| What | URL |
| --- | --- |
| Site | http://127.0.0.1:5173 |
| Today's devotion | http://127.0.0.1:5173/devotions/today |
| Archive | http://127.0.0.1:5173/devotions |
| Editor's Desk | http://127.0.0.1:5173/editors-desk |
| Downloads | http://127.0.0.1:5173/downloads |
| Admin panel | http://127.0.0.1:5173/admin |
| API base | http://127.0.0.1:8000/api/v1 |

Vite proxies `/api` to port 8000, so the front end and API run together.

### Admin login

The admin account is seeded from `api/.env`:

- `HONEY_ADMIN_EMAIL` (local default `admin@honeydrops.test`)
- `HONEY_ADMIN_PASSWORD` (local default `HoneyDrops@2026` — change it for any shared or live setup)

Use the email and password from your own `api/.env`. Keep `.env` out of git.

## Run from XAMPP htdocs (SQLite, drop-in demo)

Copy the whole project folder into `C:\xampp\htdocs` (for example `htdocs\ForGodByGod`) and open `http://localhost/ForGodByGod/`. The root `index.php` and `.htaccess` route everything to Laravel and serve the built React files from `api/public`.

- `api/.env` is set to `DB_CONNECTION=sqlite` with `DB_SQLITE_DATABASE=database/database.sqlite` (already imported with content).
- `api/.env` is in production mode (`APP_ENV=production`, `APP_DEBUG=false`).
- `npm run build` in `web/` builds to `web/dist`, copies its files into `api/public`, and deletes `web/dist`. No `dist` folder remains in `api/public`.
- AddHandler for PHP 8.2 is not needed on XAMPP; it uses the installed PHP.
- Admin demo login: `admin@honeydrops.test` / `HoneyDrops@2026`.

## Production app URL

The production app URL is `https://honeydropsonline.com/prepare`.

- Upload the project folder as `public_html/prepare` (the folder name sets the `/prepare` base path).
- Set `APP_URL=https://honeydropsonline.com/prepare` in `api/.env`.
- Run `npm run build` in `web/` so the built React files are copied from `web/dist` into `api/public` with no `dist` folder.
- React reads the `/prepare` base path from Laravel at runtime, so no separate base-path build is needed.

## Local database

MySQL `127.0.0.1:3306`, user `root`, empty password, database `honeydropsdb` (see `api/.env`).
XAMPP has no `mysql` on PATH; the client is at `C:\xampp\mysql\bin\mysql.exe` (use `--default-character-set=utf8mb4`).

The old tables `daily_devotion` and `editors_message` stay unchanged. New tables: `languages`, `devotion_translations`, `devotion_blocks`, `editors_message_translations`, `uploads`, `admin_users`, `settings`.

## Common commands

```bash
cd api
php artisan migrate                         # new tables only; never changes legacy tables
php artisan db:seed                         # languages, data version, admin user
php artisan honeydrops:backfill             # copy English legacy rows into new tables
php artisan honeydrops:backfill --force     # replace existing English translations
php artisan test                            # 30 tests (uses honeydropsdb_test)

cd web
npm install
npm run typecheck                           # tsc --noEmit
npm run build                               # typecheck + build, move web/dist files into api/public (no dist left)
npm run build:android                       # separate dist/ build for Capacitor Android
```

## Content workflow

For production database/file migration, backend and frontend deployment, and Android APK/AAB builds, see [docs/DEPLOYMENT-MIGRATION-GUIDE.md](docs/DEPLOYMENT-MIGRATION-GUIDE.md).

1. Sign in at `/admin`.
2. **Devotions by date** — pick a date and language, edit read verse, title, verse and blocks (paragraph / prayer / heading), then save. Saving English also updates the legacy `daily_devotion` row. The form also copies on the new API.
3. **PDF / JSON upload** — upload a monthly PDF or JSON file, check the preview and warnings, then **Import selected**. Imports are safe to repeat (upsert by date + language). English imports mirror into `daily_devotion`.
4. **PDF book** — choose a month and year. Each language shows if all days and the Editor's desk exist. Press **Generate PDF book** to build that language's monthly book (colour cover like the printed magazine, Editor's desk, all devotions, last contact page). The PDF downloads to your computer and is saved in the Downloads page for that month. The imported PDF stays in `archival/`; generated books are stored in `books/`.

PDF book generation uses headless Chrome or Edge on the API server. Windows finds Chrome or Edge automatically. On Linux install Chromium, or set `HONEY_BROWSER_BIN` in `api/.env` to the browser path.

PDF import supports English and the configured Tamil, Telugu and Hindi monthly layouts. For content that cannot be parsed reliably, use JSON with the format shown in the admin panel; the JSON format is documented in `openspec/specs/content-import/spec.md`.

### AI text correction providers

PDF text correction supports Gemini by default and Groq as an optional hosted provider. To use Groq's free plan, create a Groq API key, set `GROQ_API_KEY` in `api/.env`, set `HONEY_AI_PROVIDER=groq` and `HONEY_AI_FIX=true`, then restart the API. The default Groq model is `qwen/qwen3.8-27b`; it can be changed with `HONEY_GROQ_MODEL`. Free plan rate limits still apply.

### Translation services

Devotion drafts and missing book text (Editor's desk, cover, last page) translate English into Tamil, Telugu or Hindi with two free hosted services. MyMemory is tried first. When MyMemory fails or is over its daily limit, Bhasini (`mcp.bhasini.com`, AI4Bharat IndicTrans2) translates the same text instead. Both work without a key. Optional settings in `api/.env`: `HONEY_TRANSLATOR_EMAIL` (MyMemory higher daily quota), `HONEY_BHASINI_API_KEY` (Bhasini account key from https://bhasini.com/api).

Sample: `docs/samples/editor-message-december-2026.json`.

## Make it cloud-ready later (no code changes)

Set these in `api/.env`:

| Need | Local now | Later |
| --- | --- | --- |
| Cache | `CACHE_STORE=file` | `CACHE_STORE=redis` + `REDIS_*` |
| Queue | `QUEUE_CONNECTION=database` | `QUEUE_CONNECTION=redis` |
| Uploads | `HONEY_UPLOADS_DISK=local` | `HONEY_UPLOADS_DISK=s3` + S3 disk + `league/flysystem-aws-s3-v3` |
| Archive PDFs | `HONEY_ARCHIVE_DISK=local` | `HONEY_ARCHIVE_DISK=s3` |
| Files | `FILESYSTEM_DISK=local` | `FILESYSTEM_DISK=s3` |

All settings are in `api/config/honey.php`.

## Spec sheet (OpenSpec format)

```
openspec/
  project.md                         context, stack, layout, commands, conventions
  specs/
    database/spec.md                 legacy guard, new tables, backfill
    rest-api/spec.md                 public endpoints, fallback, cache
    admin-auth/spec.md               JWT, login/logout, insert/update by date, monthly PDF book
    content-import/spec.md           upload, PDF/JSON extraction, preview, import
    web-frontend/spec.md             routes, parallax, reader, admin panel
    platform-services/spec.md        cache, queue, storage switches
  changes/
    2026-12-25-initial-build/        proposal.md + tasks.md for this build
    2026-12-27-monthly-pdf-book/     proposal.md + tasks.md for the monthly book generator
```

Each spec uses `## Requirements` → `### Requirement:` (SHALL) → `#### Scenario:` (WHEN / THEN).

## Project layout

```
api/        Laravel 12 API (routes/api.php, app/Services, app/Http/Controllers/Api/V1, tests)
web/        React + TypeScript + Vite (src/pages, src/admin, src/components, src/styles.css)
openspec/   Spec sheet
docs/       Samples (editor-message-december-2026.json)
design/     Home page mockup (reference)
```

## Tests and checks (status on 2026-12-25)

- `cd api && php artisan test` → 30 passed
- `cd web && npm run typecheck` → passed
- `cd web && npm run build` → passed
- Live checks: API on 8000 returns 200; today = 2026-12-25 "JESUS' NAME ABOVE ALL NAMES"; downloads list 12 PDFs; DEC2026 editor letter returns 9 paragraphs.
