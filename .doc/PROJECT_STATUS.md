# DinkyCal WP – Projektstatus

**Version**: 0.3.0 (M2) · **Stand**: 2026-10-13

## Meilensteine

| Meilenstein | Status |
|---|---|
| M0 Gerüst | ✔ umgesetzt |
| M1 Termin erfassen | ✔ umgesetzt |
| M2 Orte | ✔ umgesetzt |
| M3 Frontend-Liste | offen – als Nächstes |
| M4–M8 | offen |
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

- Im Block-Editor erscheint die Meldung „Datum fehlt“ erst nach einem automatischen Neuladen (WordPress speichert Meta-Boxen nach dem Beitrag) – siehe [ARCHITECTURE.md](ARCHITECTURE.md).
- Schnellbearbeitung (Titel/Datum/Uhrzeit) ist optional/Phase 2 und nicht umgesetzt; Stapelaktionen Kategorie/Ort setzen → M9.
- Übersetzung de_DE: Strings sind alle `__()`-ausgezeichnet, die `.po`/`.mo` entstehen in M8.

## M2 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Ort anlegen, zuweisen, ändern (wirkt in allen Terminen) | ✔ E2E `venues.spec.ts` (anlegen mit Adresse, im Termin suchen/wählen, Adresse ändern); Anzeige liest den Ort live, nichts wird kopiert |
| Gleicher Name + Adresse wird wiederverwendet, kein zweiter Ort | ✔ `VenueTest::testCreateOrReuse…`, `VenueAjaxTest::testAdoptCreatesThenReuses`, E2E („Als Ort übernehmen“ mit anderer Schreibweise) |
| Dubletten-Warnung, nicht blockierend | ✔ `VenueTest` (Name ohne Ländercode/Groß-Kleinschreibung, gleiche Adresse), E2E (Snackbar im Block-Editor) |
| Löschen/Papierkorb mit Terminen: Rückfrage, Freitext-Übernahme, kein stilles Verwaisen | ✔ Papierkorb direkt gesperrt (Hinweis), „Papierkorb…“ → Bestätigungsseite → Übernahme als Freitext in allen Terminen (auch im Papierkorb); endgültiges Löschen übernimmt ebenfalls (`VenueTest`, E2E) |
| Orteliste: Name, Adresse, Termine (verlinkt), Status | ✔ `VenueTest::testVenueListColumns…`, ein Zähl-Query je Seite |
| Durchsuchbare Auswahl (Name + Adressanfang), AJAX ab > 300 Orten | ✔ `VenueTest` (Suche, Umschaltung), `VenueAjaxTest` (Nonce, Rechte), E2E (Filtern im Browser) |
| phpcs, PHPStan 6 | ✔ |

Stand der Tests: 22 Unit, 89 Integration, 14 E2E – lokal grün. Die CI auf GitHub ist noch nicht gelaufen.

## Nächste Schritte

1. M3: Frontend-Liste (Archiv `/termine/`, Filter-Chips, Monatsgruppierung, Seitenblätterung, Markup-Vertrag, Shortcode, Block `dinkycal/events`). Uhrzeit als zweites Sortierkriterium einplanen; Suche (`Query/Search`) ist bereits wiederverwendbar.
2. Phase 2 (M9): Orte aufräumen (Zusammenführen, Dubletten-Filter, „ohne Termine“).
