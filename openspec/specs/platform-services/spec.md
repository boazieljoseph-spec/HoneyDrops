# Pluggable Platform Services Specification

## Purpose

Keep cache, queue and file storage swappable by configuration, so the site runs on hosting storage today and moves to Redis and cloud storage later without code changes.

## Requirements

### Requirement: Cross-origin API access

The API SHALL apply CORS to `/api/*` and `/up`. `HONEY_CORS_ALLOWED_ORIGINS` SHALL accept a comma-separated allowlist, with `*` as the default for development. The API SHALL NOT require cookie credentials; admin routes use bearer JWT authentication.

#### Scenario: Android app calls a separate HTTPS API origin
- **WHEN** the APK is built with an API base URL and its WebView origin is included in the CORS allowlist
- **THEN** browser preflight and API requests can reach the API
- **AND** the admin API still requires a valid JWT

### Requirement: Hosted translation fallback

Admin devotion drafts and generated monthly-book text SHALL try MyMemory, then Bhasini, then Groq. A provider failure, quota response, timeout or invalid response SHALL fall through to the next provider. Groq SHALL use `GROQ_API_KEY` and `HONEY_GROQ_MODEL` on the API server; credentials SHALL NOT be sent to the browser.

#### Scenario: Earlier providers reach their daily limits
- **WHEN** MyMemory and Bhasini fail or report exhausted quotas
- **THEN** Groq is tried if its API key is configured
- **AND** a successful result is still returned as a draft when requested from the admin editor

### Requirement: Cache driver

The system SHALL use the default Laravel cache store selected by `CACHE_STORE` (`file` now; `redis` later) for all public read caching. Cache code SHALL stay inside `App\Services\Content\ContentCache` and `DevotionRepository`.

#### Scenario: Move to Redis
- **WHEN** `CACHE_STORE=redis` and the Redis connection values are set in `.env`
- **THEN** the API caches under the same versioned keys in Redis and returns the same responses
- **AND** no application code changes

#### Scenario: Data changes
- **WHEN** a write bumps `settings.data_version`
- **THEN** new requests use new keys (`hd:v{new}:...`) and old keys expire by TTL

### Requirement: Queue driver

The system SHALL keep `QUEUE_CONNECTION=database` (jobs table created) with `redis` as the later switch. Upload extraction and import SHALL run synchronously in the request today; no queue worker is required.

#### Scenario: No worker needed
- **WHEN** an admin uploads a file
- **THEN** extraction returns in the same request (about 1 second for a 36-page monthly PDF locally)

### Requirement: Private storage and cloud switch

The system SHALL store uploads and archive PDFs on private disks named by configuration:
- `HONEY_UPLOADS_DISK` for new uploads (default `local`)
- `HONEY_ARCHIVE_DISK` for `archival/...` PDFs (default `local`)

The database SHALL store only the disk name and a relative path. Files SHALL be served only through API routes. The system SHALL NOT create public URLs that depend on the local disk.

#### Scenario: Local disk today
- **WHEN** the local disk is used
- **THEN** files live under `api/storage/app/private/` and `/api/v1/downloads/...` streams PDFs

#### Scenario: Move to cloud storage later
- **WHEN** `HONEY_UPLOADS_DISK=s3`, `HONEY_ARCHIVE_DISK=s3` and an S3 disk is configured with the S3 adapter package
- **THEN** uploads and archive reads use S3 and the API responses stay the same

### Requirement: Parser engine seam

The system SHALL bind `App\Services\Parsing\PdfTextExtractor` to `SmalotPdfTextExtractor` in `AppServiceProvider`. Another PDF engine can replace it by binding a different implementation.

#### Scenario: Replace the PDF engine
- **WHEN** a new class implements `PdfTextExtractor` and is bound in `AppServiceProvider`
- **THEN** uploads use the new engine without changes in `UploadService`

### Requirement: Configuration reference

All switches SHALL live in `api/config/honey.php` and `api/.env`:
`HONEY_ADMIN_NAME`, `HONEY_ADMIN_EMAIL`, `HONEY_ADMIN_PASSWORD`, `HONEY_JWT_SECRET`, `HONEY_JWT_TTL` (minutes, default 60), `HONEY_UPLOADS_DISK`, `HONEY_ARCHIVE_DISK`, `HONEY_CACHE_TTL` (seconds), `HONEY_MAX_UPLOAD_KB`, `HONEY_AI_FIX`, `HONEY_AI_PROVIDER` (`gemini` or `groq`), `HONEY_AI_BASE_URL`, `HONEY_AI_API_KEY`, `HONEY_AI_MODEL`, `HONEY_GROQ_BASE_URL`, `GROQ_API_KEY`, `HONEY_GROQ_MODEL`, `HONEY_AI_TIMEOUT`, `HONEY_AI_MAX_CHARS`, `HONEY_AI_PAUSE_MS` (default 4000), `HONEY_AI_RETRY_WAIT`, `HONEY_AI_MAX_RETRY_WAIT` (seconds, default 60), `HONEY_BROWSER_BIN` (Chrome or Edge path for the PDF book), `HONEY_BOOK_WEBSITE`, `HONEY_BOOK_EMAIL`, `HONEY_BOOK_PHONE`, `HONEY_TRANSLATOR_EMAIL`, `HONEY_TRANSLATOR_TIMEOUT`, `HONEY_BHASINI_API_KEY`, `HONEY_BHASINI_ENDPOINT`, `HONEY_BHASINI_TIMEOUT`, plus Laravel `CACHE_STORE`, `QUEUE_CONNECTION`, `FILESYSTEM_DISK`, database and Redis connections.

Monthly book generation prints one HTML document to PDF with headless Chrome or Edge. The server finds Chrome or Edge in a usual install path, or uses `HONEY_BROWSER_BIN`. When no browser is found, generation returns a clear error and no file is written. The book generation path sets the PHP execution limit to 1200 seconds (20 minutes). Generated books live in `books/{LANG}/{YEAR}/` on the archive disk; uploaded source PDFs stay in `archival/{LANG}/{YEAR}/`.

Upload, extraction and AI text-fix paths set the PHP execution limit to 1200 seconds (20 minutes). The AI fixer runs for English, Tamil, Telugu and Hindi when the extracted text passes the script-ratio guard in `PdfMagazineParser` (`>= 0.2`); otherwise garbage text is not sent to the LLM. The default AI provider is the Google Gemini free tier (`gemini-helium`). Groq can be selected as a hosted alternative (`qwen/qwen3.8-27b`) using its OpenAI-compatible endpoint and `GROQ_API_KEY`.

Hosted translation (devotion drafts and missing book text) tries MyMemory first, then Bhasini (`https://mcp.bhasini.com/v1/translate`, AI4Bharat IndicTrans2) when MyMemory fails or is over its daily limit. Both work without an API key. `HONEY_TRANSLATOR_EMAIL` raises the MyMemory quota when set; `HONEY_BHASINI_API_KEY` is optional. When every service fails, the error lists each service's reason.

#### Scenario: Example environment file
- **WHEN** a developer copies `api/.env.example` to `api/.env`
- **THEN** every switch is listed with a safe default and no real password is included
