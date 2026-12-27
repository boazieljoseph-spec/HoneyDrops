# Public REST API Specification

## Purpose

Serve devotions, editor letters, languages and PDF downloads as JSON under `/api/v1`, with English as the fallback language and versioned caching.

## Requirements

### Requirement: Language list

`GET /api/v1/languages` SHALL return active languages ordered by `sort_order` as `{ "data": [{ code, name, native_name, direction }] }`.

#### Scenario: Default list
- **WHEN** the client calls `/api/v1/languages`
- **THEN** the response has 4 items and starts with `en`

### Requirement: Today's devotion

`GET /api/v1/devotions/today?language={code}` SHALL return the devotion for today's date in `Asia/Kolkata`.

#### Scenario: Devotion exists
- **WHEN** today is 2026-12-25 and the client asks for `en`
- **THEN** the response is 200 with `data.date = "2026-12-25"`, `title`, `read_verse`, `read_reference`, `verse`, `blocks`, `read_minutes`, `available_languages`, `is_fallback`

#### Scenario: Nothing published for today
- **WHEN** no row exists for today
- **THEN** the response is 404 with a JSON `message`

### Requirement: Devotion by date

`GET /api/v1/devotions/{YYYY-MM-DD}?language={code}` SHALL return one devotion. A date that is not a real calendar date SHALL return 404.

#### Scenario: Legacy row not backfilled yet
- **WHEN** the date exists only in `daily_devotion`
- **THEN** the API returns it as English, built from `daily_devotion` fields, with `is_fallback = true` for non-English requests

### Requirement: Language fallback

The system SHALL return the requested language when a translation exists. When it does not exist, the system SHALL return English with `language = "en"`, `requested_language = "{code}"` and `is_fallback = true`.

#### Scenario: Tamil translation missing
- **WHEN** the client asks for `language=ta` and only English exists
- **THEN** the response is 200, `is_fallback` is true and the content is English

#### Scenario: Unsupported language code
- **WHEN** the client sends `language=xx`
- **THEN** the response is 422 with a validation error for `language`

### Requirement: Legacy response fields

The single-devotion response SHALL also include the old field names `read`, `sub_title`, `paragraph_1` (first paragraph block), `paragraph_2` (remaining paragraph blocks joined with a blank line) and `prayer` (first prayer block body).

#### Scenario: Old client reads the new API
- **WHEN** an old client reads `data.read`, `data.sub_title`, `data.paragraph_1`, `data.paragraph_2` or `data.prayer`
- **THEN** each field is present and filled from the blocks

### Requirement: Month list and calendar

`GET /api/v1/devotions?month={1-12|Jan..Dec}&year={YYYY}&language={code}` SHALL return summaries (`date`, `language`, `is_fallback`, `title`, `read_verse`, `read_reference`) sorted by date.
`GET /api/v1/devotions/calendar?month=&year=&language=` SHALL return `[{ date, native, available }]` for every date that has a translation in the language (`native`) or in English (`available`).

#### Scenario: Mixed translations
- **WHEN** Dec 2026 has English on the 24th and Tamil + English on the 25th and the client asks for `language=ta`
- **THEN** the list has 2 rows: the 24th with `is_fallback = true` and the 25th with `is_fallback = false`
- **AND** the calendar marks the 24th `native=false, available=true` and the 25th `native=true, available=true`

#### Scenario: Defaults and bad input
- **WHEN** `month` and `year` are omitted
- **THEN** the current month and year are used
- **WHEN** `month=13`
- **THEN** the response is 422

### Requirement: Editor's messages

`GET /api/v1/editors-message` SHALL list available letters as `[{ month_year, sort, languages }]`, newest first. Real legacy rows count as English; the placeholder text `From the Editor` is ignored.
`GET /api/v1/editors-message/{MONYYYY|YYYY-MM}?language={code}` SHALL return `{ month_year, language, requested_language, is_fallback, title, quote, quote_reference, content, paragraphs, available_languages }`, where `paragraphs` is the content split on blank lines.

#### Scenario: Letter language missing
- **WHEN** DEC2026 exists only in English and the client asks for `hi`
- **THEN** the response is 200 with `is_fallback = true`

#### Scenario: Letter not found
- **WHEN** the month has no letter (or the month format is invalid)
- **THEN** the response is 404

### Requirement: PDF downloads

`GET /api/v1/downloads` SHALL scan the archive disk folders `archival/{LANG}/{YEAR}/{LANG}-{MON}-{YEAR}.pdf` (imported monthly PDFs) and `books/{LANG}/{YEAR}/{LANG}-{MON}-{YEAR}.pdf` (generated monthly books) and return `[{ language, language_name, native_name, year, month, month_name, filename, size, url, generated }]`, newest first. When both files exist for the same month and language, the generated book SHALL be listed once with `generated: true`.
`GET /api/v1/downloads/{year}/{month}/{language}` SHALL stream the generated book when it exists, otherwise the imported archive PDF, with `Content-Type: application/pdf`, or return 404 when neither file is present. The imported file in `archival/` SHALL stay unchanged.

#### Scenario: English 2026 archive present
- **WHEN** the archive holds the 12 English 2026 PDFs and no generated books
- **THEN** `/api/v1/downloads` returns 12 items and the first is December 2026 with URL `/api/v1/downloads/2026/12/en` and `generated=false`

#### Scenario: Generated book for a month
- **WHEN** the admin generates the Tamil book for 2026-12
- **THEN** `/api/v1/downloads` lists `TA-DEC-2026.pdf` once with `generated=true` and the download URL serves that generated PDF

### Requirement: Versioned read cache

The system SHALL cache public read results under keys `hd:v{data_version}:...` using the default Laravel cache store (`file` now, `redis` later) with TTL `HONEY_CACHE_TTL` (default 3600s).
Reads SHALL NOT use cache tags or Lua scripts, so the file and Redis drivers behave the same.

#### Scenario: Content changes
- **WHEN** an admin saves a devotion
- **THEN** `data_version` increases and the next public request reads fresh data
