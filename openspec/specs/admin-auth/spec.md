# Admin Auth and Devotion Editing Specification

## Purpose

Protect the admin API with JWT, seed one admin account from environment values, and let editors insert or update devotions by published date and language.

## Requirements

### Requirement: Seeded admin account

The seeder SHALL create one admin user from `HONEY_ADMIN_EMAIL`, `HONEY_ADMIN_PASSWORD` and `HONEY_ADMIN_NAME` when that email does not exist yet.

#### Scenario: First seed
- **WHEN** `php artisan db:seed` runs
- **THEN** the admin exists with a hashed password and `token_version = 0`

### Requirement: Login and JWT

`POST /api/v1/admin/login` SHALL accept `{ email, password }` and return `{ token, token_type: "Bearer", expires_in, user }` on success or 401 on wrong credentials. Login SHALL be rate limited to 10 requests per minute.
The token SHALL be signed with HS256 using `HONEY_JWT_SECRET` (fallback `APP_KEY`) and carry `iss`, `sub` (admin id), `tv` (token version), `iat`, `exp` and `jti`.

#### Scenario: Wrong password
- **WHEN** the password is wrong
- **THEN** the response is 401 with a message

#### Scenario: Protected route without token
- **WHEN** a client calls `/api/v1/admin/me`, `/api/v1/admin/devotions` or `/api/v1/admin/uploads` without a valid bearer token
- **THEN** the response is 401

### Requirement: Stateless logout

`POST /api/v1/admin/logout` SHALL increase the admin's `token_version`. Every token with an older `tv` SHALL be rejected with 401.

#### Scenario: Token after logout
- **WHEN** the admin logs out and reuses the old token
- **THEN** the response is 401
- **AND** a fresh login returns a working token

### Requirement: Admin form data by date

`GET /api/v1/admin/devotions/{date}?language={code}` SHALL return `{ date, language, exists, legacy_exists, source, read_verse, title, verse, blocks, updated_at }`.
`source` SHALL be `translation` when the translation exists, `legacy_fallback` when only the legacy English row exists (fields filled from it as a starting template), or `empty`.

#### Scenario: New language for an existing English date
- **WHEN** an editor opens 2026-12-25 in Tamil and only English exists
- **THEN** `exists` is false, `source` is `legacy_fallback` and the form is pre-filled with the English title and blocks

### Requirement: Insert and update devotions by published date

`POST /api/v1/admin/devotions` SHALL create a translation with body `{ date, language, read_verse, title, verse, blocks: [{ type, body }] }` and return 201. A duplicate `(date, language)` SHALL return 409.
`PUT /api/v1/admin/devotions/{date}` SHALL update an existing translation and return 200, or 404 when it does not exist.
Validation SHALL require: valid `YYYY-MM-DD` date, active language, non-empty `title`, `blocks` array (1-50 items), each block with `type` in `paragraph|prayer|heading` and non-empty `body`.
On save the system SHALL replace the blocks in order, prefix `read_verse` with `Read: ` when missing, bump the data version, and mirror English into `daily_devotion`.

#### Scenario: Create English devotion
- **WHEN** an editor saves a new English devotion for 2026-12-31 with two paragraphs and one prayer
- **THEN** the translation and 3 blocks exist with source `admin`
- **AND** a `daily_devotion` row exists with month `Dec`, year 2026, `paragraph_1`, `paragraph_2` and `prayer` filled
- **AND** `GET /api/v1/devotions/2026-12-31` returns it at once

#### Scenario: Update changes blocks and legacy mirror
- **WHEN** the editor updates the same date with three paragraphs, a heading and a prayer
- **THEN** the blocks are replaced in the new order
- **AND** `daily_devotion.paragraph_1` is the first paragraph, `paragraph_2` is the other paragraphs joined with a blank line, and `prayer` is the prayer block
- **AND** no extra `daily_devotion` row is created

#### Scenario: Non-English save
- **WHEN** an editor saves a Tamil translation for a date that has an English legacy row
- **THEN** only `devotion_translations` and `devotion_blocks` change
- **AND** English and the legacy row stay the same

#### Scenario: Validation errors
- **WHEN** title is empty, blocks are empty, a block body is only spaces, the language is unknown or the date is 2026-02-31
- **THEN** the response is 422 with field errors

### Requirement: Translate devotion drafts

The JWT-protected `POST /api/v1/admin/devotions/{date}/translate` endpoint SHALL translate the English devotion for that date into Tamil, Telugu, or Hindi using hosted translation services in this order: MyMemory, Bhasini, then Groq. It SHALL return translated title, verse, and blocks as a draft without writing to the database. The admin editor SHALL let the editor review and edit the draft before the normal save action persists it. The API SHALL not require a paid account or API key; Groq is skipped with a clear error when its key is missing.

