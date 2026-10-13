# DinkyCal WP – Projektstatus

**Version**: 0.1.0 (M0) · **Stand**: 2026-10-13

## Meilensteine

| Meilenstein | Status |
|---|---|
| M0 Gerüst | ✔ umgesetzt (Branch `m0-scaffold`) |
| M1 Termin erfassen | offen – als Nächstes |
| M2–M8 | offen |
| M9 Ausbau (Phase 2) | offen |

## M0 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Plugin lässt sich aktivieren, `WP_DEBUG` an, keine Warnungen | ✔ (WP 7.0.4, PHP 8.4, Dev-Stack mit `WP_DEBUG`) |
| Menü „Termine" erscheint, leere Liste ohne PHP-Warnungen | ✔ E2E `tests/e2e/menu.spec.ts` (Menü heißt ohne de_DE „Events") |
| Redakteur sieht das Menü, Autor nicht | ✔ Integrationstest `ActivationTest::testEditorMayManageEventsButAuthorMayNot` |
| Deinstallation (Daten löschen = aus) behält Daten | ✔ manuell geprüft (Termin bleibt, Optionen und Rollenrechte entfernt) – Test für `uninstall.php` folgt mit M1 |
| phpcs (WordPress-Extra), PHPStan Level 6, PHPUnit | ✔ lokal grün (12 Unit-Tests, 6 Integrationstests, 1 E2E-Test) |
| Release-ZIP + SHA-256 | ✔ `php build-package.php` |

Bekannt: Der Integrationslauf meldet eine PHPUnit-Deprecation aus der WordPress-Testbibliothek (`checkRequirements()`, Metadaten in Doc-Comments) – kommt aus WP-Core, nicht aus dem Projekt.

## Nächste Schritte

1. M1: Metabox „Termin-Details", Validierung, Post-Date-Schutz, Terminliste mit Ansichten/Filtern, Duplizieren.
2. `uninstall.php` per Integrationstest absichern.
3. Deutsche Übersetzung (`languages/`) – mit M8, Strings entstehen laufend.
