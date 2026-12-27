# Database Specification

## Purpose

Keep the old Honey Drops tables unchanged and add normalized tables for many paragraphs, all languages, uploads, admin users and settings.

## Requirements

### Requirement: Legacy tables stay unchanged

The system SHALL keep `daily_devotion` and `editors_message` with their existing columns.

#### Scenario: Live database already has the legacy tables
- **WHEN** `php artisan migrate` runs on `honeydropsdb`
- **THEN** migration `2026_12_25_000100_create_legacy_tables_if_missing` creates nothing and changes nothing

#### Scenario: Fresh database or test database
- **WHEN** the legacy tables are missing
- **THEN** the migration creates `daily_devotion` (id, date, month varchar(3), year year(4), read_verse, title, verse, paragraph_1, paragraph_2, prayer; InnoDB, utf8mb4_general_ci, primary key id) and `editors_message` (month_year char(7), content text)
- **AND** the migration never drops them on rollback

### Requirement: Languages table

The system SHALL store supported languages in `languages` (code PK up to 10 chars, name, native_name, direction, is_active, sort_order, timestamps).

#### Scenario: Seeded languages
- **WHEN** the seeder runs
- **THEN** `en` (English), `ta` (Tamil, தமிழ்), `te` (Telugu, తెలుగు) and `hi` (Hindi, हिन्दी) exist in that order

### Requirement: Devotion translations

The system SHALL store one row per date and language in `devotion_translations` (id, devotion_date date, language_code FK to `languages.code`, read_verse text, title text, verse text, source `legacy|admin|import`, timestamps), with a unique key on `(devotion_date, language_code)` and an index on `(language_code, devotion_date)`.

#### Scenario: Same date in two languages
- **WHEN** English and Tamil rows exist for 2026-12-25
- **THEN** both rows exist and the English row does not change when Tamil is written

### Requirement: Devotion blocks

The system SHALL store paragraphs, headings and prayers as ordered rows in `devotion_blocks` (id, translation_id FK cascade, position smallint, type `paragraph|prayer|heading`, body mediumText), with a unique key on `(translation_id, position)`.

#### Scenario: Many paragraphs
- **WHEN** a devotion with 10 paragraph blocks is saved
- **THEN** 10 rows exist with positions 1 to 10 and the reader shows them in that order

### Requirement: Editor's message translations

The system SHALL store editor letters in `editors_message_translations` (id, month_year, language_code FK, title nullable, quote nullable, quote_reference nullable, content longText, source, timestamps), with a unique key on `(month_year, language_code)`.

#### Scenario: Letter in two languages
- **WHEN** DEC2026 exists in English and Hindi
- **THEN** each language is one row and the public API returns the requested one

### Requirement: Uploads table

The system SHALL store every upload in `uploads` (id, uuid unique, kind `devotions|editors_message`, disk, path relative, original_name, mime, size, sha256, language_code nullable, month nullable, year nullable, status `extracted|imported|failed`, extracted longText JSON, warnings JSON, error, imported_at, imported_by FK admin_users nullOnDelete, timestamps).

#### Scenario: Private path only
- **WHEN** a file is uploaded
- **THEN** `path` is a relative path such as `uploads/devotions/{uuid}.pdf`
- **AND** no full URL is stored

### Requirement: Admin users and settings

The system SHALL store admin accounts in `admin_users` (id, name, email unique, password hashed, token_version default 0, last_login_at nullable, timestamps) and key-value pairs in `settings` (name PK, value). Laravel `cache` and `jobs` tables stay for the database drivers.

#### Scenario: Data version
- **WHEN** content is written or imported
- **THEN** `settings.data_version` increases by one

### Requirement: English backfill

The system SHALL provide `php artisan honeydrops:backfill` to copy English `daily_devotion` rows into `devotion_translations` + `devotion_blocks` (source `legacy`) and real `editors_message` rows into `editors_message_translations`.
The command SHALL skip translations that already exist unless `--force` is given.
Paragraph fields SHALL be split on blank lines; single line breaks stay inside a block.
When the legacy `paragraph_2` ends with a copy of the `prayer` text (the old export put it in both places and dropped the spaces in the `prayer` column at line breaks), the command SHALL move that copy into the prayer block and remove it from the paragraphs. The comparison ignores whitespace.
Common mojibake sequences (`â€“`, `â€™`, `Ã©`, and so on) SHALL be repaired in the new tables only.
With `--force`, the command SHALL replace only `source = "legacy"` rows; translations from admin edits or uploads (English letters with `source = "import"`) stay.

#### Scenario: First run
- **WHEN** backfill runs on the fresh import
- **THEN** 2,922 English translations and 8,641 blocks are written
- **AND** the legacy table is not changed
- **AND** the data version increases once

#### Scenario: Second run without force
- **WHEN** backfill runs again and an English translation was edited
- **THEN** the edited translation is kept
