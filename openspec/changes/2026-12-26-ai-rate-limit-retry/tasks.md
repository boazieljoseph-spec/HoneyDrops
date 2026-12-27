## AI provider rate-limit handling

- [x] Parse provider retry delay hints from headers and response payloads.
- [x] Bound retry waits with `HONEY_AI_MAX_RETRY_WAIT`.
- [x] Surface the sanitized provider error detail in preview warnings and CLI diagnostics.
- [x] Slow default chunk pacing to reduce request-per-minute bursts.
- [x] Update the content-import and platform-service specifications.
- [ ] Verify transient rate-limit recovery against the configured AI provider.
