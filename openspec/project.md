# Honey Drops — Project Context

## Purpose

Rebuild the Honey Drops website (`honeydropsonline.com`, El-Shaddai Literature Ministries, Chennai) as a modern, easy-to-read site with a parallax front end, a Laravel REST API, a MySQL database, a JWT-protected admin panel, and PDF/JSON content import.

The old database tables (`daily_devotion`, `editors_message`) stay as they are. New tables sit beside them and hold translations, blocks, uploads, admin users and settings.

## Tech Stack

| Layer | Choice |
| --- | --- |
| API | Laravel 12 (PHP 8.2+), REST, JSON only |
| Database | MySQL / MariaDB. Local database: `honeydropsdb`. Test database: `honeydropsdb_test` |
| Auth | JWT (HS256) with `firebase/php-jwt`, short-lived token (60 min), `token_version` for logout |
| PDF text | `smalot/pdfparser` behind the `PdfTextExtractor` interface |
| Cache | Laravel cache. `file` now, `redis` later (`CACHE_STORE`) |
| Queue | `database` driver now, `redis` later (`QUEUE_CONNECTION`). Import and extraction run synchronously today |
| Files | Private Laravel disk (`local`). Uploads and archive PDFs are served only through the API. Move to `s3` later |
| Web | React 18 + TypeScript + Vite 6, React Router 6. No UI kit. One CSS file (`web/src/styles.css`) |
| Fonts | Fraunces (headings), Manrope (text), Noto Serif/Sans Tamil, Telugu, Devanagari |

## Repository Layout

```
api/                         Laravel 12 REST API
  app/Http/Controllers/Api/V1/        Public controllers
  app/Http/Controllers/Api/V1/Admin/  Admin controllers (JWT)
  app/Http/Middleware/JwtAuth.php
  app/Models/                         Eloquent models
  app/Services/Auth/JwtService.php
  app/Services/Content/               ContentCache, DevotionRepository
  app/Services/Admin/                 DevotionAdminService, LegacyMirror
  app/Services/Parsing/               PdfTextExtractor, SmalotPdfTextExtractor, PdfMagazineParser, JsonContentParser
  app/Services/Books/                 MonthlyBookService, BookHtmlBuilder, BookPdfRenderer, BookLabels
  app/Services/Uploads/UploadService.php
  app/Console/Commands/BackfillLegacyContent.php
  app/Support/                        DateInput, Text
  config/honey.php                    Admin seed, JWT, disks, cache TTL, languages, filename hints
  database/migrations/                Legacy guard, new tables
  routes/api.php                      All v1 routes
  tests/                              Feature + unit tests
  storage/app/private/archival/EN/2026/   Monthly PDFs from the old site
web/                         React + TypeScript front end (public site + /admin panel)
  src/pages/                         Home, Archive, Reader, Editor's Desk, Downloads, Support, Contact, Privacy, 404
  src/admin/                         AdminApp, AdminLogin, AdminDevotions, AdminUploads, AdminBooks, adminApi
  src/components/                    Header, Footer, HeroScene, ArchiveExplorer, ListenButton, PageHero, icons
  src/api.ts, language.tsx, parallax.tsx, date.ts, speech.ts, share.ts
  public/images/                     today-nativity.jpg, editors-desk.jpg, support-seedling.jpg
docs/samples/editor-message-december-2026.json   Sample editor letter JSON (imported into local DB)
openspec/                    These specifications
design/                      Approved-pending home page mockup JPG (reference only)
```

## Local Development

| Service | Command | URL |
| --- | --- | --- |
| API | `cd api && php artisan serve --host=127.0.0.1 --port=8000` | http://127.0.0.1:8000 |
| Web | `cd web && npm run dev` | http://127.0.0.1:5173 |
| Admin | open `/admin` in the web app | http://127.0.0.1:5173/admin |

Vite proxies `/api` and `/up` to `http://127.0.0.1:8000`.

Local database: MySQL at `127.0.0.1:3306`, user `root`, empty password, database `honeydropsdb` (XAMPP MariaDB 10.4; client at `C:\xampp\mysql\bin\mysql.exe`, use `--default-character-set=utf8mb4`). XAMPP has no `mysql` on PATH.

