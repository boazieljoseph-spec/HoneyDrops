# Web Front End Specification

## Purpose

Give readers an eye-pleasing, interactive, parallax reading site and give editors a simple admin panel in one React application.

## Requirements

### Requirement: Routes

The web app SHALL serve these routes:
- `/` home
- `/devotions` archive
- `/devotions/today` reader for today
- `/devotions/:date` reader for a date (YYYY-MM-DD)
- `/editors-desk` editor's letters
- `/downloads` monthly PDF list
- `/support`, `/contact`, `/privacy` ministry pages
- `/admin` and `/admin/login` admin panel
- any other path: not-found page

#### Scenario: Unknown path
- **WHEN** a reader opens `/does-not-exist`
- **THEN** the not-found page shows with links to the home page and the archive

### Requirement: Configurable API origin

The web API client SHALL use the same-origin `/api` path by default and SHALL prepend `VITE_API_BASE_URL` when it is set at build time. The configured base SHALL be used for web and bundled Android builds without exposing server credentials.

#### Scenario: Android app calls production API
- **WHEN** an Android web bundle is built with `VITE_API_BASE_URL=https://api.example.com`
- **THEN** API requests target that HTTPS origin
- **WHEN** the variable is blank
- **THEN** API requests use same-origin `/api` paths

### Requirement: Parallax hero

The home hero SHALL show a layered SVG sunrise scene (stars, glow, hills, sun, lake reflection, foreground land with trees and a hut, birds).
Layers SHALL move with scroll at different speeds and follow the pointer (`--mx`, `--my` on `.hero`), with a vignette behind the text.
Other sections SHALL use a reveal-on-scroll effect and the language cards a pointer tilt.
All motion SHALL be disabled under `prefers-reduced-motion: reduce`.

#### Scenario: Pointer over the hero
- **WHEN** the pointer moves across the hero
- **THEN** the scene layers shift by different amounts (depth per layer)
- **WHEN** the user scrolls
- **THEN** the layers translate at different speeds

### Requirement: Header and language choice

The header SHALL be transparent over the home hero and solid after scrolling or on other pages. It SHALL show the logo, navigation, a language switcher (native names, stored in `localStorage` under `hd_language`), and "Read today's devotion". On small screens it SHALL show a menu button with a mobile menu.

#### Scenario: Reading language change
- **WHEN** the reader picks தமிழ்
- **THEN** all API requests use `language=ta`, `<html lang="ta">` is set and the choice is remembered on the next visit

### Requirement: Consistent ministry logo and app icons

The web header, footer, admin sign-in, and pages using the compact brand mark SHALL use the supplied gold open-Bible-and-drops logo. Browser favicon, Apple touch icon, web app manifest icons, and Android launcher icons SHALL use the same mark with suitable transparent or dark-green backgrounds and size-specific padding.

#### Scenario: Open site or install app
- **WHEN** the site is viewed in a browser, added to a phone home screen, or launched as the Android app
- **THEN** the Honey Drops open-Bible-and-drops logo is shown in the appropriate icon shape and size

### Requirement: Today's devotion on the home page

The home page SHALL show today's devotion from `GET /api/v1/devotions/today`: the floating hero card (date, title, verse, link), the "Today's Devotion" section (nativity photo, read reference, reading time, language, title, verse, up to 3 paragraphs, prayer card, "Read full devotion"), a date picker that opens the reader, share and copy-link, and a Listen button (Web Speech API) where supported.
When today has no devotion, the page SHALL show a clear message with a link to the archive.
When today's language is missing, the page SHALL say that English is shown and the translation is coming soon.

#### Scenario: 25 December 2026 in English
- **WHEN** the home page loads on 2026-12-25
- **THEN** the hero card and today section show `JESUS' NAME ABOVE ALL NAMES`, `Isaiah 9:1–7` and the prayer card

#### Scenario: Tamil selected without a Tamil translation
- **WHEN** the reader selects தமிழ் on 2026-12-25
- **THEN** the page shows a "Showing English · Tamil coming soon" note and the English content

### Requirement: Interactive archive calendar

The home archive panel and the archive page SHALL use `ArchiveExplorer`:
- Month calendar (weeks start Monday) fed by the calendar API; days with a devotion are clickable; filled gold dot = translation in the current language, hollow dot = English fallback; today gets a ring; the selected day is gold.
- Selected-day card with the day number, weekday, title, read reference and an open button that goes to the reader.
- Date input with a "Find devotion" button (goes straight to the reader) and quick chips: Today, Last week, This month, Christmas 2025.
- The archive page SHALL also list the month's devotions with day, weekday, title and read reference.

