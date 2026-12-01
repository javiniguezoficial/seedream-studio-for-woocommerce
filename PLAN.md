# Seedream Studio for WooCommerce — Implementation Plan

Version: 1.0.0 · Date of analysis: 2026-12-01

This document records the analysis of the official BytePlus ModelArk documentation, the
resulting architecture, the known limitations and risks, and the implementation phases.

---

## 1. Official documentation analysed

All facts below were read directly from the official pages (rendered in a browser on
2026-12-01; the pages were last updated by BytePlus on 2026-11-30).

| Page | URL |
| --- | --- |
| Dola Seedream 5.5 tutorial | https://docs.byteplus.com/en/docs/ModelArk/seedream-5-5 |
| Image generation API | https://docs.byteplus.com/en/docs/ModelArk/image-generation-api |
| Base URL and authentication | https://docs.byteplus.com/en/docs/ModelArk/base-url-and-authentication |
| Models API | https://docs.byteplus.com/en/docs/ModelArk/models-api |
| Error codes | https://docs.byteplus.com/en/docs/ModelArk/error-codes |

### 1.1 Endpoint, authentication, model

* **Data-plane base URL** (the only one documented): `https://ark.ap-southeast.bytepluses.com/api/v3`
* **Image generation**: `POST /images/generations`
* **Model query (no generation, no image consumption)**: `GET /models` — lists the model
  versions visible to the account. Used by *Test connection*.
* **Authentication**: `Authorization: Bearer <ARK_API_KEY>`.
* **Model ID**: `dola-seedream-5-5-261028` — **confirmed valid** (Seedream 5.5 tutorial,
  capability table). Related documented IDs: `dola-seedream-5-0-pro-260628`,
  `dola-seedream-5-0-flash-260915`. `model` may also be an *Endpoint ID* (required for
  accounts where model-ID access is disabled: error `InvalidEndpointOrModel.ModelIDAccessDisabled`).

### 1.2 Request body (Seedream 5.5 relevant fields)

| Field | Notes |
| --- | --- |
| `model` | required |
| `prompt` | required for generation, optional for layer decomposition. Recommended ≤ 600 English words. Spanish supported by 5.5. |
| `image` | string or string[]; URL or `data:image/<lowercase fmt>;base64,<data>`. Generation: up to **10** images, formats jpeg/png/webp/bmp/tiff/gif/heic/heif, ≤ 30 MB, total pixels [196, 36 000 000], each side > 14 px, aspect [1/16, 16]. Layer decomposition: **exactly one** png/jpeg image, total pixels [262 144, 36 000 000]. |
| `size` | Generation: `1K`, `1.5K`, `2K` (default `2K`) **or** `WxH` with total pixels [921 600, 8 294 400] and aspect [1/16, 16]. Layer decomposition: `1K`, `1.5K`, `2K`, `auto` (default `auto`). |
| `output_format` | `png` (default on 5.5) or `jpeg`. In layer decomposition it affects only the base image; layers are always PNG. `jpeg` + `background: transparent` → error. |
| `background` | `auto` (default on 5.5), `transparent` (RGBA), `opaque` (RGB). **Not allowed** with layer decomposition (passing it causes an error). |
| `layer_decomposition` | boolean, default false. |
| `layer_decomposition_options.max_images` | 5.5 only. Total images incl. base, range [2, 100], default 30. IPM is pre-deducted by `max_images`. |
| `layer_decomposition_options.text_recognition` | 5.5 only. Returns rich-text OCR for regular text layers. |
| `response_format` | `url` (default, valid **24 h**) or `b64_json`. |
| `watermark` | boolean, default **true** ("AI generated" mark, lower-right). |
| `safety_identifier` | 5.5 / 5.0 pro / flash. ≤ 64 chars, stable per end user; BytePlus recommends a hash. |
| `sequential_image_generation`, `stream` | **Not supported** by Seedream 5.5 (5.0 lite / 4.5 / 4.0 only). |
| `optimize_prompt_options.mode` | 5.5 supports only `standard` (the default) → not sent. |