Long PDF extraction and AI text fix runs can exceed the default PHP time limit. The app now sets `max_execution_time=1200` (20 minutes) for upload, import, AI-fix and book-generation paths in `AppServiceProvider`, `UploadService`, `LlmTextFixer`, `MonthlyBookService` and `AdminBookController`. The AI fix runs for English, Tamil, Telugu and Hindi when `PdfMagazineParser::scriptRatio >= 0.2`; unreadable script garbage is skipped. Gemini is the default provider; Groq can be selected with `HONEY_AI_PROVIDER=groq` and `GROQ_API_KEY` (default model `qwen/qwen3.8-27b`). When the provider returns HTTP 429, the upload still extracts and parses and the preview warns instead of silently faking the fix.

The admin devotion editor can request a hosted translation draft from English to Tamil, Telugu or Hindi. Three hosted services are configured in order: MyMemory, Bhasini (`mcp.bhasini.com`, AI4Bharat IndicTrans2), then Groq when earlier services fail or hit limits. Optionally set `HONEY_TRANSLATOR_EMAIL` for MyMemory's higher documented daily quota, `HONEY_BHASINI_API_KEY` for a Bhasini account key, and `GROQ_API_KEY` for the final fallback. The monthly book's missing Editor's desk, cover and last-page text uses the same chain after its configured AI provider. Draft translations are reviewed and saved by the editor.

The admin **PDF book** tab builds one monthly book for one language when all days of the month and the Editor's desk exist for that language. The book has a colour cover like the imported magazine, the Editor's desk, one page per day and a last contact page. `MonthlyBookService` builds HTML (`BookHtmlBuilder`) and `BookPdfRenderer` prints it to A4 PDF with headless Chrome or Edge. Set `HONEY_BROWSER_BIN` when the browser is not in a usual place. Generated books are saved to `books/{LANG}/{YEAR}/{LANG}-{MON}-{YEAR}.pdf` on the archive disk; Downloads offers them in place of the imported PDF in `archival/`, which stays as it is. Book generation sets the PHP execution limit to 1200 seconds (20 minutes).

Local admin login is seeded from `api/.env` (`HONEY_ADMIN_EMAIL` / `HONEY_ADMIN_PASSWORD`). Keep real secrets in `.env` only; `.env` is git-ignored.

### Useful commands

```bash
cd api
php artisan migrate                 # create new tables (legacy tables are skipped when present)
php artisan db:seed                 # languages, data_version, admin user (firstOrCreate)
php artisan honeydrops:backfill     # copy English legacy rows into translation + blocks tables
php artisan honeydrops:backfill --force   # replace existing English translations
php artisan test                    # feature + unit tests (uses honeydropsdb_test)
cd ../web
npm run typecheck                   # tsc --noEmit
npm run build                       # typecheck + production build
```

## Data (local, as built on 2026-12-25)

- `daily_devotion`: 2,922 rows, 2019-01-01 to 2026-12-31 (unchanged legacy table).
- `devotion_translations`: 2,922 English rows backfilled; `devotion_blocks`: 8,641 blocks.
- `languages`: `en`, `ta`, `te`, `hi`.
- `editors_message`: 8 legacy rows (3 with real text: JUL2021, AUG2021, SEP2021).
- `editors_message_translations`: 4 rows (DEC2026 imported from `docs/samples/editor-message-december-2026.json`, plus the 3 legacy letters).
- Archive PDFs: 12 English monthly PDFs for 2026 on the private `local` disk at `archival/EN/2026/`.
- `settings.data_version` starts at 1 and increases on every write.

## Conventions

- English is the fallback language. The public API returns English with `is_fallback: true` when a translation is missing.
- English writes are mirrored into the legacy tables (`daily_devotion`, `editors_message`) so the old site and old clients keep working. Non-English writes never touch the legacy tables.
- Every content write goes through a service that bumps `settings.data_version`. Cache keys include the version (`hd:v{version}:...`), so readers see new content at once.
- Secrets live in `.env`. Never commit `.env`.
- Legacy data is read-only. Do not edit `daily_devotion` structure. Repairs (mojibake, e.g. `â€“` to `–`) happen only in the new tables.
- `read_verse` is stored with a `Read: ` prefix. The API also returns `read_reference` without it.
- Blocks are ordered by `position` (1-based). Types: `paragraph`, `prayer`, `heading`.
- Local dates use `YYYY-MM-DD`; editor messages use `MONYYYY` (for example `DEC2026`).
- The app time zone is `Asia/Kolkata` (`APP_TIMEZONE`).
