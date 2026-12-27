# How to check when the AI Google text fix is not correcting Tamil / Telugu / Hindi PDFs

## What the app already does
It runs one AI text-fix path for Tamil, Telugu and Hindi. It does not have a per-language bug path. Before it sends extracted PDF text to the LLM, it checks that:
- `HONEY_AI_FIX=true` and a key is present.
- The upload language is `ta`, `te` or `hi`.
- `PdfMagazineParser::scriptRatio($extractedText, $language) >= 0.2`.

If that guard fails, the text is not sent to the LLM. The preview keeps the normal warning for broken/not readable extraction.

## Why an uploaded PDF may still look unchanged
1. AI fix is off or has no key in `.env`.
2. The PDF text is mostly garbage for that script, so the ratio guard stops it.
3. The LLM endpoint returns HTTP 429 (free-tier quota/rate limit) or does not answer. The app retries once when the provider's retry hint is within `HONEY_AI_MAX_RETRY_WAIT` (default 60 seconds); if the quota reset is longer or the retry still fails, the extracted text stays as is and the preview warns. Raising `HONEY_AI_TIMEOUT` does not fix HTTP 429 because the provider has already answered and refused the request.
4. The upload timed out before extraction/AI could finish. The app now sets 180 seconds for the upload, import and AI-fix paths.

## What to check first on a real upload
- Confirm the upload row has `status=extracted` and the preview warning mentions AI.
- If the warning says AI did not work but the text still looks broken, check the HTTP response to the LLM call. The last observed real failure was HTTP 429 from `gemini-helium`, not app code.
- If the upload fails entirely, check the PHP execution limit on the server. The app sets it to 1200 seconds (20 minutes); if the host enforces a stricter global limit, set `max_execution_time=1200` there too.

## Files of record
- `api/app/Services/Uploads/UploadService.php`
- `api/app/Services/Ai/LlmTextFixer.php`
- `api/app/Providers/AppServiceProvider.php`
- `api/config/honey.php`
- `api/app/Services/Parsing/PdfMagazineParser.php`