### 1.3 Response

```json
{
  "model": "...", "created": 1784696685,
  "data": [
    { "url": "https://...", "size": "2048x2048", "output_format": "jpeg", "z_index": 0 },
    { "url": "https://...", "size": "1273x265", "output_format": "png", "z_index": 1,
      "bounding_box": { "absolute": [383,120,1655,384], "normalized": [187,59,808,188] },
      "name": "...", "description": "...", "text_recognition": { "text": "...", "lines": [ ... ] } }
  ],
  "usage": { "input_images": 1, "generated_images": 8, "output_tokens": 23107, "total_tokens": 23107 },
  "error": { "code": "...", "message": "..." }
}
```

* `data[].background` (5.5): actual transparency (`transparent` / `opaque`).
* `bounding_box.absolute` = `[left, top, right, bottom]` in output base-image pixels;
  reconstruction: scale layer to `(right-left)×(bottom-top)`, draw at `(left, top)`, stack
  by ascending `z_index`. `normalized` = same on a 0–1000 grid.
* **Billing is based only on successfully generated images** (`usage.generated_images`).
* Layer decomposition: if any layer fails the whole request fails (no partial success).

### 1.4 Errors and limits

* Errors: `{ "error": { "code", "message" } }` with HTTP 400 (invalid parameter, sensitive
  content), 401 (`AuthenticationError`, `InvalidAccountStatus`), 403
  (`AccountOverdueError`, `OperationDenied.ServiceNotOpen`, `OperationDenied.ServiceOverdue`,
  `AccessDenied`), 404 (`ModelNotOpen`, `InvalidEndpointOrModel.NotFound`,
  `InvalidEndpointOrModel.ModelIDAccessDisabled`), 429 (`ModelAccountIpmRateLimitExceeded`,
  `QuotaExceeded`, `ServerOverloaded`, `SetLimitExceeded`, …), 500 (`InternalServiceError`).
* Rate limit: **50 IPM** by default for Seedream 5.5 (accounts enabled after 2026-11-30 21:00
  UTC+8; others from 2026-12-05).
* No documented `Retry-After` header: honoured if present, otherwise a conservative backoff.
* No documented endpoint for balance, remaining credits or real billed cost.

---

## 2. Architecture

* Pure PHP 8.1 OOP, namespace `SeedreamStudio`, prefix `sdst_` / `seedream_studio_`.
* No build step, no Composer runtime dependencies, no Node.js in production.
* Vanilla JavaScript (ES2017) using WordPress' bundled `wp-api-fetch`, `wp-i18n`.
* REST API namespace `seedream-studio/v1`, every route with an explicit `permission_callback`
  and the standard `wp_rest` nonce. File downloads (ZIP, CSV) via `admin-post.php` + nonce.
* Persistent queue: WooCommerce **Action Scheduler** (`as_*` functions), group `seedream-studio`.
* Storage: three custom tables (jobs, results, batches) created with `dbDelta`, versioned
  migrations through the `seedream_studio_db_version` option.