#### Scenario: Review and save a Tamil draft
- **WHEN** an editor opens a date with English content, selects Tamil, and asks to translate
- **THEN** the editor receives a translated draft in its form fields
- **AND** no content is saved until the editor presses Save

#### Scenario: Translation service unavailable
- **WHEN** all configured providers fail or rate-limit the request
- **THEN** the API returns a clear error and the existing devotion remains unchanged

### Requirement: Month overview for the admin table

`GET /api/v1/admin/devotions?month=&year=` SHALL return every date in the month that exists in the legacy table or the translations, with `legacy_exists` and a `languages` list showing `exists` and `title` for each active language.

#### Scenario: Status chips
- **WHEN** 2026-12-25 has English (legacy) and Tamil translations
- **THEN** the row lists English `exists=true` with its title, Tamil `exists=true` with its title, and Telugu `exists=false`

### Requirement: Monthly PDF book generator

The JWT-protected `GET /api/v1/admin/books/status?month=&year=` endpoint SHALL return readiness for every active language: `ready_days`, `days_in_month`, `missing_dates`, `editors_message` (`exists`, `auto_translate`, text fields), `extras` (`cover` and `back`: `exists`, `auto_translate`, fields, `has_image`), `complete`, `missing`, `generated` and `generated_at`.
A language is complete when every day of the month has a devotion with blocks in that language and the Editor's desk for that `MONYYYY` exists in that language or in English (for another language it is translated automatically). English SHALL also accept its legacy `daily_devotion` and `editors_message` rows. Other languages SHALL NOT use English devotions.
The JWT-protected `POST /api/v1/admin/books/extras` endpoint SHALL accept `{ language, month, year, kind: cover|back, verse, verse_reference, title, message, image?, remove_image?, file? }` and save them in `book_extras`; images SHALL be stored in `books/assets/`. `POST /api/v1/admin/books/editor` SHALL accept `{ language, month, year, title, quote, quote_reference, content, file? }` and save the Editor's choice in `editors_message_translations`. A JSON file can fill empty text fields. Both endpoints SHALL return the updated month status.
The JWT-protected `POST /api/v1/admin/books/generate` endpoint SHALL accept `{ language, month, year }`, reject an incomplete month with 422 and the missing items, and otherwise build one A4 PDF book for that language alone: a premium cover in the style of the printed magazine (masthead, month badge, Bible verse, uploaded image or a drawing that matches the verse, publisher strip), the Editor's desk, one page per day of the month, and a premium last page (uploaded or themed picture, optional message and verse, contact card). When the language has no Editor's choice, cover text or last-page text, the English text SHALL be translated into that language. Each daily devotion SHALL stay on its assigned page; the renderer SHALL tighten font size, line height, letter spacing and block spacing as needed instead of creating continuation pages for a devotion. The Editor's desk and other non-devotion content may continue onto additional pages without being cut off. Paragraphs SHALL be justified except the center-aligned blocks. Empty pages SHALL be added before the last page when needed, so the total page count can be divided by 4 and the last page stays last.
The PDF SHALL be rendered with headless Chrome or Edge (Tamil, Telugu and Hindi drawn by the browser) and saved to `books/{LANG}/{YEAR}/{LANG}-{MON}-{YEAR}.pdf` on the archive disk while the imported original in `archival/` stays unchanged. The response SHALL be the PDF file with `Content-Disposition: attachment; filename="{LANG}-{MON}-{YEAR}.pdf"`.

#### Scenario: Complete month
- **WHEN** Tamil has all 31 devotions for 2026-12 and the Editor's desk for `DEC2026`, and the admin presses Generate PDF book
- **THEN** the admin gets `TA-DEC-2026.pdf`
- **AND** `GET /api/v1/downloads?language=ta&year=2026&month=12` lists it with `generated=true`

#### Scenario: Missing input
- **WHEN** one day or the Editor's desk is missing for the selected language
- **THEN** the status shows `complete=false` with the missing dates or Editor's desk, and generate returns 422 with that list

#### Scenario: Book uses one language only
- **WHEN** the English and Tamil data both exist for a month and the admin builds the Tamil book
- **THEN** the book text comes from the Tamil devotions and Tamil Editor's desk only

#### Scenario: Daily devotion fits one page
- **WHEN** a daily devotion is too long for the default typography
- **THEN** font size, line height, letter spacing and whitespace are compacted until the devotion remains on its assigned page
- **AND** blank pages are inserted before the back cover when needed to make the final page count divisible by four
