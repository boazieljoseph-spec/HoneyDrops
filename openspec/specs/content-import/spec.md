# PDF / JSON Upload and Import Specification

## Purpose

Let an admin upload a monthly PDF or a JSON file, extract the content, review a preview, and then import it in one safe, repeatable step.

## Requirements

### Requirement: Upload endpoint

`POST /api/v1/admin/uploads` (JWT) SHALL accept multipart fields: `file` (PDF or JSON, max `HONEY_MAX_UPLOAD_KB`, default 20480 KB), `kind` (`devotions` or `editors_message`, default `devotions`), and optional `language`, `month` (1-12), `year` (2000-2100).
The file SHALL be stored on the configured private disk under `uploads/{kind}/{uuid}.{ext}`. The `uploads` row SHALL store uuid, kind, disk, relative path, original name, mime, size, sha256 and the extracted payload.
A file that is not `.pdf` or `.json` SHALL return 422.
Extraction SHALL run at upload time. A failed extraction SHALL save the row with `status = "failed"` and return 422 with `message` and `data` (the upload). A successful extraction SHALL return 201 with `data.status = "extracted"` and `data.preview`.

#### Scenario: JSON upload
- **WHEN** a canonical JSON file for Tamil with two devotions is uploaded
- **THEN** the response is 201, `data.language = "ta"`, `data.status = "extracted"` and `data.preview.devotions` has 2 items

#### Scenario: Wrong file type
- **WHEN** a `.txt` file is uploaded
- **THEN** the response is 422 with an error on `file`

#### Scenario: Broken PDF
- **WHEN** a file named `*.pdf` is not a real PDF
- **THEN** the upload row has `status = "failed"`, an `error` text is stored and the response is 422 with `data.status = "failed"`

### Requirement: Context detection

The system SHALL take language, month and year from the form fields first, then from the file name pattern `EN-DEC-2026` (config mapping `EN/TA/TE/HI` and month names), then from the JSON body.
A PDF without a year SHALL use the current year and add a warning. JSON devotions SHALL carry their own `language` and `date` (or inherit the document / form language).

#### Scenario: File name hint
- **WHEN** `EN-DEC-2026.pdf` is uploaded without form values
- **THEN** `language = "en"`, `month = 12`, `year = 2026`

### Requirement: PDF extraction (English monthly layout)

The system SHALL extract text with `SmalotPdfTextExtractor` (behind the `PdfTextExtractor` interface) and parse the English monthly magazine layout with `PdfMagazineParser`:
- Remove page headers/footers (`Honey Drops for every soul ...`), "Contd" lines and "Published by:" lines.
- A devotion starts at a line matching `Weekday, Month DD` followed by `Read: ...` (tab or spaces allowed).
- The title is the following line(s) in capitals (mixed case is accepted as the first line when no capital line exists).
- The verse is the quoted text plus its reference (handles wrapped references such as `(Zechariah` + `4:6)`).
- `PRAYER` / `Prayer:` starts the prayer block; paragraphs are wrapped lines joined into one block, with a new paragraph at "Dear friends", "Dearly beloved", "Beloved", "My dear", "Brothers and sisters" or "Friends,".
- `FROM THE EDITOR'S DESK` up to the first devotion is extracted as the editor's message.
- The system SHALL add warnings: PDF text is automatic; check the preview; missing prayer or verse lines are listed; no devotions found gives a clear message.
- Only `.pdf` and `.json` are supported (no TXT uploads).
- For English, Tamil, Telugu or Hindi, the extracted text MAY be sent to an AI text fixer before parsing. The fix runs only when it is enabled and the extracted text has enough of the expected script (`PdfMagazineParser::scriptRatio >= 0.2`). Garbage extraction that does not pass that guard is not sent to the LLM and stays as extracted.
- The default AI fixer is the Google Gemini free tier (`gemini-helium`, `https://generativelanguage.googleapis.com/v1beta/openai`). The system SHALL also support Groq's OpenAI-compatible API selected with `HONEY_AI_PROVIDER=groq`, `GROQ_API_KEY`, and model `qwen/qwen3.8-27b` by default. For HTTP 429 or 503 responses, the fixer SHALL retry once only when the provider's `Retry-After` header or structured retry delay is within `HONEY_AI_MAX_RETRY_WAIT` (default 60 seconds); otherwise it SHALL keep the extracted text and show a warning. The preview warning SHALL include the provider's sanitized error message when one is returned, so quota and rate-limit causes can be distinguished. When the LLM does not answer, the upload still extracts and parses and the preview warns instead of silently faking the fix.
- Upload, extraction and AI-fix paths use a 1200-second (20-minute) PHP execution limit.

