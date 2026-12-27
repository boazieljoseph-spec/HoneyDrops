# Change: Respect AI provider rate-limit retry hints

## Why

Tamil PDF repair can receive HTTP 429 from the Gemini endpoint. This is a rate-limit response, not an AI request timeout. The fixer retried once, but it only understood a numeric `Retry-After` header and could retry too soon when the provider returned an HTTP date or a structured retry delay.

## What Changes

- Parse numeric and date-form `Retry-After` headers, Google-style structured `retryDelay` values, and a retry delay stated in the provider error message.
- Retry one time only when the provider's delay is within `HONEY_AI_MAX_RETRY_WAIT` (default 60 seconds). Keep the extracted text and show the existing warning if the delay is longer or the retry still fails.
- Preserve the provider's sanitized error message in the preview warning and AI check command so the cause (quota metric, model limit, or generic exhaustion) is diagnosable without exposing credentials.
- Pace chunks at a default 4-second interval to reduce per-upload RPM pressure; operators can tune this to their project's actual model quota.
- Document the new setting in the config, example environment, and content import/platform specifications.

## Impact

- Short-lived rate limits can recover when the provider indicates a retry window within the configured cap.
- Increasing `HONEY_AI_TIMEOUT` does not resolve exhausted provider quota. Longer reset windows still need available quota or a provider plan/key with sufficient quota.
- The existing 120-second request timeout and 180-second PHP execution limit are unchanged.
