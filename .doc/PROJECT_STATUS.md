# DinkyCal WP – Projektstatus

**Version**: 0.7.0 (M6) · **Stand**: 2026-10-13

## Meilensteine

| Meilenstein | Status |
|---|---|
| M0 Gerüst | ✔ umgesetzt |
| M1 Termin erfassen | ✔ umgesetzt |
| M2 Orte | ✔ umgesetzt |
| M3 Frontend-Liste | ✔ umgesetzt |
| M4 Detailseite | ✔ umgesetzt |
| M5 Kalender & strukturierte Daten | ✔ umgesetzt (manuelle Abnahmepunkte offen, siehe unten) |
| M6 „Nächster Termin“ und Einzeltermin-Karte | ✔ umgesetzt |
| M7 Import/Export (+ Einstellungsseite) | offen – als Nächstes |
| M8 | offen |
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

## M4 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Termin ohne Ort/Mitwirkende/Eintritt zeigt keine leeren Zeilen | ✔ `SingleEventTest::testEventWithoutOptionalFields…`, E2E |
| Abgesagter Termin ist als solcher erkennbar (Text) | ✔ `testNoticeIsAVisibleText…` (alle vier Hinweise, passende Rolle), E2E |
| Links nur `http(s)`/`mailto` | ✔ `testUnsafeLinksFromOldData…` (Ausgabe prüft erneut), Validierung aus M1 |
| Faktenliste, Haupt-/Info-Links, OSM-Link, „Weitere Termine“, Breadcrumb-Funktion | ✔ Tests + E2E im Block-Theme |
| Vorlage Block-Theme + klassischer Fallback, Theme-Override | ✔ `testBlockTemplateAndClassicFallback`, `testThemeCanOverride…` |
| Slug-Strategie (Datum bei Duplikat, reservierte Wörter) | ✔ Integrationstests + E2E im echten Block-Editor |
| axe ohne Befunde, ohne JS bedienbar, keine Fremdanfragen, 360 px | ✔ E2E |

Stand der Tests: 29 Unit, 145 Integration, 28 E2E – lokal grün. Die CI auf GitHub ist noch nicht gelaufen.

**Hinweise**

- „Zum Kalender hinzufügen“ fehlt auf der Detailseite bis M5 (braucht den Einzel-ICS-Endpunkt).
- Zeitformat: die Detailseite folgt dem WordPress-Zeitformat (auf der Dev-Instanz `7:30 pm`); für „19:30 Uhr“ das Format `H:i \U\h\r` einstellen.

## M5 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Feed mit Kopf, Kopfzeilen (ETag, Last-Modified, 304, Cache-Control), Faltung, Escaping, Umlaute | ✔ `IcalWriterTest` (Unit, inkl. Falten an jeder Zeichengrenze), `CalendarOutputTest`, E2E mit echten HTTP-Anfragen |
| Ganztägig, mehrtägig, über Mitternacht, schwebende Zeiten, `STATUS`, stabile UID | ✔ Unit/Integration, E2E |
| Abgesagte Termine mit `STATUS:CANCELLED`; Entwürfe, Papierkorb, Passwortschutz, private Termine nie im Feed | ✔ Integration + E2E |
| Einzel-ICS, „Zum Kalender hinzufügen“ ohne JavaScript, `data-*`-Attribute, 404 bei Unveröffentlichtem | ✔ Integration + E2E (inkl. Download im Browser ohne JS) |
| JSON-LD: leere Felder entfallen, Statuswerte, Endzeit-Regeln, `</script>`-sicher | ✔ Integration + E2E (geparstes JSON im echten Seitenkopf) |
| Feed abonnierbar in Apple Kalender, Google Kalender, Thunderbird; Änderungen erscheinen nach dem Aktualisierungsintervall | **offen – manuell** (braucht eine von außen erreichbare Adresse bzw. Handarbeit am Gerät) |
| JSON-LD besteht den Rich-Results-Test | **offen – manuell** (Google-Dienst; das Plugin selbst macht keine externen Anfragen) |
| ICS-Validator (icalendar.org o. ä.) | **offen – manuell**; strukturell geprüft (CRLF, ≤ 75 Oktette, BEGIN/END balanciert) |

Stand der Tests: 49 Unit, 177 Integration, 36 E2E – lokal grün. Die CI auf GitHub ist noch nicht gelaufen.

**Hinweise**

- Beim Praxistest am echten Feed fiel auf, dass WordPress Begriffsnamen als `&amp;` speichert – im Kalender stand `Concerts &amp; Festivals`. Behoben und per Test abgesichert (siehe `ARCHITECTURE.md`).
- Feed-/Archiv-Slug aus den Einstellungen wirken erst nach dem Flushen der Rewrite-Regeln; die Einstellungsseite (Spec `03` §6) existiert noch nicht und wird das beim Speichern erledigen.
- In der Spalte „Dabei sein“ stehen Kalender-Link, Hauptbutton und „Alle Termine“ untereinander; die Gestaltung folgt im Skin (M8).

## M6 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Hero-Karte zeigt den nächsten kommenden, nicht abgesagten Termin | ✔ `CardsTest`, E2E (Seite mit Block; abgesagter erster Termin wird übersprungen) |
| Ohne Termin kein leerer Container | ✔ Test (Block, Shortcode) und E2E: weder `.dinkycal-next` noch der Block-Wrapper im DOM |
| Am Tag nach dem Termin wechselt die Anzeige (gefälschtes „heute“) | ✔ `testTheDisplayChangesOnTheDayAfterTheEvent` (am Tag selbst, am Folgetag, nach dem letzten Termin) |
| Blöcke `dinkycal/next-event`, `dinkycal/event`, Shortcodes, Datums-TTL-Hook | ✔ Tests; TTL inkl. Sommerzeitwechsel (25- und 23-Stunden-Tage) |
| Editor: Live-Vorschau, Einstellungen in der Seitenleiste, Event-Suche und -Auswahl | ✔ E2E im echten Block-Editor |
| axe, Überschriftenebene wählbar | ✔ E2E |

Stand der Tests: 53 Unit, 195 Integration, 43 E2E – lokal grün. Die CI auf GitHub ist noch nicht gelaufen.

**Hinweise**

- Die Datums-TTL wird nur **gemeldet** (Filter + Action), nicht als Header gesendet – siehe `ARCHITECTURE.md`. Wer ein Seiten-Cache-Plugin nutzt, sollte Startseiten mit dem Block höchstens bis Mitternacht cachen.
- Die Darstellung der Hero-Karte (Optik wie im Click-Dummy) folgt im Skin (M8).

## Nächste Schritte

1. M7: Import/Export (JSON/ZIP/ICS, Trockenlauf, Idempotenz, WP-CLI, `ext`-Felder, Kompatibilitätsmodus) – inkl. der **Einstellungsseite** (Spec `03` §6), die dort mit den anderen Admin-Unterseiten angelegt wird und beim Speichern die Rewrite-Regeln erneuert.
2. Dafür vorher den DinkyCal-Code `Exporter`, `Importer`, `ArchiveReader`, `MediaPath`, `TransferStorage` lesen und portieren; Beispieldatei `anhang/beispieldaten-schallwende.json` als Fixture übernehmen.
