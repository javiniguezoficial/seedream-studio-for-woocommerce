# Security Policy

## Supported versions

| Version | Supported |
| --- | --- |
| 1.0.x | ✅ |

## Reporting a vulnerability

Please report vulnerabilities privately to the maintainer (Javier Iñiguez) through the
repository's private security advisory feature ("Report a vulnerability") once the repository is
published. Do not open a public issue. Include steps to reproduce, affected version and impact.
You will receive an acknowledgement as soon as possible.

## Security design summary

- **Authorization**: every REST route requires authentication and a capability
  (`edit_products` + `upload_files` for the studio, `manage_woocommerce` for batches and CSV export,
  `manage_options` for API settings). Product-scoped actions also require `edit_post` on that product.
  There are no public endpoints. File downloads (ZIP, CSV) use `admin-post.php` with nonces.
- **CSRF**: REST requests use the WordPress `wp_rest` nonce; forms use `settings_fields()` / `wp_nonce_field()`.
- **Credentials**: the API key never reaches the browser (only a masked form is displayed), is never
  logged and is stored in a non-autoloaded option with authenticated encryption
  (XChaCha20-Poly1305 via libsodium, or AES-256-GCM via OpenSSL). The `SEEDREAM_STUDIO_API_KEY`
  constant in `wp-config.php` has priority and is the recommended option on shared servers.
- **Outbound requests**: only the fixed, documented HTTPS endpoint `https://ark.ap-southeast.bytepluses.com/api/v3`
  is called, with SSL verification enabled. Users cannot configure arbitrary endpoints.
- **SSRF**: result URLs are downloaded only over HTTPS on port 443, to hosts that resolve exclusively
  to public IPv4/IPv6 addresses, with redirects re-validated, size limits (50 MB), streaming to disk and
  real image validation (MIME sniffing + dimensions). An optional host allow-list filter exists.
- **Input/output**: all input sanitized and validated; output escaped; SQL uses `$wpdb->prepare()`;
  JSON from the API is reduced to documented fields; CSV export neutralizes formula injection.
- **Files**: reference images are read only from the uploads directory (realpath check against path
  traversal); Base64 payloads only exist in memory.
- **Costs**: requests with uncertain outcome are never retried automatically.

## Known limitations of the key encryption

The encryption key is derived from the WordPress security keys in `wp-config.php` (or from
`SEEDREAM_STUDIO_ENCRYPTION_KEY`). It protects the API key against database-only exposure
(backups, SQL dumps, SQL injection in other plugins). It does **not** protect against an attacker who
can read both the database and `wp-config.php`, or execute PHP on the server: in that scenario any
secret usable by WordPress is recoverable. If the security keys change, the stored key must be
entered again.

See [docs/SECURITY-REPORT.md](docs/SECURITY-REPORT.md) for the full review.
