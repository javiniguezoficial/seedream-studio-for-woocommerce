# Contributing

Thanks for your interest in improving Seedream Studio for WooCommerce!

## Ground rules

- The plugin only uses the **official BytePlus ModelArk API**. Do not add third-party proxies or other AI providers.
- Never invent API parameters: link the official documentation page for every request/response field you use.
- No simulated or "demo" modes in production code. Mocks belong in `tests/` only.
- Never commit credentials. API keys in tests must be placeholders.
- Keep the plugin dependency-free at runtime (no Composer/Node packages in the ZIP).

## Development setup

Requirements: Docker (or PHP 8.1+ with Composer) and Git.

```bash
composer install                     # dev tools (PHPUnit, PHPCS)
docker compose -f tests/docker/docker-compose.yml up -d
```

See [docs/TESTING.md](docs/TESTING.md) to install WordPress + WooCommerce in the containers and run the suites.

## Coding standards

- PHP: WordPress Coding Standards (`vendor/bin/phpcs`), PHP 8.1 compatible, namespace `SeedreamStudio`.
- Every REST route needs a `permission_callback`; every product operation must call `Capabilities::can_edit_product()`.
- Sanitize input, escape output, use `$wpdb->prepare()`.
- All user-facing strings must be translatable with the `seedream-studio-for-woocommerce` text domain.
- JavaScript: build DOM nodes with `SDST.h()` (no `innerHTML` with dynamic data).

## Pull requests

1. Create a branch from `main`.
2. Add or update tests (`tests/unit`, `tests/integration`).
3. Run `composer lint`, `composer phpcs`, `composer test` and the integration suite.
4. Update `CHANGELOG.md` and, if strings changed, regenerate the POT (see docs/RELEASING.md).
5. Describe what you changed and how you tested it. State clearly whether anything was tested against the real BytePlus API.

## Reporting security issues

Please do **not** open public issues for vulnerabilities. See [SECURITY.md](SECURITY.md).
