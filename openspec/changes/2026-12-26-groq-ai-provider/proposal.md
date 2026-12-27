# Change: Add Groq as a hosted AI text correction provider

## Why

The Gemini free-tier API can reject monthly PDF correction requests with HTTP 429. The project needs another hosted OpenAI-compatible provider that does not require running an AI model on the application server.

## What Changes

- Add `HONEY_AI_PROVIDER` selection for Gemini or Groq while preserving Gemini as the default.
- Configure Groq's OpenAI-compatible endpoint, API key and Qwen model through environment variables.
- Extend the existing PDF correction path to English, Tamil, Telugu and Hindi.
- Document the provider switch and key setup.

## Impact

- Groq is an optional hosted API and its current free-plan quotas apply; availability and limits can change.
- The app server does not host or download a model. PDF text is sent to the selected provider.
