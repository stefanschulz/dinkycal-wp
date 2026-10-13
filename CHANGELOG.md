# Changelog

## 0.1.0 – unreleased (M0: scaffold)

- Plugin skeleton: header (GPL-3.0-or-later, WP ≥ 7.0, PHP ≥ 8.2), PSR-4 autoloader, activation/deactivation/uninstall.
- Post types `dinkycal_event` and `dinkycal_venue`, taxonomy `dinkycal_category` with default terms `konzerte` and `verein`.
- Custom capabilities for events, venues and categories; granted to Administrator and Editor.
- Settings defaults (`dinkycal_settings`), `Time::today()` with `dinkycal_today` filter.
- Tooling: phpcs, PHPStan 6, PHPUnit (unit + integration), Playwright, Docker dev stack, GitHub Actions CI, release ZIP build.
