# Architecture

## Overview

```
Browser (admin UI, vanilla JS)                      WordPress (PHP 8.1)                         BytePlus ModelArk
─────────────────────────────                       ───────────────────                         ─────────────────
studio.js / batch.js / history.js ── wp.apiFetch ─▶ Rest_Controller (seedream-studio/v1)
                                    (wp_rest nonce)   │ permission_callback + per-product checks
                                                      ▼
                                                  Generation_Manager ── build_payload ──▶ Api_Client ── HTTPS ──▶ POST /api/v3/images/generations
                                                      │      ▲              (Image_Preparer:                      GET  /api/v3/models
                                                      │      │               Base64 in memory)
                                                      │      └── normalize_items (documented fields only)
                                                      ▼
                                                  Safe_Downloader ── HTTPS (public IPs only) ──▶ temporary result URLs (24 h)
                                                      ▼
                                                  Media_Manager ── media_handle_sideload ──▶ Media library (attachment + meta)
                                                      ▼
                                                  Job_Repository / Result_Repository ──▶ wp_seedream_jobs / _results / _batches

Batch page ─▶ Batch_Processor::create ─▶ jobs (pending) ─▶ Action Scheduler: seedream_studio_run_batch
                                                             └─ one job per run → Generation_Manager::execute → re-schedule
```

## Components

| Class | Responsibility |
| --- | --- |
| `Plugin` | Service container, hook wiring, WooCommerce detection, text domain. |
| `Installer` | Activation, `dbDelta` schema, versioned migrations (`seedream_studio_db_version`), deactivation (unschedules actions, pauses batches), data cleanup. |
| `Capabilities` | All authorization decisions (filterable capabilities, per-product `edit_post`). |
| `Settings` | Settings API registration, defaults, sanitization, last connection check. |
| `Credentials` | API key: wp-config constant priority, authenticated encryption, masking. |
| `Model_Catalog` | Documented model IDs and capabilities, official size table, validation rules. |
| `Api_Client` | Only HTTP client for ModelArk. Fixed base URL, Bearer auth, timeouts, error mapping, Retry-After, scrubbed debug logging. |
| `Api_Exception` | Typed errors: category, HTTP status, API code, `retryable`, `uncertain`, `retry_after`. |
| `Image_Preparer` | Reference → validated data URI (format conversion, downscaling, memory check, path traversal guard). |
| `Safe_Downloader` | SSRF-safe streaming download + image validation + PNG alpha detection. |
| `Media_Manager` | Attachments, provenance meta, main image/gallery changes, original image memory/restore, safe deletion. |
| `Product_Manager` | Paginated search via `wc_get_products()` and the product data store; product details. |
| `Prompt_Library` | Translatable default prompts, presets, ad prompt builder. |
| `Generation_Manager` | Validation (`normalize`), daily limit, job creation, payload building, execution, failure policy, download retry. |
| `Layer_Manager` | Layer data for the UI, manifest, ZIP export. |
| `Batch_Processor` | Action Scheduler runner, locks, cancellation, pause/resume, retries, recovery, diagnostics. |
| `Job_Repository` / `Result_Repository` | Prepared SQL on custom tables, atomic claims, statistics. |
| `History` | Statistics aggregation and CSV streaming. |
| `Rest_Controller` | REST routes and response shaping. |
| `Admin` | Menus, page-scoped assets, views, ZIP/CSV/cleanup handlers. |
| `Privacy` | Privacy policy suggestion. |

## Data model

**`wp_seedream_jobs`** — one row per API request (or pending request): product, user, mode, status
(`pending`, `processing`, `completed`, `failed`, `cancelled`, `interrupted`), model, prompt, sanitized
params (never Base64), source attachment, parent job (edit chains), requested/generated/saved images,
reported usage (input images, output tokens), configured price snapshot and estimated cost, error code
and message, attempts, API request/failure counters, `not_before` (rate-limit delay), temporary
`pending_downloads` (≤ 24 h) and timings.

**`wp_seedream_results`** — one row per saved file: job, product, attachment, kind (`image`,
`layer_base`, `layer`), `z_index`, layer name/description, `bounding_box`, `text_recognition`, size,
format, actual background, alpha flag, review status (`pending`, `approved`, `needs_review`,
`discarded`) and marketing flag.

**`wp_seedream_batches`** — batch status (`queued`, `processing`, `paused`, `cancelling`,
`cancelled`, `completed`), mode, prompt, params, totals and timestamps. Counts are derived from jobs.

## Generation lifecycle

1. `POST /jobs` → `Generation_Manager::normalize()` validates mode, product permission, reference
   ownership, prompt length, size (official tiers or W×H within documented pixel/aspect limits) and the
   daily limit, then stores *pending* jobs (one per requested image).
2. `POST /jobs/{id}/run` → atomic `UPDATE … SET status='processing' WHERE status='pending'` (prevents
   duplicate requests), then `execute()`: build payload → `Api_Client::generate()` → record usage →
   store temporary URLs → download/validate/import each image → result rows → `completed`.
3. If the browser connection drops, PHP continues (`ignore_user_abort`) and the UI polls `GET /jobs/{id}`.

### Failure policy

| Error | Job status | Automatic retry |
| --- | --- | --- |
| 429 rate limit / `ServerOverloaded` (batch) | `pending` with `not_before` | Yes, ≤ 3 attempts, honours Retry-After |
| 4xx (auth, balance, model, moderation, parameters) | `failed` | No (batch pauses on account errors) |
| 5xx with error body | `failed` | No (manual) |
| Timeout / unreadable or incomplete success response | `interrupted` | **Never** (may be billed) |
| Download failure after success | `completed` + `download_partial` | Manual "Retry download" (≤ 24 h, no new request) |
| Worker died while processing | `interrupted` (by maintenance) | **Never** |

## Batch runner

`seedream_studio_run_batch(batch_id)` acquires an option-based lock (`add_option` is atomic), claims
the next runnable job, executes it, and schedules its successor (a few seconds later) unless a pending
runner already exists. When nothing is pending it finalizes the batch. A recurring
`seedream_studio_maintenance` action (every 15 minutes) marks stale jobs as interrupted, revives batches
without a runner and purges old history if retention is configured. Deactivation unschedules every
plugin action and pauses running batches.

## Frontend

No build step. `common.js` provides a tiny DOM builder (`SDST.h`, text nodes only), REST helper,
modals, toasts, lightbox and formatting. Each page has its own script, enqueued only on its screen with
`wp-api-fetch` and `wp-i18n` dependencies and `wp_set_script_translations()`. CSS is scoped to
`.sdst-*` classes and the `sdst-admin-page` body class.

Layer reconstruction is done in a `<canvas>`: the base image is drawn at its output size and each
visible layer is scaled to `right-left × bottom-top` and drawn at `(left, top)` in ascending `z_index`,
exactly as described in the official documentation.
