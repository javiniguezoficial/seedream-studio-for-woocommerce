# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [1.0.2] - 2026-12-07

### Fixed
- The estimated cost in History counted images generated before a price per image was configured as 0. Jobs without a stored price now use the current price (statistics, task log and CSV); jobs with a stored price keep it.

## [1.0.1] - 2026-12-01

### Fixed
- `Call to undefined function SeedreamStudio\wp_tempnam()` when saving generated images in REST requests (Creative Studio) and WP-Cron (batches): `wp-admin/includes/file.php` is now loaded where needed (result download, reference re-encoding, layer ZIP export).
- Any unexpected error after BytePlus has returned images now leaves the job *completed* with recoverable downloads instead of *interrupted*; a successful "Retry download" marks the job completed.

### Added
- "Retry download" button in the Creative Studio error panel (no new request).
- HTTP-level test suite (`tests/integration/run-http.py`) that drives the plugin through real REST and WP-Cron requests.

## [1.0.0] - 2026-12-01

### Added
- Creative Studio with paginated product search (name, SKU, ID, category), reference image selection and before/after comparator.
- Generation modes: commercial photo, lifestyle (6 presets), consecutive editing (5 quick actions, version history), transparent PNG (native RGBA), layer decomposition (max_images, rich-text OCR, reconstruction, ZIP + JSON manifest), ad creatives (square/horizontal/vertical) and free prompt.
- BytePlus ModelArk client for `POST /images/generations` and `GET /models` with typed error mapping, Retry-After support and cost-safe retry policy.
- SSRF-safe streaming downloads with content validation; results imported into the media library with provenance metadata.
- Explicit actions: set as main image, add/remove gallery, marketing asset, review status, delete generated image, restore original images.
- Batch processing on WooCommerce Action Scheduler: sequential persistent queue, progress, cancellation, pause on account errors, manual retries, recovery of interrupted jobs, diagnostics.
- History and statistics with reported usage, local estimates, filters and formula-safe CSV export.
- Settings with encrypted API key storage (XChaCha20-Poly1305 / AES-256-GCM), wp-config constant override, connection test, limits and retention.
- English and Spanish (Spain) translations, including JavaScript.
- PHPUnit unit tests, WordPress integration test suite, PHPCS configuration.
