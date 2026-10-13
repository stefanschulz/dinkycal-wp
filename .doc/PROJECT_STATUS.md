# DinkyCal WP – Projektstatus

**Version**: 0.4.0 (M3) · **Stand**: 2026-10-13

## Meilensteine

| Meilenstein | Status |
|---|---|
| M0 Gerüst | ✔ umgesetzt |
| M1 Termin erfassen | ✔ umgesetzt |
| M2 Orte | ✔ umgesetzt |
| M3 Frontend-Liste | ✔ umgesetzt |
| M4 Detailseite | offen – als Nächstes |
| M5–M8 | offen |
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

## M3 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Zeitlogik an Grenzfällen (heute, gestern, mehrtägig, über Mitternacht, Zeitzone/Zeitumstellung) | ✔ `EventQueryTest`, `FrontendListTest` (schwebende Zeiten bei Zeitzone Auckland unverändert); Sommerzeit spielt keine Rolle, da nur Datumsstrings verglichen werden |
| Filter verlinkbar und beim Blättern erhalten | ✔ `FrontendListTest::testPaginationKeepsFilters…`, E2E (Kategorie + Seite) |
| Markup-Vertrag (`04` §3): Klassen, `<time>`, ein Link je Zeile, Datumsbox `aria-hidden`, Badges mit Text | ✔ `FrontendListTest::testMarkupContract…`, keine leeren Elemente bei leeren Feldern |
| Kategorie, Verein, Suche, Von/Bis, Monatsgruppierung, Blättern, Archiv/kommend | ✔ `ArchiveTest`, `FrontendListTest`, E2E im Block-Theme „Twenty Twenty-Five“ |
| Shortcode `[dinkycal_events]`, Block `dinkycal/events` | ✔ Tests; Block ohne Build mit Live-Vorschau (ServerSideRender) |
| axe ohne Befunde, keine Fremdanfragen, ohne JavaScript bedienbar, 360 px ohne horizontales Scrollen | ✔ E2E (axe fand dabei zu kleine Seitenlinks – behoben) |
| < 15 zusätzliche Abfragen für 20 Termine | ✔ Test |
| HTML-Validator (W3C) | offen – manuelle Prüfung in M8 |

Stand der Tests: 29 Unit, 122 Integration, 21 E2E – lokal grün. Die CI auf GitHub ist noch nicht gelaufen.

**Hinweise**

- Die Listen-Darstellung im Theme (Datumsbox, Pillen, Zeitstrahl wie im Click-Dummy) folgt in M8 als `skin-schallwende.css`; bis dahin zeigt das Plugin nur das neutrale Basis-CSS.
- Die Suche umfasst zusätzlich das Feld „Mitwirkende“ (Abweichung von Spec `04`, begründet in `ARCHITECTURE.md`).
- Menüeintrag „Events“ im Frontend: auf der Dev-Instanz per `.docker/add-events-nav-link.php`; auf der echten Website legt ihn der Betreiber im Menü an (Anleitung folgt in `USER_GUIDE.md`, M8). Das Plugin verändert keine Menüs.
- Die Dev-Instanz braucht für `/termine/` sprechende Adressen (`wp rewrite structure …`, siehe `.docker/README.md`).

## Nächste Schritte

1. M4: Detailseite (`/termine/<slug>/`, Block-Vorlage + klassischer Fallback, Faktenliste, Haupt-/Info-Links, OSM-Link, Abgesagt-Hinweis, „Weitere Termine“, Breadcrumb-Hilfsfunktion, Slug-Strategie).
