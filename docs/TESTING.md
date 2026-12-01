# Testing guide

The plugin has three levels of automated checks. None of them calls the real BytePlus API: HTTP is
mocked **only inside the test code** (the plugin has no simulation mode).

## 1. Static checks

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer install --ignore-platform-reqs
docker run --rm -v "$PWD":/app -w /app php:8.1-cli sh -c 'for f in $(find includes admin *.php -name "*.php"); do php -l "$f"; done'
docker run --rm -v "$PWD":/app -w /app php:8.1-cli vendor/bin/phpcs
for f in admin/assets/js/*.js; do node --check "$f"; done
```

PHPCS uses `phpcs.xml.dist`: WordPress Coding Standards + PHPCompatibilityWP (PHP 8.1+).

## 2. Unit tests (PHPUnit)

Pure logic with minimal WordPress stubs (`tests/unit/bootstrap.php`): model/size validation, error
mapping, Retry-After, secret scrubbing, CSV injection, IP/URL safety, PNG alpha detection, key
encryption, response/OCR sanitization.

```bash
docker run --rm -v "$PWD":/app -w /app --entrypoint sh wordpress:cli-php8.1 -c 'php vendor/bin/phpunit'
docker run --rm -v "$PWD":/app -w /app php:8.4-cli vendor/bin/phpunit
```

(The `wordpress:cli` image includes GD, so the PNG alpha test also runs.)

## 3. Integration tests (real WordPress + WooCommerce)

```bash
docker compose -f tests/docker/docker-compose.yml up -d
cd tests/docker
# Create local-only admin credentials (never commit .env.local).
PASS=$(openssl rand -hex 12); printf "WP_ADMIN_USER=admin\nWP_ADMIN_PASSWORD=%s\n" "$PASS" > .env.local
docker compose exec -T cli wp core install --url=http://localhost:8089 --title="Seedream Demo" \
  --admin_user=admin --admin_password="$PASS" --admin_email=admin@example.test --skip-email
docker compose exec -T cli wp core update && docker compose exec -T cli wp core update-db
docker compose exec -T cli wp plugin install woocommerce --activate
docker compose exec -T cli wp plugin activate seedream-studio-for-woocommerce
docker compose exec -T cli wp eval-file wp-content/plugins/seedream-studio-for-woocommerce/tests/docker/seed-products.php
docker compose exec -T -e WORDPRESS_DEBUG=1 cli wp eval-file \
  wp-content/plugins/seedream-studio-for-woocommerce/tests/integration/run-integration.php
```

The suite (`tests/integration/run-integration.php`) intercepts `pre_http_request` to emulate the
documented ModelArk responses and the result-image downloads, then exercises the real plugin code:
installation, credential encryption, REST permissions for each role, connection test, every
generation mode, five consecutive edits, RGBA verification, layer decomposition + ZIP manifest, ad
sizes, result management, restore original, error mapping (401/403/404/400/429/500, timeout,
invalid/incomplete responses, expired/corrupt downloads), SSRF blocking, daily limit, batch
processing (manual runner and the real Action Scheduler queue runner), cancellation with and without
an in-flight request, recovery, pausing on account errors, statistics, CSV injection protection,
deactivation and cleanup. It deletes the plugin data at the end (media is kept).

### HTTP-level tests (real REST + WP-Cron requests)

WP-CLI preloads parts of `wp-admin/includes`, which can hide missing includes. This suite sends real
HTTP requests to the dev site (REST with an application password, and `wp-cron.php` for Action
Scheduler). Mocks come from the test-only mu-plugin `tests/docker/mu-plugins/sdst-http-mock.php`,
mounted by the dev compose file and active only while the option `sdst_test_http_mock` is set.

```bash
python3 -I tests/integration/run-http.py
```

`tests/docker/ui-fixtures.php` creates fixture results (GD drawings, mocked API) to review UI states
in a browser at `http://localhost:8089/wp-admin/admin.php?page=seedream-studio`.

## 4. Manual end-to-end test with the real API (requires your BytePlus key — incurs costs)

These checks need a real key and are **not** automated. Recommended order (≈ 15 images):

1. Settings → paste key → *Test connection* (free).
2. Studio → product → Commercial photo (1 image).
3. Consecutive edit × 5 using the quick actions (5 images).
4. Transparent PNG (1 image): confirm the *Alpha channel* badge and the grid/black previews.
5. Layer decomposition with `max_images` 5 (≤ 5 images): toggle layers, download ZIP, check manifest.
6. Ad creative square (1 image): check that the text is rendered in the image.
7. Set as main image, Add to gallery, Restore original.
8. Batch with 3 products (3 images): watch progress; cancel/retry on a second batch.
9. History: review statuses, filters, CSV export.

Record the BytePlus request IDs shown in failures, if any, when reporting issues.
