# Change record index

- `2026-12-25-initial-build` — initial platform build, database, public API, admin auth, content import, web front end, local launch.
- `2026-12-26-ai-text-fix-and-execution-time` — AI text fix for Tamil/Telugu/Hindi PDFs and the 180-second PHP execution limit. Main record: `OPENSPEC-CHANGES.yaml`. Internal note: `TROUBLESHOOTING.md`.
- `2026-12-26-ai-rate-limit-retry` — honor provider retry hints for temporary AI 429/503 responses and bound the wait by configuration.
- `2026-12-26-groq-ai-provider` — add an optional hosted Groq provider for English, Tamil, Telugu and Hindi PDF text correction.
- `2026-12-26-hosted-devotion-translation` — add no-key MyMemory draft translation to the admin devotion editor.
- `2026-12-26-brand-logo-refresh` — replace the Honey Drops brand mark across the site, browser, PWA and Android app icons.
- `2026-12-27-editor-desk-and-book-layout` — align the Editor's Desk image and keep daily devotions on one page while maintaining print signatures divisible by four.
- `2026-12-27-deployment-migration-guide` — document safe database/files migration, production deployment and Android release, with build-time API-origin support.
