# Deployment and migration guide

## Why

Honey Drops needs a safe move procedure for the legacy MySQL content, new Laravel tables, private PDFs, production web app, and Android build. The Android WebView also needs an explicit API origin when it is not served from the website's own origin.

## What Changes

- Document backups, restore, non-destructive migrations, optional legacy backfill, private file copy, Laravel deployment, static web deployment, and Android signing/build steps.
- Add optional build-time `VITE_API_BASE_URL`; blank keeps the existing same-origin web API behavior.
- Configure Laravel CORS for `/api/*` and `/up` with a configurable origin allowlist for a separately hosted API and Capacitor WebView.

## Impact

- Web API client can target a separately hosted HTTPS API in bundled mobile builds.
- A new production migration guide is linked from the README.
