# Hosted devotion draft translation

## Why

The PDF correction flow can hit provider rate limits. Editors need a separate no-card way to prepare devotion translations, with a human review before publication.

## What Changes

- Add a JWT-protected endpoint that translates the English devotion into Tamil, Telugu or Hindi through hosted services in order: MyMemory, Bhashini, then Groq.
- Add an admin editor action that fills an editable draft and does not save it automatically.
- Keep all provider credentials server-side. MyMemory needs no key; its optional contact email increases the documented daily allowance. Groq is the final fallback and uses the existing `GROQ_API_KEY` and Groq model configuration.

## Impact

- Uses third-party hosted translation APIs and their quotas. MyMemory limits each input segment to 500 bytes; the API splits longer passages into bounded chunks. Groq can also rate-limit requests.
- Translation quality can vary, so an editor must review the output before saving.
- API routes, admin editor, platform configuration, and admin-auth/web-frontend specs change.
