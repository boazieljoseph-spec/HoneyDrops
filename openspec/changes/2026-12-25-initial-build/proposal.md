# Change: Initial Honey Drops platform build

## Why

The old Honey Drops site (static HTML + PHP files with hard-coded database passwords) needs a modern, readable, parallax front end and an easy content workflow: upload a monthly PDF or JSON, review it, import it, or edit a devotion by its published date. The old tables must stay in service while new languages and many paragraphs are added.

## What Changes

- Add a Laravel 12 REST API in `api/` on MySQL database `honeydropsdb`.
- Keep `daily_devotion` and `editors_message` unchanged and backfill English into new tables: `languages`, `devotion_translations`, `devotion_blocks`, `editors_message_translations`, `uploads`, `admin_users`, `settings`.
- Add the public `/api/v1` API: languages, today, by date, by month, calendar, editor's messages, PDF downloads. English is the fallback language.
- Add JWT admin auth (`login`, `me`, `logout`) and admin endpoints to list a month, read a devotion for the form, create and update by date, upload PDF/JSON, preview, and import.
- Add PDF (English monthly layout) and JSON extraction behind parser classes; the preview is the quality gate; imports are upserts.
- Mirror English edits into the legacy tables so old clients keep working.
- Add the React + TypeScript site in `web/` with a parallax sunrise hero, interactive archive calendar, eye-pleasing reader, editor's desk, downloads, support, contact, privacy, and the `/admin` panel.
- Keep cache, queue and storage swappable by `.env` (`file` → `redis`, `local` → `s3`).

## Impact

- New specs: `database`, `rest-api`, `admin-auth`, `content-import`, `web-frontend`, `platform-services`.
- New code: `api/` (Laravel app + 30 tests), `web/` (React app).
- Data: 2,922 English devotions backfilled (8,641 blocks); DEC2026 editor letter imported from `docs/samples/editor-message-december-2026.json`; 12 English 2026 PDFs served from the private archive disk.
- Not included yet: Ionic mobile app, Redis/S3 accounts, production deployment, deleting devotions, sign-in for readers, contact form submit (uses email links).

## References

- Mockup: `design/honey-drops-homepage-v1.jpg`
- Project context: `openspec/project.md`