#### Scenario: Pick another day
- **WHEN** the reader clicks a day in the calendar
- **THEN** the selected card shows that day's title and the arrow opens `/devotions/{date}`

#### Scenario: Month with no content yet
- **WHEN** a month has no devotions
- **THEN** the empty day cells are not clickable and the page says so

### Requirement: Reader page

The reader SHALL show: reading progress bar, back link, date line, title, verse blockquote with reference, meta chips (read reference, minutes, language), language pills, text size control (Small/Medium/Large), Listen/Stop, copy link, share, a fallback notice when the requested language is missing, and the article on a paper card.
Blocks SHALL render as paragraphs (with a drop cap on the first English paragraph), headings, and a highlighted prayer card. Prev/next day cards SHALL link to the days before and after.
Missing dates SHALL show a friendly message with links to today and the archive. Errors SHALL show a Try again button.

#### Scenario: Devotion with many paragraphs and a prayer
- **WHEN** the reader opens a date with 4 blocks (3 paragraphs, 1 prayer)
- **THEN** all 4 blocks render in order and the prayer appears in a gold card

#### Scenario: Text size
- **WHEN** the reader presses A+
- **THEN** the article text grows one step (Medium to Large) and the paragraph measure stays readable

### Requirement: Editor's Desk, Downloads and ministry pages

- Editor's Desk SHALL open the newest letter, allow choosing another month, allow language choice with fallback notice, and show the letter on a paper card with title, quote, paragraphs and signature. Its prayer-and-Bible photo SHALL use a landscape crop that keeps both subjects visible beside the letter at desktop sizes.
- Downloads SHALL group the PDFs from the API by language with month, file name and size, and show "coming soon" for languages without PDFs.
- Support SHALL show the mission text, NEFT / mobile transfer note, bank details and contact links.
- Contact SHALL show the address, phone, email and prayer request link.
- Privacy SHALL explain that the site collects no personal data and only stores the chosen language in the browser.

#### Scenario: December 2026 letter
- **WHEN** the reader opens `/editors-desk`
- **THEN** DEC2026 shows with the quote "The Word became flesh and made His dwelling among us." and reference John 1:14

#### Scenario: Downloads
- **WHEN** the reader opens `/downloads`
- **THEN** English lists 12 PDFs for 2026 and Tamil, Telugu and Hindi show coming soon

### Requirement: Admin panel

`/admin` SHALL be a separate layout (no site header or footer) with a sign-in screen and two tabs.
- Sign in: email and password, stores the JWT in `localStorage` (`hd_admin_token`) with its expiry; a 401 response clears the token and returns to the sign-in screen.
- "Devotions by date": month table (date rows with one chip per language; ✓ with title when saved, "+ Add" when missing), and a form for date, language, read verse, title, verse and an ordered block editor (paragraph / prayer / heading, add, move up/down, remove). The form loads by date and language and explains when content comes from the legacy English row. Save calls create (new) or update (existing); success messages appear and the month table refreshes.
- For Tamil, Telugu and Hindi, the devotion form SHALL offer a hosted translation action from the English entry. It SHALL fill an editable draft and clearly state that the draft is not saved until the editor presses Save.
- "PDF / JSON upload": kind, file, optional language/month/year, "Upload and extract", preview with warnings, selectable devotion rows, "Import selected", editor's message preview with import, upload history with "View".
- The admin panel SHALL repeat the JSON format under "Show the JSON format".

#### Scenario: Add a Tamil devotion
- **WHEN** the editor picks a date and தமிழ், fills the fields and presses "Save new devotion"
- **THEN** the entry is created, the zone says it is saved, the month table chip turns to ✓ and the public reader shows the Tamil text

#### Scenario: Import a PDF
- **WHEN** the editor uploads `EN-DEC-2026.pdf` as devotions
- **THEN** the preview lists 31 devotions with checkboxes, warnings are shown, and pressing "Import selected" imports the checked dates and reports new/updated counts

### Requirement: Accessibility and visual basics

The site SHALL use semantic headings and buttons, `aria-label` on icon buttons, visible focus rings, alt text on images, and readable contrast on cream and forest backgrounds. Typography SHALL use Fraunces for headings and Manrope for body text, with Noto Serif/Sans fallbacks for Tamil, Telugu and Hindi.

#### Scenario: Keyboard focus
- **WHEN** a user tabs through the page
- **THEN** each button and link shows a gold focus ring