#### Scenario: Real December 2026 PDF
- **WHEN** the archived `EN-DEC-2026.pdf` is uploaded with kind `devotions`
- **THEN** the preview has 31 devotions from 2026-12-01 to 2026-12-31
- **AND** the first has read verse `Read: Matthew 2:1–12`, title `GOD’S GREATEST GIFT TO THE WORLD: JESUS CHRIST`, a verse ending `— Matthew 2:11`, paragraphs and a prayer block ending `Amen.`
- **AND** `preview.editors_message.month_year = "DEC2026"`

#### Scenario: PDF without devotion headings
- **WHEN** a text-only PDF has no `Weekday, Month DD  Read:` heading
- **THEN** the warning says no devotion headings were found and that PDF import supports English monthlies

### Requirement: JSON contract for devotions

The system SHALL accept:
```json
{
  "language": "ta", "month": 12, "year": 2026,
  "devotions": [{
    "date": "2026-12-25", "read_verse": "Read: Isaiah 9:1-7",
    "title": "...", "verse": "...",
    "blocks": [{ "type": "paragraph", "body": "..." }, { "type": "prayer", "body": "..." }]
  }]
}
```
The system SHALL also accept blocks built from `paragraph_1` / `paragraph_2` / `paragraphs` / `prayer`, and the legacy shape `{ "DailyDevotion": [{ date, read, title, sub_title, paragraph_1, paragraph_2, prayer }] }` and `{ "EditorsDesk": { content } }`.
Unknown block types SHALL become `paragraph` with a warning. Items without a valid date, language, title or blocks SHALL be skipped with a warning. Invalid JSON or a file with neither devotions nor an editor's message SHALL fail extraction with a clear message.

#### Scenario: Legacy export shape
- **WHEN** a `DailyDevotion` JSON is uploaded with form language `en`
- **THEN** `paragraph_1` with a blank line becomes two paragraph blocks, `paragraph_2` becomes a paragraph block, and `prayer` becomes a prayer block

### Requirement: JSON contract for editor's messages

The system SHALL accept `{ language, month_year, title, quote, quote_reference, content }` (also under `editors_message`) and `{ month_year, content }` with the form language. `content` paragraphs are separated by blank lines.

#### Scenario: December 2026 letter
- **WHEN** `docs/samples/editor-message-december-2026.json` is uploaded with kind `editors_message`
- **THEN** the preview shows `month_year = "DEC2026"`, the quote, the reference `John 1:14` and the content

### Requirement: Preview, then import

`GET /api/v1/admin/uploads` SHALL list the latest 50 uploads newest first without preview payloads. Filters `kind` and `status` SHALL be supported.
`GET /api/v1/admin/uploads/{id}` SHALL return the upload with `preview`.
`POST /api/v1/admin/uploads/{id}/import` (JWT) SHALL import the extracted payload and return 200 with `data` (updated upload) and `imported` summary. An optional `dates` array SHALL limit a devotions import to those dates.

#### Scenario: Import devotions
- **WHEN** an upload with 2 devotions is imported
- **THEN** `imported.devotions = 2`, `created = 2`, `updated = 0`, the upload becomes `status = "imported"` with `imported_at` and `imported_by`
- **AND** English devotions are mirrored to `daily_devotion`; non-English devotions are not

#### Scenario: Import again
- **WHEN** the same upload is imported again
- **THEN** `created = 0`, `updated = 2` and no duplicate translations or blocks exist

#### Scenario: New title on a new upload
- **WHEN** a second upload has a changed title for the same date and is imported
- **THEN** only the new title remains and the public API shows it at once

#### Scenario: Import selected dates
- **WHEN** `dates: ["2026-12-27"]` is sent for a 2-devotion upload
- **THEN** only 2026-12-27 is imported

#### Scenario: Import an editor's message
- **WHEN** an editor's message upload is imported
- **THEN** `editors_message_translations` is upserted by `(month_year, language)`, English is mirrored to `editors_message`, and `imported.editors_message.month_year` is returned

#### Scenario: Import with nothing to import
- **WHEN** the upload failed extraction, has no matching dates, or has no editor's message for the kind
- **THEN** the response is 422 with a message and the upload is not changed

#### Scenario: Skip unknown language
- **WHEN** a devotion item uses a language code that is not in `languages`
- **THEN** the item is skipped and counted in `imported.skipped` with a warning
