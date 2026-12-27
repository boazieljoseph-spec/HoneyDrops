# Brand logo refresh

## Why

The ministry supplied a new open Bible, cross, and drop logo and wants it used consistently across the website and mobile app.

## What Changes

- Crop the supplied image and remove its textured background for use as a transparent brand mark.
- Replace the shared React mark used by the site header, footer, admin screens and content pages.
- Generate browser favicon, Apple touch, PWA and Android launcher icon sizes from the same artwork.

## Impact

- Web assets, the shared logo component, HTML metadata, PWA manifest and Android launcher resources change.
- The checked-in debug APK could not be rebuilt in this environment because Gradle's distribution download is blocked by network restrictions. Rebuild it after opening the Android project in a network-enabled environment.
