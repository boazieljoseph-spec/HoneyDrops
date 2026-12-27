# Tasks — Monthly PDF book generator

- [x] Add `honey.books` config and `HONEY_BROWSER_BIN` / `HONEY_BOOK_*` to `.env.example`
- [x] Add `BookLabels` with English, Tamil, Telugu and Hindi labels, month names and weekdays
- [x] Add `BookHtmlBuilder`: cover (colour art, masthead, month badge, verse, publisher), Editor's desk, devotion pages, last contact page, page numbering and continuation pages
- [x] Add `BookPdfRenderer` using headless Chrome or Edge, with browser lookup and clear error
- [x] Add `MonthlyBookService`: completeness check, one-language data, save generated PDF to `books/`
- [x] Add `AdminBookController` and routes `GET books/status`, `POST books/generate`
- [x] Make Downloads prefer generated books and return `generated`
- [x] Add **PDF book** tab in the admin panel (`AdminBooks`, `adminApi`, `AdminApp`, styles)
- [x] Add `AdminBookTest` (status, legacy English, incomplete month, generation and downloads, generated book preference)
- [x] Check a real generated book: 35 A4 pages for English December 2026; cover, Editor's desk, devotion pages and last page looked right
- [x] Check the admin tab in the browser and generate the English December 2026 book from the button
- [x] Update specs (`admin-auth`, `rest-api`, `platform-services`) and `project.md` / `README.md`
- [x] Add optional cover, Editor's choice and last-page inputs and uploads (`book_extras` table, `BookExtrasService`, `AdminBooks` form)
- [x] Translate English Editor's desk, cover and last-page text into other languages when they are not provided
- [x] Add justified paragraphs, premium front/last pages with themed or uploaded images, and empty padding pages so the page count can be divided by 4
- [x] Extend `AdminBookTest` for translation fallback, uploads, removal, themed art, justification and page padding
- [x] Check a real generated book: 36 A4 pages (divisible by 4), last page remains the contact page, and previewed the cover and last page
