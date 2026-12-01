# Release process

1. **Version bump** — update the version in:
   - `seedream-studio-for-woocommerce.php` (`Version:` header and `SEEDREAM_STUDIO_VERSION`)
   - `readme.txt` (`Stable tag`, changelog, upgrade notice)
   - `CHANGELOG.md`
   - `SEEDREAM_STUDIO_DB_VERSION` + a migration in `Installer::run_migrations()` only if the schema/data changes.
2. **Compatibility headers** — after testing, update `Tested up to`, `WC tested up to` with versions you actually tested.
3. **Translations** — regenerate and update:
   ```bash
   cd tests/docker
   docker compose exec -T cli wp i18n make-pot wp-content/plugins/seedream-studio-for-woocommerce \
     wp-content/plugins/seedream-studio-for-woocommerce/languages/seedream-studio-for-woocommerce.pot \
     --domain=seedream-studio-for-woocommerce --exclude=vendor,tests,dist
   docker compose exec -T cli wp i18n update-po \
     wp-content/plugins/seedream-studio-for-woocommerce/languages/seedream-studio-for-woocommerce.pot \
     wp-content/plugins/seedream-studio-for-woocommerce/languages/
   # translate new strings, then:
   docker compose exec -T cli wp i18n make-mo wp-content/plugins/seedream-studio-for-woocommerce/languages
   docker compose exec -T cli wp i18n make-json wp-content/plugins/seedream-studio-for-woocommerce/languages --no-purge
   ```
4. **Quality gates** — PHP lint (8.1, 8.3, 8.4), `phpcs`, `phpunit`, integration suite, JS `node --check`
   (see docs/TESTING.md) and a manual smoke test with a real key.
5. **Build** — `bin/build-zip.sh` creates `dist/seedream-studio-for-woocommerce-<version>.zip` and its
   SHA-256 checksum, with a single root folder and production files only, and aborts if it finds
   anything that looks like a secret. Inspect it with `unzip -l`.
6. **Install test** — upload the ZIP to a clean WordPress + WooCommerce site and activate it.
7. **Publish** (only when you decide to) — create a Git tag `v<version>`, push it, and create a GitHub
   release attaching the ZIP and checksum, with the changelog section as notes. If you ever submit to
   WordPress.org, add your WordPress.org username to a `Contributors:` line in `readme.txt` and follow
   their guidelines (the WordPress.org review may require additional changes).
