# Security review and known limitations — v1.0.0

Date: 2026-12-01 · Scope: all PHP in `includes/`, `admin/views/`, `uninstall.php`, main plugin file and
all admin JavaScript. Method: design review against the requirements, WordPress Coding Standards
security sniffs (PHPCS `WordPress` ruleset: escaping, nonces, sanitization, prepared SQL) and automated
integration tests (see [TEST-REPORT.md](TEST-REPORT.md)). This is a self-review by the author, not an
independent audit.

## Controls implemented

| Threat | Control | Verified by |
| --- | --- | --- |
| Unauthenticated use of the API key / costs | No public routes. All 27 plugin REST routes have a `permission_callback`; anonymous requests get 401. | Integration test (route scan + anonymous calls); manual `curl` → HTTP 401 |
| Privilege escalation | Studio: `edit_products` + `upload_files`; batches/CSV: `manage_woocommerce`; API settings and connection test: `manage_options`. Every product/result/job operation re-checks `edit_post` on the product. Customers, subscribers and editors without `edit_products` are rejected. | Integration tests per role (admin, shop manager, editor, customer) |
| CSRF | REST cookie auth requires the `wp_rest` nonce (core). Settings use `settings_fields()`; cleanup, ZIP and CSV handlers use `check_admin_referer()`. | Code review; WPCS nonce sniffs |
| XSS | PHP output escaped (`esc_html`, `esc_attr`, `esc_url`); JS builds DOM with `textContent` only; API strings (layer names, descriptions, OCR) sanitized server-side; inline JSON encoded with `JSON_HEX_TAG`. | WPCS escaping sniffs; integration test with `<script>` in a layer name |
| SQL injection | Custom tables accessed only through `$wpdb->prepare()`; filters validated against allow-lists. | WPCS DB sniffs; code review |
| SSRF | API host fixed (`https://ark.ap-southeast.bytepluses.com/api/v3`, not user-configurable). Result downloads: HTTPS, port 443, no credentials in URL, DNS A/AAAA all public (blocks private, loopback, link-local, CGNAT, ULA, IPv4-mapped, metadata IPs), `wp_safe_remote_get` with redirects disabled and re-validated manually (max 3), 50 MB cap, streamed to disk. Optional host allow-list filter. | 12 SSRF integration checks + unit tests |
| Malicious/corrupt files | Downloads validated with MIME sniffing (`wp_get_image_mime`) and `getimagesize`; only PNG/JPEG/WebP accepted; imported via `media_handle_sideload` (WordPress file checks). | Integration test with a non-image payload |
| Path traversal | Reference files resolved with `get_attached_file()` + `realpath()` and must be inside the uploads base directory. | Code review |
| Credential exposure | Key never sent to the browser (masked display only), never in REST responses, never logged (logger scrubs `Bearer …` and Base64), stored non-autoloaded with authenticated encryption (XChaCha20-Poly1305 / AES-256-GCM, random nonce, AAD), tamper detection; `SEEDREAM_STUDIO_API_KEY` constant has priority. | Integration + unit tests (plaintext absent in DB, autoload off, tamper rejected, status response without key) |
| Sensitive data at rest | Base64 payloads only in memory; request bodies and full responses are not stored; temporary result URLs kept ≤ 24 h only for failed downloads. | Integration test (no Base64 in jobs table) |
| TLS | `sslverify => true` on every request; never disabled. | Integration test inspects request args |
| Duplicate costs | Atomic job claim; finished jobs never re-sent; uncertain outcomes (timeouts, unreadable responses, crashed workers) never retried automatically; only 429 rate limits are re-queued. | Integration tests |
| Runaway spending | Daily image limit, batch size limits, layer `max_images` hard limit and confirmation above 10, account errors pause batches. | Integration tests |
| CSV injection | Cells starting with `= + - @ \t \r \| %` prefixed with `'`. | Unit + integration tests |
| DoS via memory | References downscaled to ≤ 2880 px / re-encoded above 8 MB; memory pre-check before Base64; downloads streamed to disk. | Code review |
| Data loss | Originals never deleted; generated images in use cannot be deleted; uninstall deletes nothing unless explicitly enabled and never deletes media. | Integration tests |

## Residual risks and limitations

1. **Key encryption scope.** The encryption key derives from `wp-config.php` secrets. An attacker able
   to read both the database and `wp-config.php` (or run PHP) can recover the API key. Using the
   `SEEDREAM_STUDIO_API_KEY` constant avoids storing it in the database at all.
2. **DNS rebinding window.** Hostnames are resolved and validated before the download, and WordPress
   validates again; a time-of-check/time-of-use race at the DNS level cannot be fully excluded in PHP.
   Impact is limited: URLs only come from authenticated HTTPS API responses, responses are written to a
   temp file and must be valid images. Sites can enable the `seedream_studio_allowed_download_hosts`
   filter once they know the result host used by their account.
3. **Result host not documented.** BytePlus does not document the host of temporary result URLs, so no
   hard-coded allow-list is shipped (it could break downloads).
4. **Data sent to BytePlus.** Prompts and reference images are processed by a third party; store owners
   must inform themselves about BytePlus' terms.
5. **CSV export scope.** Users with `manage_woocommerce` can export the whole history, including prompts
   for products they may not edit individually (WooCommerce shop managers normally can edit all products).
6. **Long-running requests.** On hosts that kill PHP before BytePlus answers, jobs end as *interrupted*
   (result uncertain). They are never retried automatically, by design.
7. **No independent audit.** The review was performed by the author with automated tooling.
