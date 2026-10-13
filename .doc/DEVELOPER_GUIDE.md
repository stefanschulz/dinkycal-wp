# DinkyCal WP – Developer Guide

Einstieg für Entwickler (und LLMs). Konzept: [PLAN.md](PLAN.md), Spezifikation: `P:\templates\schallwende\wp-plugin-spec\`. Regeln: [../CLAUDE.md](../CLAUDE.md).

## Einrichtung

```bash
composer install                                   # phpcs, phpstan, phpunit
npm install && npx playwright install chromium     # E2E
docker compose -f .docker/docker-compose.yml up -d # Dev-Stack, Details: .docker/README.md
```

## Befehle

| Befehl | Zweck |
|---|---|
| `composer lint` | phpcs (WordPress-Extra, PHPCompatibilityWP, Textdomain `dinkycal`) |
| `composer stan` | PHPStan Level 6 |
| `composer test` | Unit-Suite (ohne WordPress) |
| `.docker/test.sh` | Integrationssuite im WordPress-Container (Einrichtung: `.docker/README.md`) |
| `npm run test:e2e` | Playwright gegen `http://dinkycal-wp.localhost` (oder `E2E_BASE_URL`) |
| `composer ci` | lint + stan + test |
| `php build-package.php` | `dinkycal-wp-<version>.zip` + `.sha256` |

## Konventionen

- Plugin-Code in `dinkycal-wp/src/`, Namespace `Dinkycal\WP`, PSR-4 über `src/autoload.php` (kein Composer zur Laufzeit). Eine Klasse pro Datei, Dateiname = Klassenname.
- Jede PHP-Datei: `defined( 'ABSPATH' ) || exit;`. WordPress-Codestil (Tabs, `array()`); Tests im PSR-12-Stil.
- Version nur im Plugin-Header (`dinkycal-wp.php`); `DINKYCAL_VERSION` liest sie per `get_file_data()`.
- „Heute" ausschließlich über `Dinkycal\WP\Time::today()` (Filter `dinkycal_today`).
- Tests: reine Logik → `tests/Unit` (keine WP-Funktionen aufrufen); alles mit WordPress → `tests/Integration` (Basisklasse `IntegrationTestCase`).
- `wp plugin uninstall` auf dem Dev-Stack nur mit `--skip-delete` (sonst wird der eingebundene Quellordner gelöscht).

## Struktur

Siehe [PLAN.md §3](PLAN.md). Stand M0: `Plugin`, `Activator`, `Capabilities`, `Time`, `Settings/Settings`, `PostTypes/{EventPostType,VenuePostType,CategoryTaxonomy}`, `uninstall.php`.
