# DinkyCal WP – Projektstatus

**Version**: 0.2.0 (M1) · **Stand**: 2026-10-13

## Meilensteine

| Meilenstein | Status |
|---|---|
| M0 Gerüst | ✔ umgesetzt (Branch `m0-scaffold`) |
| M1 Termin erfassen | ✔ umgesetzt (Branch `m1-event-editing`) |
| M2 Orte | offen – als Nächstes |
| M3–M8 | offen |
| M9 Ausbau (Phase 2) | offen |

## M0 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Plugin lässt sich aktivieren, `WP_DEBUG` an, keine Warnungen | ✔ (WP 7.0.4, PHP 8.4, Dev-Stack mit `WP_DEBUG`) |
| Menü „Termine" erscheint, leere Liste ohne PHP-Warnungen | ✔ E2E `tests/e2e/menu.spec.ts` (Menü heißt ohne de_DE „Events") |
| Redakteur sieht das Menü, Autor nicht | ✔ Integrationstest `ActivationTest::testEditorMayManageEventsButAuthorMayNot` |
| Deinstallation (Daten löschen = aus) behält Daten | ✔ manuell geprüft (Termin bleibt, Optionen und Rollenrechte entfernt) – automatisiert seit M1 (`UninstallTest`) |
| phpcs (WordPress-Extra), PHPStan Level 6, PHPUnit | ✔ lokal grün (12 Unit-Tests, 6 Integrationstests, 1 E2E-Test) |
| Release-ZIP + SHA-256 | ✔ `php build-package.php` |

Bekannt: Der Integrationslauf meldet eine PHPUnit-Deprecation aus der WordPress-Testbibliothek (`checkRequirements()`, Metadaten in Doc-Comments) – kommt aus WP-Core, nicht aus dem Projekt.

## M1 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Alle Validierungsregeln aus `02` per Test abgedeckt | ✔ `ValidationTest` (16 Tests) |
| Termin mit allen Feldern speichern, ändern, abgesagt markieren, duplizieren, Papierkorb | ✔ Integrationstests + E2E im echten Block-Editor (Aufgaben 1–5 des Testdrehbuchs; Aufgabe 6 „Vereinsveranstaltung“ nur auf Integrationsebene: Häkchen speichern, Bulk an/aus – im Browser noch nicht) |
| Veröffentlichen ohne Datum wird abgefangen | ✔ Integration (Metabox, Bulk Edit) + E2E (Entwurf, Meldung nach Neuladen) |
| Speichern über Autosave/Quick-Edit/Revision zerstört keine Meta | ✔ `EventSavingTest` |
| Liste: Ansichten, Filter, Suche (`id:`, Ort), Sortierung, Spalten, Duplizieren, Bulk | ✔ `EventListTest`, `EventQueryTest` |
| `uninstall.php` (aus M0 offen) | ✔ `UninstallTest` |
| phpcs, PHPStan 6 | ✔ |

Stand der Tests: 12 Unit, 65 Integration, 8 E2E – lokal grün (WP 7.0.4, PHP 8.4). Die CI auf GitHub ist noch nicht gelaufen.

**Bewusst offen / Hinweise**

- Der Orte-Auswahl ist in M1 ein einfaches Auswahlfeld (bis 500 Orte); durchsuchbare Auswahl, „Als Ort übernehmen“, Dubletten-Warnung und Löschen mit Rückfrage folgen in M2.
- Ort-Filter und Ort-Spalte der Liste nutzen bereits Orte (Beitragstyp), Adresse (`_dinkycal_address`) wird erst in M2 gepflegt.
- Im Block-Editor erscheint die Meldung „Datum fehlt“ erst nach einem automatischen Neuladen (WordPress speichert Meta-Boxen nach dem Beitrag) – siehe [ARCHITECTURE.md](ARCHITECTURE.md).
- Schnellbearbeitung (Titel/Datum/Uhrzeit) ist optional/Phase 2 und nicht umgesetzt; Stapelaktionen Kategorie/Ort setzen → M9.
- Übersetzung de_DE: Strings sind alle `__()`-ausgezeichnet, die `.po`/`.mo` entstehen in M8.

## Nächste Schritte

1. M2: Orte (Adressfeld, durchsuchbare Auswahl, „Als Ort übernehmen“, Dubletten-Warnung, Löschen mit Rückfrage).
2. Danach M3 (Frontend-Liste) – Uhrzeit als zweites Sortierkriterium einplanen.
