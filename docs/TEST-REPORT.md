# Test report — v1.0.2

Date: 2026-12-01 · Environment: Docker (Colima) on macOS.

| Component | Version |
| --- | --- |
| WordPress | 7.1.5 |
| WooCommerce | 11.3.1 (bundled Action Scheduler) |
| PHP (WordPress + integration) | 8.1.34 |
| PHP (lint / unit) | 8.1.34, 8.3.37, 8.4.28 |
| Database | MariaDB 10.11 |
| PHPUnit | 10.5.67 |
| PHPCS | WordPress Coding Standards 3.x + PHPCompatibilityWP (testVersion 8.1-) |

## Summary

| Check | Result |
| --- | --- |
| PHP syntax (28 files) on PHP 8.1 / 8.3 / 8.4 | ✅ 0 errors |
| PHPCS (WordPress + PHPCompatibilityWP) | ✅ 0 errors, 0 warnings |
| JavaScript syntax (`node --check`, 5 files) | ✅ |
| PHPUnit unit tests | ✅ 40 tests, 200 assertions (PHP 8.1 with GD); PHP 8.3/8.4: 39 passed, 1 skipped (no GD in image) |
| Integration suite in real WordPress + WooCommerce (`WP_DEBUG` on) | ✅ 172 passed, 0 failed, no PHP notices/deprecations |
| HTTP-level suite (real REST + WP-Cron requests, `run-http.py`) | ✅ 10 passed, 0 failed |
| ZIP install on a clean site (upload → activate → deactivate → reactivate → WooCommerce disabled → uninstall) | ✅ |
| Spanish translation (PHP + JS) loaded in the UI | ✅ |
| Visual review of all four admin screens (EN + ES, 1440 px and 800 px widths) | ✅ (issues found were fixed) |

## Integration suite detail (`tests/integration/run-integration.php`)

```
Installation & settings                            7 passed   0 failed
Credentials storage                                8 passed   0 failed
REST permissions                                   9 passed   0 failed
Test connection (GET /models, no generation)       6 passed   0 failed
Commercial photo generation                       21 passed   0 failed
Five consecutive edits                            17 passed   0 failed
Transparent PNG (native RGBA)                      5 passed   0 failed
Layer decomposition                               15 passed   0 failed
Ad creative                                        4 passed   0 failed
Result management                                 12 passed   0 failed
Error handling                                    18 passed   0 failed
SSRF protection                                   12 passed   0 failed
Daily limit                                        1 passed   0 failed
Batch processing (Action Scheduler)               21 passed   0 failed
History, statistics & CSV                         11 passed   0 failed
Deactivation & uninstall data handling             5 passed   0 failed
TOTAL: 172 passed, 0 failed
Mocked API calls: 31 · mocked downloads: 22
```

Highlights of what is asserted: request payloads match the documented fields (model, lowercase Base64
data URI, size, output_format, response_format, watermark, background rules, `layer_decomposition`
options, `safety_identifier` ≤ 64 chars); every edit of a five-step chain sends the previous result as
reference; RGBA files contain a real alpha channel; layers keep `z_index`, `bounding_box` and OCR, and
the ZIP contains base + layers + manifest; ad formats use the official 2K sizes; nothing replaces the
main image without an explicit action; restore original works; error mapping for 401/403/404/400/429/
500, timeouts, unreadable and incomplete responses; expired and corrupt downloads; private-IP and
non-HTTPS URLs never downloaded; batch sequential processing with the real Action Scheduler runner,
Retry-After, cancellation with an in-flight request, recovery without automatic retry, pause on account
errors; formula-safe CSV; deactivation unschedules actions; cleanup keeps media.

## Bugs found and fixed during testing

1. `as_unschedule_all_actions( $hook, array(), $group )` did not cancel actions that have arguments →
   deactivation/cleanup now cancel by hook (hooks are plugin-specific).
2. Batch runner could leave duplicate pending runners and needed an extra run to finalize → successor
   scheduling now checks only *pending* runners, and the batch finalizes right after its last job.
3. Header pill said "API connected" when a key was only stored → now reflects the last connection test.
4. Statistics source badges were single DOM nodes reused across cards → created per card.
5. Product meta line lost spacing (adjacent text nodes in a flex row) → wrapped in elements.
6. Inline script JSON now encoded with `JSON_HEX_TAG` (defence against `</script>` in translated strings).

7. **(v1.0.1, reported from a real site)** `Call to undefined function SeedreamStudio\wp_tempnam()` while
   saving the first generated image. `wp_tempnam()` lives in `wp-admin/includes/file.php`, which is not
   loaded in REST or WP-Cron requests; the WP-CLI-based suite preloads it, so it did not catch this.
   Fixed by loading the file where needed, and covered by the new HTTP-level suite, which reproduces
   the exact error when the fix is removed. Additionally, any failure after BytePlus returned images
   now keeps the job recoverable through "Retry download" (no new billed request).
8. **(v1.0.2, reported from a real site)** The estimated cost counted images generated before a price per
   image was configured as 0. Jobs without a stored price now use the current price; covered by two new
   integration checks.

## Calls made to the real BytePlus API

Exactly **one** real request was made, with an **invalid placeholder key**: `GET /api/v3/models` from
the *Test connection* button. BytePlus answered `HTTP 401 AuthenticationError` ("The API key format is
incorrect") with a request ID, which confirms the endpoint, the Bearer header and the error structure
used by the plugin. **No generation request was ever sent to BytePlus and nothing was billed.**

## Pending tests that require a real BytePlus API key (not performed)

These cannot be verified without your account and may incur costs; they are described step by step in
[TESTING.md → Manual end-to-end test](TESTING.md):

- Real image generation in every mode and the visual quality/fidelity of results.
- Real RGBA output and real layer decomposition responses (field shapes were implemented from the
  official documentation and tested with documented-shape mocks).
- Real result-URL host, download speed and URL expiry behaviour.
- Real rate-limit (429) headers (whether `Retry-After` is sent).
- Behaviour of `GET /models` with a valid key (model visibility).
- Long-running requests on a real shared host with short PHP time limits.
