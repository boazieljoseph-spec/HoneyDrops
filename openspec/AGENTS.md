# OpenSpec notes for Honey Drops

This folder is the spec sheet for the Honey Drops project. Read `project.md` first.

## Structure

- `project.md` — context, stack, layout, commands, conventions, data summary.
- `specs/<capability>/spec.md` — one spec per capability. Each uses:
  - `## Purpose`
  - `## Requirements`
  - `### Requirement: <name>` with SHALL / MUST text
  - `#### Scenario: <name>` with WHEN / THEN bullets
- `changes/<date>-<name>/` — one change record: `proposal.md` (Why, What Changes, Impact) and `tasks.md` (checklist).

## How to make a change

1. Create `openspec/changes/<YYYY-MM-DD>-<short-name>/proposal.md` and `tasks.md`.
2. Update the affected `specs/<capability>/spec.md` files.
3. Write or update tests in `api/tests/` and `web/` for each changed requirement.
4. Tick tasks in `tasks.md` when done.
5. Keep `project.md` and `README.md` true: commands, routes, table names, data counts.
6. When the AI text fix does not visibly change an uploaded Tamil/Telugu/Hindi PDF, check these first: is `HONEY_AI_FIX=true` and a key present, does `PdfMagazineParser::scriptRatio` pass the `>= 0.2` guard, and does the LLM endpoint actually answer. The frequent real cause is HTTP 429 from the Gemini free tier, not a language-code bug. Storage and uploads already use the private `local` disk at `api/storage/app/private/archival`; uploads copy there automatically. The upload and AI-fix paths use a 180-second PHP execution limit.

## Capabilities

| Capability | Spec | Code |
| --- | --- | --- |
| Database | `specs/database/spec.md` | `api/database/migrations`, `api/app/Console/Commands/BackfillLegacyContent.php`, `api/database/seeders` |
| Public REST API | `specs/rest-api/spec.md` | `api/routes/api.php`, `api/app/Http/Controllers/Api/V1`, `api/app/Services/Content` |
| Admin auth and editing | `specs/admin-auth/spec.md` | `api/app/Services/Auth`, `api/app/Http/Middleware/JwtAuth.php`, `api/app/Services/Admin` |
| Content import | `specs/content-import/spec.md` | `api/app/Services/Parsing`, `api/app/Services/Uploads` |
| Web front end | `specs/web-frontend/spec.md` | `web/src` |
| Platform services | `specs/platform-services/spec.md` | `api/config/honey.php`, `api/.env.example` |
