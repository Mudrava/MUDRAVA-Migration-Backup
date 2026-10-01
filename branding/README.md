# Branding assets

The `branding` directory contains the source artwork used by the public plugin directory. `icon.svg` is the application icon source. `studio-logo.svg` is the wordmark source. `banner.svg` is the directory banner source.

The banner copy describes portable backups, resumable exports, optional encryption and verification before restore. Host resources and format limits still apply.

Rebuild the banner with `node branding/render-banner.cjs` when Sharp is available through Node module resolution. The script reads the selected SVG sources and writes the public PNG assets under `wordpress-org/assets/` and `branding/preview.png`.

Artwork is distributed under GPL-2.0-or-later, as covered by the repository `LICENSE`.
