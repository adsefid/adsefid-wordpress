# Adsefid WordPress plugin

- Support WordPress 6.9+ and PHP 8.2+. Use Composer 2 and Node 24 as in CI.
- Run `composer install` to generate the prefixed SDK, then `npm ci && npm run build`. Edit PHP in `src/` and TypeScript and styles in `assets/src/`. Leave generated build and vendor directories alone.
- Route module sends through `Dispatcher` and keep SDK calls behind `Gateway`. Preserve optional integrations when their plugins are absent.
- Validate and sanitize input, escape output, and enforce permissions and nonces where applicable. Keep API keys, phone numbers and OTPs out of diagnostics.
- Use the `adsefid` text domain. Update Persian translations in `bin/fa.py` and regenerate language files. Check RTL and avoid English-only assertions.
- Run `composer lint`, `composer test`, `npm run lint`, `npm run typecheck` and `npm run build`. Add pure logic tests in `tests/Unit/`.
- Use `npm run env:start` and `npm run smoke` only with disposable local data and the fake gateway. Smoke tests overwrite settings and clear test tables.
- Follow the release checklist in README.md. Keep plugin metadata, stable tag, package versions and changelogs aligned. Release tags trigger publication.
