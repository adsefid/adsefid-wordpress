# Contributing

1. Fork, then `composer install && npm ci && npm run build`.
2. `npm run env:start` (Docker and Node 24) and work against the dev site.
3. Before opening a pull request run `composer lint`, `composer test`, `npm run lint`, `npm run typecheck` and `npm run smoke`.

Guidelines

- New features reach the service only through `Dispatcher` and the `Gateway` interface.
- Every user-facing string uses the `adsefid` text domain. Update `bin/fa.py` and run `npm run i18n:pot` then `npm run i18n:build` with Python 3, gettext and wp-env running.
- Validate and sanitize input, escape output, check capabilities and nonces.
- Add a unit test for new pure logic. Extend `tests/integration/smoke.php` for new flows.
- Keep changes small and describe the why in the pull request.

Report security problems privately to the maintainers instead of opening a public issue.