```
seedream-studio-for-woocommerce.php   bootstrap, constants, autoloader, WooCommerce check
uninstall.php                         opt-in cleanup (never deletes media)
includes/
  class-plugin.php                    service container + hook wiring
  class-installer.php                 activation, schema, migrations, deactivation
  class-capabilities.php              capability helpers (per-product checks)
  class-settings.php                  Settings API, defaults, sanitization
  class-credentials.php               encrypted API key storage + wp-config constant
  class-model-catalog.php             documented models, capabilities, sizes, validation
  class-api-client.php                HTTP client for ModelArk (generation + model list)
  class-api-exception.php             typed API errors (retryable / uncertain / user message)
  class-image-preparer.php            reference image → validated, resized data URI
  class-safe-downloader.php           SSRF-safe streaming download of result URLs
  class-media-manager.php             media library, product image/gallery, restore original
  class-product-manager.php           paginated product search, categories, details
  class-prompt-library.php            editable default prompts (translatable)
  class-generation-manager.php        job creation, execution, result persistence, cost
  class-layer-manager.php             layer persistence, manifest, ZIP export
  class-batch-processor.php           Action Scheduler runner, cancel, retry, recovery
  class-job-repository.php            jobs + batches tables
  class-result-repository.php         results table
  class-history.php                   statistics, filters, CSV export (formula-safe)
  class-rest-controller.php           REST routes
  class-admin.php                     menu, assets, views, notices, admin-post handlers
  class-privacy.php                   privacy policy suggested text
admin/views/                          page shells (rendered server-side, hydrated by JS)
admin/assets/{css,js,img}/
languages/                            .pot, es_ES .po/.mo, JS .json
tests/unit, tests/integration         PHPUnit (mocked HTTP only inside tests)
docs/                                 architecture, testing, release guides
```

### 2.1 Generation flow

1. `POST /jobs` validates mode, product permission, reference attachment and parameters,
   checks the daily limit and stores a `pending` job (no Base64, no secrets).
2. `POST /jobs/{id}/run` atomically claims the job (`pending → processing`, single SQL
   `UPDATE … WHERE status='pending'`), prepares the reference image (resize if needed,
   Base64 data URI in memory only), calls ModelArk, streams each result URL to a temp file,
   validates it and imports it into the media library attached to the product.
3. If the browser connection drops, PHP continues (`ignore_user_abort`) and the UI falls back
   to polling `GET /jobs/{id}`.
4. Batches use the same executor inside an Action Scheduler action that processes **one job
   per run** and re-schedules itself → sequential, time-limit friendly, survives browser close.

### 2.2 Retry policy (cost safety)

| Situation | Behaviour |
| --- | --- |
| 429 rate limit / `ServerOverloaded` | Not billed → automatic retry (max 3) after `Retry-After` or backoff |
| 4xx validation/auth/balance errors | Not billed → failed, manual retry |
| 5xx with error body | Not billed → failed, manual retry |
| Timeout / connection lost after sending | **Uncertain** → `interrupted`, never retried automatically |
| API success but download failed | Billed → URLs kept ≤ 24 h only to allow "Retry download" |

---

## 3. Limitations and risks identified

* **One image per request** on Seedream 5.5 (no sequential generation). "N images" = N requests.
* **Product fidelity is not guaranteed** by any model; human review is mandatory by default.
* Only one documented region/base URL; no endpoint selector is offered (not needed).
* No API for balance, prices or billed cost → only reported usage + user-configured estimate.
* Synchronous API: a request already sent to BytePlus cannot be cancelled.
* Result-URL host is not documented → downloads are restricted by HTTPS, public-IP and
  content validation (plus a filterable host allow-list) instead of a hard-coded host.
* Encrypted storage of the key protects against database-only leaks, not against a full
  server compromise (wp-config salts + database).
* No PSD export: layers are PNG + JSON manifest (official output); no Photoshop claim.
* Long requests (layers) may exceed short PHP time limits on some shared hosts.

---

## 4. Phases

1. Structure, bootstrap, installer, settings, credentials.
2. API client, model catalog, exceptions, safe downloader, image preparer.
3. Products, media library, repositories.
4. Creative Studio UI (product picker, comparator, prompts, modes).
5. Consecutive editing, transparent PNG, layer decomposition + reconstruction + ZIP.
6. Batch processing with Action Scheduler.
7. History, statistics, CSV export.
8. Security review, translations (POT, es_ES PO/MO/JSON), automated tests.
9. Documentation (EN/ES), packaging `dist/seedream-studio-for-woocommerce-1.0.0.zip`.
