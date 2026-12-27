# Tasks — Initial Honey Drops platform build

## 1. Database

- [x] 1.1 Create MySQL database `honeydropsdb` and import legacy `daily_devotion` (2,922 rows); import legacy `editors_message` rows (8).
- [x] 1.2 Add migrations: legacy guard, languages, devotion translations, blocks, editor's message translations, uploads, settings, admin_users.
- [x] 1.3 Seed languages (en, ta, te, hi), data version, admin user from env.
- [x] 1.4 Backfill command `honeydrops:backfill`: 2,922 translations, 8,641 blocks, mojibake repair in new tables only, 3 legacy letters. The prayer copy at the end of legacy `paragraph_2` becomes the prayer block (clean spacing) and is removed from the paragraphs.
- [x] 1.5 Tests: legacy guard, backfill idempotency, `--force`, prayer copy detach.

## 2. Public API

- [x] 2.1 `/api/v1/languages`
- [x] 2.2 `/api/v1/devotions/today`, `/{date}`, `?month=&year=`, `/calendar`
- [x] 2.3 English fallback and legacy aliases (`read`, `sub_title`, `paragraph_1`, `paragraph_2`, `prayer`)
- [x] 2.4 `/api/v1/editors-message` list and `/{monthYear}`
- [x] 2.5 `/api/v1/downloads` list and PDF stream from the archive disk
- [x] 2.6 Versioned cache in `ContentCache` (bumped on every write)
- [x] 2.7 Tests: public API feature tests.

## 3. Admin auth and devotion editing

- [x] 3.1 JWT service (HS256, 60 min, `tv` claim), `jwt.auth` middleware, login throttle.
- [x] 3.2 `POST /admin/login`, `GET /admin/me`, `POST /admin/logout` (token version bump).
- [x] 3.3 `GET /admin/devotions?month=&year=` month overview.
- [x] 3.4 `GET /admin/devotions/{date}?language=` form data with `legacy_fallback` template.
- [x] 3.5 `POST /admin/devotions` (create, 409 on duplicate) and `PUT /admin/devotions/{date}` (update, 404 when missing).
- [x] 3.6 English mirror to `daily_devotion`; non-English never touches legacy.
- [x] 3.7 Tests: auth flow, create/update, mirror, validation, month overview.

## 4. Upload, extract, preview, import

- [x] 4.1 `PdfTextExtractor` + `SmalotPdfTextExtractor`.
- [x] 4.2 `PdfMagazineParser` (headings, titles, verse, paragraphs, prayer, editor's desk, page-noise removal, warnings).
- [x] 4.3 `JsonContentParser` (canonical format, `paragraph_1/2`, legacy `DailyDevotion`, `EditorsDesk`, editor's message JSON).
- [x] 4.4 `UploadService::handle` stores the file privately, extracts, stores preview + warnings; failure stored with message.
- [x] 4.5 `UploadService::import` upserts by date+language (or month_year+language), optional `dates` filter, idempotent, bumps cache.
- [x] 4.6 Admin upload routes: list, show, create, import.
- [x] 4.7 Tests: JSON round-trip, legacy shape, editor letter, subset dates, bad files, real EN-DEC-2026.pdf (31 devotions).
- [x] 4.8 Import DEC2026 editor letter into local DB from `docs/samples/editor-message-december-2026.json`.

## 5. Web front end

- [x] 5.1 Vite + React + TypeScript scaffold, API client, language context, date helpers.
- [x] 5.2 Parallax helpers (`Parallax`, `Reveal`, `TiltCard`, reduced motion) and layered SVG sunrise hero.
- [x] 5.3 Header with language switcher and mobile menu; footer.
- [x] 5.4 Home: hero card, stats strip, today's devotion, archive calendar, languages, editor's desk, support banner.
- [x] 5.5 Archive page with calendar and month list.
- [x] 5.6 Reader page with progress bar, font size, listen, copy/share, fallback notice, prev/next.
- [x] 5.7 Editor's Desk, Downloads, Support, Contact, Privacy, 404 pages.
- [x] 5.8 Admin panel: login, devotions by date, uploads with preview/import and history.
- [x] 5.9 Brand images (nativity, praying hands, seedling) in `web/public/images`.
- [x] 5.10 Typecheck and production build pass.

## 6. Local launch and documentation

- [x] 6.1 Start API on `http://127.0.0.1:8000` and web on `http://127.0.0.1:5173`.
- [x] 6.2 OpenSpec project context, specs and this change record.
- [x] 6.3 Root README with quick start, URLs, admin login note and command list.
- [ ] 6.4 First git commit (waiting for the user to ask).
- [ ] 6.5 Confirm AI fix path for Tamil/Telugu/Hindi PDFs and the 180-second PHP execution limit end-to-end on a real PDF upload.
