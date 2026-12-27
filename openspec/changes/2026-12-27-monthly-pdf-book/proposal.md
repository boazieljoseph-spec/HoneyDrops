# Monthly PDF book generator

## Why

Editors import a monthly PDF for each language and then still have to make the final monthly book by hand. The admin panel already holds the complete month in the database (every day's devotion plus the Editor's desk). With that data, the admin can generate the monthly book in one step for a chosen language.

## What Changes

- New admin API `GET /api/v1/admin/books/status?month=&year=` shows, for every language, how many devotions are ready, missing dates, whether the Editor's desk exists, and whether a generated book already exists.
- New admin API `POST /api/v1/admin/books/generate` builds the book for one language only when all days exist for that month and the Editor's desk exists in that language or in English (then it is translated). It returns an error that lists the missing input when the month is not complete.
- New admin APIs `POST /api/v1/admin/books/extras` and `POST /api/v1/admin/books/editor` save optional cover verse, cover image, last-page title, message, verse, image and the Editor's choice for one language and month (form fields or a JSON file). They are stored in the new `book_extras` table; images are stored in `books/assets/`.
- When a language has no Editor's choice, cover text or last-page text, the English text is translated into that language with the configured AI service or MyMemory.
- New `App\Services\Books` classes:
  - `MonthlyBookService` collects one language's month data and checks completeness. English can use legacy English rows; other languages never use English.
  - `BookHtmlBuilder` builds the book pages: a premium cover in the style of the imported magazine (masthead, month badge, Bible verse, uploaded image or a drawing that matches the verse, publisher strip), the Editor's desk, one page per day (date heading, read verse, title, verse, paragraphs, prayer), and a premium last page (uploaded or themed picture, optional message and verse, contact card). A small script moves long text to continuation pages, adds empty pages before the last page so the total page count can be divided by 4, and numbers the pages. Paragraphs are justified; center-aligned text stays centered.
  - `BookPdfRenderer` prints the HTML to A4 PDF with headless Chrome or Edge, so Tamil, Telugu and Hindi text draws correctly.
  - `BookLabels` holds the book text, month names and weekday names for English, Tamil, Telugu and Hindi.
- The generated PDF is saved to `books/{LANG}/{YEAR}/{LANG}-{MON}-{YEAR}.pdf` on the archive disk. The imported archive PDF in `archival/` stays unchanged.
- `GET /api/v1/downloads` and `GET /api/v1/downloads/{year}/{month}/{language}` now use the generated book when it exists, and mark such items with `generated: true`.
- New admin tab **PDF book** with month and year selectors, readiness per language, and a **Generate PDF book** button. The button downloads the PDF and shows the saved state.
- New config `honey.books` with `HONEY_BROWSER_BIN`, `HONEY_BOOK_WEBSITE`, `HONEY_BOOK_EMAIL` and `HONEY_BOOK_PHONE`.

## Impact

- New routes under `/api/v1/admin/books/*` (JWT protected).
- New storage folder `books/` beside `archival/` and `uploads/`.
- Admin front end: new tab in `AdminApp`, new `AdminBooks` component and styles.
- Server needs Chrome or Edge for PDF generation (found automatically on Windows; set `HONEY_BROWSER_BIN` on Linux or when it is in another place).
- New migration `book_extras` table. No change to the legacy tables.
- New config `honey.books` prefix now also holds `books/assets/` images.
