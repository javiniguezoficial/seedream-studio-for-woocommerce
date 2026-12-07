# Seedream Studio for WooCommerce

Create commercial product photos, lifestyle scenes, consecutive edits, transparent PNGs, layer decompositions and ad creatives for your existing WooCommerce products, using **your own BytePlus ModelArk account** and the official **Seedream 5.5** image model.

> **Unofficial project.** Seedream Studio for WooCommerce is an independent, free and open-source plugin. It is not affiliated with, endorsed by or sponsored by BytePlus. "Seedream", "BytePlus" and "ModelArk" are trademarks of their respective owners.

[Leer en español](README.es.md)

---

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation from ZIP](#installation-from-zip)
- [BytePlus configuration](#byteplus-configuration)
- [Usage](#usage)
- [Batch processing](#batch-processing)
- [Image management](#image-management)
- [Optional configuration in wp-config.php](#optional-configuration-in-wp-configphp)
- [Privacy and data sent to third parties](#privacy-and-data-sent-to-third-parties)
- [API costs](#api-costs)
- [Troubleshooting](#troubleshooting)
- [Known limitations](#known-limitations)
- [Developer documentation](#developer-documentation)
- [License](#license)

## Features

| Feature | What it does |
| --- | --- |
| **Commercial photo** | Uses the product photo as reference and places it in a professional studio scene. Editable default prompt. |
| **Lifestyle** | Six editable scene presets: modern desk, photo studio, urban scene, nature, sports setting, premium setting. |
| **Consecutive editing** | Each edit uses the *previous result* as reference. Five quick actions (dark studio background, soft blue light, water droplets, matte grey stone, vertical format), full visual version history and branching from any version. |
| **Transparent PNG** | Native RGBA generation (`background: transparent`, `output_format: png`). The saved file is checked for a real alpha channel. Preview on grid, white, black or a custom color. |
| **Layer decomposition** | Official `layer_decomposition` with configurable `max_images` (default 5), optional rich-text OCR, layer names, descriptions, `z_index` and `bounding_box`. Toggle layers and rebuild the composition with the real coordinates. Download a ZIP with the base image, transparent PNG layers and a JSON manifest. |
| **Ad creatives** | Headline, subtitle, call to action, visual style and square / horizontal / vertical formats (official sizes). The text is rendered by the model inside the image. |
| **Free prompt** | Any prompt, with or without a reference image. |
| **Batch processing** | Select several products, one common prompt and mode, persistent queue with WooCommerce Action Scheduler, progress, cancellation, manual retries, recovery and rate-limit handling. |
| **Media library** | Every result is downloaded to your server, stored in the media library, attached to its product and tagged with prompt, model, mode, job and source image. |
| **Human approval** | Nothing replaces your product images unless you click *Set as main image* / *Add to gallery*. Originals are remembered and can be restored. |
| **History & statistics** | Usage reported by BytePlus, local estimates, review status (usable / needs review / discarded), filters and formula-safe CSV export. |
| **Languages** | English and Spanish (Spain), including JavaScript strings. |

## Requirements

- WordPress 6.5 or newer (tested with **WordPress 7.1.5**).
- WooCommerce (tested with **WooCommerce 11.3.1**). Action Scheduler is bundled with WooCommerce.
- PHP **8.1** or newer (lint and unit tests run on PHP 8.1, 8.3 and 8.4).
- GD or Imagick (standard on almost every host) and outbound HTTPS to `ark.ap-southeast.bytepluses.com`.
- Recommended: PHP `memory_limit` ≥ 256 MB, `max_execution_time` ≥ 120 s, PHP Zip extension (for layer ZIP export), libsodium or OpenSSL (for key encryption; WordPress ships a sodium polyfill).
- A BytePlus account with ModelArk enabled and the Seedream 5.5 model activated.

No Node.js, Composer, Docker, Python or external services are needed in production. It works on shared hosting, cPanel and VPS.

## Installation from ZIP

1. Download `seedream-studio-for-woocommerce-1.0.2.zip`.
2. In WordPress go to **Plugins → Add New → Upload Plugin**, choose the ZIP and click **Install Now**.
3. Click **Activate**. If WooCommerce is not active you will see a notice; the plugin stays idle until WooCommerce is activated.
4. A new **Seedream Studio** menu appears in the admin sidebar with *Creative Studio*, *Batch Processing*, *History* and *Settings*.

The plugin creates three database tables (`wp_seedream_jobs`, `wp_seedream_results`, `wp_seedream_batches`) on activation.

## BytePlus configuration

1. Sign in to the [BytePlus console](https://console.byteplus.com/) and open **ModelArk**.
2. Activate the **Seedream 5.5** model (model ID `dola-seedream-5-5-261028`) on the model activation page.
3. Create an API key in **ModelArk → API Key Management**.
4. In WordPress open **Seedream Studio → Settings**, paste the key and click **Save settings**.
5. Click **Test connection**. This calls the official `GET /api/v3/models` endpoint, which generates nothing and consumes no images. It confirms that the key is valid and whether the model is visible to your account.

Settings also include the default resolution (1K / 1.5K / 2K), output format, images per generation, watermark preference (BytePlus default: enabled), an optional anonymous `safety_identifier`, the estimated price per image, daily image limit, batch limits, layer limits, request timeout and history retention.

The endpoint is fixed to the only data-plane base URL documented by BytePlus, `https://ark.ap-southeast.bytepluses.com/api/v3`. If your account cannot call models by Model ID, create an inference endpoint in ModelArk and enter its **Endpoint ID** in *Settings → Seedream model → Custom inference Endpoint ID*.

Official documentation:
- [Seedream 5.5 tutorial](https://docs.byteplus.com/en/docs/ModelArk/seedream-5-5)
- [Image generation API](https://docs.byteplus.com/en/docs/ModelArk/image-generation-api)
- [Image generation tutorial](https://docs.byteplus.com/en/docs/modelark/image-generation-tutorial)
- [Model list](https://docs.byteplus.com/en/docs/modelark/model-list)
- [Model releases](https://docs.byteplus.com/en/docs/modelark/model-release-announcement)

### Seedream Resource Package and enterprise inquiries

- [Seedream Resource Package](https://bit.ly/48hHT18): BytePlus resource packages for the Seedream API.
- [Enterprise inquiries and demos](https://bit.ly/4ekWw7f): contact BytePlus about Seedream 5.5 for your business.

## Usage

1. Open **Seedream Studio → Creative Studio**.
2. Search a product by name, SKU or `#ID`, or filter by category (results are paginated).
3. Pick the reference image: the main image, a gallery image, the saved original or any generated version.
4. Choose a mode, review or edit the prompt and parameters, and click the generate button.
5. Compare the result with the reference side by side or with the before/after slider, zoom it, and preview transparency on different backgrounds.
6. Use the result actions: **Download**, **Full size**, **Edit this image**, **Save as marketing asset**, **Set as main image**, **Add to gallery**, review status, **Delete** and **Restore original**.

Seedream 5.5 returns one image per request. Asking for *N* images sends *N* requests (and may be billed *N* times).

**Consecutive editing**: in *Consecutive edit* mode every new edit uses the latest result as reference automatically; select any version in *Version history* (or double-click it) to continue from there. Edits use `background: opaque`, as BytePlus recommends for consistent multi-turn editing. Product preservation is requested in the prompts but **is never guaranteed**: always review results visually.

**Layer decomposition**: send one PNG/JPEG image (at least 512×512 pixels in area). The response contains a base image (`z_index` 0) and transparent layers with `bounding_box` coordinates. The studio rebuilds the composition in the browser with those coordinates; *Download ZIP* gives you `base.*`, `layers/NN-name.png` and `manifest.json`. No PSD file is produced and no Photoshop compatibility is claimed. Requests above 10 images ask for confirmation because each layer may be billed and BytePlus reserves rate limit for `max_images`.

## Batch processing

1. Open **Seedream Studio → Batch Processing**.
2. Search/filter and select products (up to the limit set in Settings, 25 by default).
3. Choose mode (commercial, lifestyle, transparent, ad creative or free prompt), common prompt, resolution, format and results per product. Each product's main image is used as reference.
4. Review the estimate and confirm.

Processing runs in the background with **Action Scheduler**, one request at a time, and continues if you close the browser. You can watch progress, open details, cancel, resume paused batches and retry failed items manually.

- **Cancelling** stops pending items locally (they are never sent and never billed). A request already sent to BytePlus cannot be cancelled; its result is still saved and the batch finishes the cancellation afterwards.
- **Rate limits** (HTTP 429) are not billed: the item is re-queued automatically, honouring `Retry-After` when present (up to 3 times).
- **Uncertain results** (timeouts, lost connections, unreadable responses) are marked *interrupted* and **never retried automatically**, to avoid paying twice.
- **Account problems** (invalid key, insufficient balance, model not activated) pause the batch instead of failing every remaining item.
- If WP-Cron or Action Scheduler is not running, the Batch page and Settings → *System diagnostics* show a warning with a link to *WooCommerce → Status → Scheduled Actions*.
- Replacing main product images automatically is **off by default** and can only be enabled by an administrator in Settings.

## Image management

- Results are downloaded from the temporary BytePlus URLs (valid 24 hours) and imported with the WordPress media APIs. If a download fails, the job keeps the URL for up to 24 hours so you can **Retry download** without a new (billed) request.
- Each attachment stores these meta keys: `_seedream_studio_generated`, `_seedream_studio_product_id`, `_seedream_studio_job_id`, `_seedream_studio_source_id`, `_seedream_studio_prompt`, `_seedream_studio_model`, `_seedream_studio_mode`, `_seedream_studio_marketing`.
- Before the first change to a product image the plugin stores the original main image and gallery (`_seedream_studio_original_image_id`, `_seedream_studio_original_gallery`) so you can **Restore original**.
- The plugin never deletes original photos or products. *Delete* only works on images created by the plugin that are not currently used by the product.

## Optional configuration in wp-config.php

```php
// API key from the server configuration. Has priority over the key stored in the database.
define( 'SEEDREAM_STUDIO_API_KEY', 'your-modelark-api-key' );

// Optional dedicated secret (≥ 32 characters) used to encrypt a key stored in the database.
// If omitted, the key is derived from the WordPress security keys (AUTH_KEY, SECURE_AUTH_KEY, salts).
define( 'SEEDREAM_STUDIO_ENCRYPTION_KEY', 'a-long-random-secret-of-at-least-32-characters' );
```

If you change your WordPress security keys or `SEEDREAM_STUDIO_ENCRYPTION_KEY`, a key stored in the database can no longer be decrypted: paste it again in Settings.

Developer filters: `seedream_studio_capability`, `seedream_studio_batch_capability`, `seedream_studio_settings_capability`, `seedream_studio_export_capability`, `seedream_studio_allowed_download_hosts`, `seedream_studio_request_payload`.

## Privacy and data sent to third parties

When you generate an image, the plugin sends to BytePlus (BytePlus Pte. Ltd.):

- the text prompt;
- the selected reference image (Base64, in memory only — it is never stored in the database or logs);
- generation parameters (model, size, format, background, watermark, layer options);
- optionally, `safety_identifier`: a non-reversible HMAC hash of the WordPress user ID, as recommended by BytePlus for abuse detection (can be disabled in Settings).

No customer data, orders or personal data from your store are sent. The plugin has **no telemetry** and talks to no server other than the BytePlus endpoint and the temporary image URLs that BytePlus returns. A suggested text is added to *Settings → Privacy → Policy Guide*.

## API costs

The plugin is free. Image generation is billed by BytePlus to your account according to your plan; according to the API documentation billing is based on successfully generated images (`usage.generated_images`), and every layer of a decomposition counts as an image.

The History page distinguishes:

- **Reported by BytePlus**: `usage.generated_images` and `output_tokens` from each response.
- **Local estimate**: generated images × the price per image you configure in Settings.
- **Billed**: not available through the API. Check the BytePlus Billing Center. The plugin never shows balance, remaining credits or official prices.

Use the daily image limit and batch limits in Settings to control spending.

## Troubleshooting

| Problem | What to do |
| --- | --- |
| "BytePlus rejected the API key" | Copy the key again from ModelArk → API Key Management; check that it is active. |
| "Model not activated" / "ModelNotOpen" | Activate Seedream 5.5 on the ModelArk model activation page. |
| "Cannot call models by Model ID" | Create an inference endpoint and set its Endpoint ID in Settings. |
| "Overdue balance" | Top up in the BytePlus Billing Center. |
| Rate limit (429) | Seedream 5.5 has a default limit of 50 images per minute per account. Batches wait and retry automatically. |
| Timeout / interrupted | Increase *Request timeout* in Settings and PHP `max_execution_time`. Check History before retrying: the image may have been generated. |
| Batch does not progress | Check *Settings → System diagnostics* and *WooCommerce → Status → Scheduled Actions*. With `DISABLE_WP_CRON`, a server cron must call `wp-cron.php`. |
| SSL error | Your server's CA certificates are outdated; ask your host. SSL verification is never disabled. |
| Not enough memory | Use smaller reference images or raise `WP_MAX_MEMORY_LIMIT`. |
| ZIP download unavailable | Install the PHP Zip extension; layers are still in the media library. |
| Debugging | Enable *Debug logging* in Settings and open *WooCommerce → Status → Logs* (source `seedream-studio`). Keys, headers and images are never logged. |

## Known limitations

- One image per request on Seedream 5.5 (no sequential/group generation or streaming on this model).
- Product fidelity is not guaranteed by the model; human review is required.
- Only the `ap-southeast` data-plane base URL is documented by BytePlus, so no region selector is offered.
- Real billed cost, balance and remaining credits are not available through the API.
- A request already sent to BytePlus cannot be cancelled.
- Very large layer decompositions can take long; on hosts with short PHP time limits, keep `max_images` low.
- Encrypted key storage protects against database-only leaks, not against an attacker with access to both the database and `wp-config.php` (see [SECURITY.md](SECURITY.md)).
- Layers are exported as PNG + JSON manifest; no PSD.
- Reference images must exist as local files in `wp-content/uploads`. Media offloaded to external storage (S3/CDN plugins that delete local copies) cannot be used as reference.
- The temporary result URL host is not documented, so downloads are protected by HTTPS, public-IP and content validation instead of a fixed host (an optional allow-list filter is available).

## Developer documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — architecture and data flow
- [docs/TESTING.md](docs/TESTING.md) — how to run the tests
- [docs/TEST-REPORT.md](docs/TEST-REPORT.md) — latest test results
- [docs/SECURITY-REPORT.md](docs/SECURITY-REPORT.md) — security review and known limitations
- [docs/RELEASING.md](docs/RELEASING.md) — release process
- [PLAN.md](PLAN.md) — API analysis and implementation plan
- [CONTRIBUTING.md](CONTRIBUTING.md), [SECURITY.md](SECURITY.md), [CHANGELOG.md](CHANGELOG.md)

## License

GPL-2.0-or-later. See [LICENSE](LICENSE). Copyright © 2026 Javier Iñiguez.
