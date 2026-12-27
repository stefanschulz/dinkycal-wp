# DinkyCal WP – Projektstatus

**Version**: 1.1.0 (veröffentlicht als `v1.1.0`) · **Stand**: 2026-12-27

## Release 1.1.0

Geprüft am 2026-12-27: phpcs und PHPStan sauber, 76 Unit-, 377 Integrations- und 81 E2E-Tests grün, CI und Release-Lauf grün. Bearbeitung in der klassischen Ansicht, Kartenbilder, Handbuch auf Deutsch und Englisch, Terminfelder wie DinkyCal J! (PLAN A14–A16). Das Ortsformular mit den echten OpenStreetMap-Diensten hat der Auftraggeber geprüft.

## Release 1.0.0

Geprüft am 2026-12-24 (WordPress 7.2): phpcs und PHPStan sauber, 80 Unit-, 387 Integrations- und 80 E2E-Tests grün, ZIP gebaut. Aus dem [Funktionsabgleich](FUNKTIONSABGLEICH.md) nachgezogen: Tag-Filter und Tag-/Kategorie-Seiten, Kategorie als Pflicht, sichtbare Meldungen im Block-Editor. Offene manuelle Prüfungen: Skin im echten Schallwende-Theme, Laientest, ICS-Validator, Rich-Results-Test, redaktionelle Sichtung der Alttermine, Gegenprobe mit DinkyCal J! 1.7.1.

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
| M7 Import/Export (+ Einstellungsseite, WP-CLI) | ✔ umgesetzt |
| M8 Skin, Datenschutz, Barrierefreiheit, Übersetzung, Doku, Release-ZIP | ✔ umgesetzt (manuelle Abnahmepunkte offen, siehe unten) |
| M9 Ausbau (Phase 2) | ✔ weitgehend umgesetzt – offen: Gutenberg-Seitenleiste (siehe unten) |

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

## M7 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Beispieldatei importieren: 15 Termine, 13 Orte, Kategorien | ✔ `ImportTest`, E2E (Upload → Analyse → „Jetzt importieren“), `wp dinkycal seed` |
| Zweiter Import legt nichts an (Idempotenz) | ✔ Test, E2E („Termine bereits vorhanden: 15“) |
| Trockenlauf schreibt nichts | ✔ Test (Datenbank + Medienbibliothek unverändert), E2E (Analyse zeigt Zahlen, 0 Beiträge) |
| Export → alles löschen → Import → Export ist gleich (Rundlauf) | ✔ `ExportTest` |
| Bilder per ZIP: Wiederherstellung, SHA-256-Prüfung, Umbenennen bei Kollision, Nicht-Bilder/SVG abgelehnt, Pfad-Traversal | ✔ `TransferArchiveTest`, `MediaPathTest` |
| Kompatibilitätsmodus (verschoben→geändert, `links[0]`→`link`, Verein→Kategorie) und `ext` | ✔ `ExportTest` |
| (c) Export → DinkyCal (Joomla-Testinstanz 1.5.2): Analyse ohne Fehler, `ext` wird ignoriert | ✔ manuell 2026-10-13: 15 Termine, 13 Orte; 2 neue / 11 vorhandene Kategorien, keine Fehler |
| (d) DinkyCal-Export (531 Termine, 268 Orte, 11 Kategorien) → WordPress | ✔ manuell: 531 Termine, 267 Orte, 1 Ort als Freitext (Platzhalter/ohne Adresse); 513 Bilder fehlen (Export ohne Bilder) → Warnungen, kein Abbruch |
| Einstellungsseite, Rewrite-Regeln werden beim Speichern erneuert, Hinweis bei Adresskollision mit einer Seite | ✔ Integration + E2E |
| Nur Administratoren sehen Import/Export und Einstellungen | ✔ Test + E2E |
| WP-CLI `export`, `import`, `seed`, `check-venues` | ✔ im Docker-Stack gelaufen, E2E-Test |

Stand der Tests: 78 Unit, 278 Integration, 53 E2E – lokal grün; phpcs und PHPStan sauber.

**Hinweise**

- Import **ergänzt nur**, überschreibt nie; Treffer über Schlüssel Titel|Datum|Zeit|Ort.
- Der Transferordner liegt in `uploads/dinkycal-transfer` (`.htaccess`, `index.php`, zufällige Namen) oder – besser – außerhalb des Webroots über die Konstante `DINKYCAL_TRANSFER_DIR`.
- Offene manuelle Punkte aus M5: ICS in Validatoren/Kalender-Apps prüfen, Rich-Results-Test.

## M8 – Abnahme (Spec `09`)

| Kriterium | Ergebnis |
|---|---|
| Skin `skin-schallwende.css` (Hell/Dunkel, Theme-Variablen mit Rückfallwerten) | ✔ Einstellung „Erscheinungsbild“, Filter `dinkycal_skin`; `SkinTest` (Ladereihenfolge, Filter, Validierung) |
| Vergleich Live-Seite ↔ Click-Dummy per Screenshot, 360/768/1280 px, hell/dunkel | ◐ Screenshots erstellt (`test-results/skin/`, nicht im Repo) und gesichtet: gleiche Struktur und Formensprache (Datumsbox, Pillen, Chips, Karten, Faktenliste, Aktionskarte). Abweichungen sind inhaltlich: Seitenkopf/Menü/Fußzeile gehören zum Theme, die Zeilen zeigen volle Adresse und Kategorie, „Info →“ ist eine Option. Die endgültige Sichtprüfung im echten Schallwende-Theme steht aus |
| Keine externen Requests | ✔ E2E (Skin-Test, Detailtest ohne JavaScript): Netzwerkanalyse leer außer eigener Domain |
| Barrierefreiheit | ✔ axe (WCAG 2 A/AA, 2.1 AA) auf Liste und Detailseite mit Skin in Hell und Dunkel bei 360/768/1280 px, kein seitliches Scrollen. Dabei gefunden und behoben: Abgesagt-Darstellung per Deckkraft (Kontrast), Rot-Pille im Dunkelmodus (Kontrast), Panels ohne eigene Schriftfarbe im Dunkelmodus, überlange Titel. **Lighthouse ≥ 95** wurde nicht separat gemessen (axe ist dessen Prüfgrundlage) |
| Datenschutzbausteine | ✔ Textvorschlag im WordPress-Datenschutz-Assistenten (`PrivacyTest`), Hinweis im Handbuch; keine Cookies/externen Anfragen |
| de_DE komplett | ✔ 396 Einträge (Plural und Kontexte), `.pot`/`.po`/`.mo` plus JSON für die Block-Skripte; `TranslationTest` (vollständig, Platzhalter, `.mo` lädt) |
| README, Redaktionshandbuch, Theme-Leitfaden | ✔ `README.md`, `.doc/USER_GUIDE.md` (inkl. Menüeintrag, Testdrehbuch), `.doc/THEME_GUIDE.md` |
| Release-ZIP + SHA-256 | ✔ `php build-package.php` |
| Laien-Test (Testdrehbuch) | offen – braucht eine Person ohne Vorkenntnisse; die sechs Aufgaben sind als E2E automatisiert |

Stand der Tests: 78 Unit, 290 Integration, 60 E2E – lokal grün; phpcs und PHPStan sauber.

**Hinweise**

- Das Redaktionshandbuch als Admin-Seite im Plugin (Planpunkt 10) ist noch nicht umgesetzt; das Handbuch liegt als `.doc/USER_GUIDE.md` vor.
- Das Skin nutzt `prefers-color-scheme` bewusst nicht als Rückfall: ob das Theme ihm folgt, ist unbekannt. Dunkel gilt über Theme-Variablen oder `data-theme="dark"`.
- Übersetzung neu erzeugen: `.pot` mit `wp i18n make-pot`, danach `python bin/de_DE_translations.py`, `wp i18n make-mo` und `wp i18n make-json --no-purge` (siehe `DEVELOPER_GUIDE.md`).

## M9 – Abnahme (Phase 2, Spec `01`/`08`)

| Punkt | Ergebnis |
|---|---|
| Touren: Eingabe, Liste, „Weitere Termine dieser Tour“, Filter, Stapel | ✔ `TourTest`, `EventBulkTest` |
| Orte aufräumen: Zähler, Dubletten, ohne Termine, Zusammenführen | ✔ `VenueCleanupTest` (Zähler gab es seit M2) |
| Stapelaktionen Kategorie/Ort setzen, Ort entfernen (mit Zahl der Termine) | ✔ `EventBulkTest` |
| Atom/RSS-Feed nach Termindatum | ✔ `EventFeedTest`, am laufenden System geprüft (`/termine/feed/`, `/termine/feed/atom/`) |
| Weiterleitungen alter Adressen (Option) | ✔ `EventFeedTest` (Zuordnung, Standard aus); Abruf im echten System nicht gesondert geprüft |
| Klick-Karte mit selbst gehostetem Leaflet | ✔ `ClickMapTest`, E2E `map.spec.ts` (kein Fremdzugriff vor dem Klick; danach nur nominatim/tile.openstreetmap.org, per Test beantwortet) |
| `price_amount` + `offers` im JSON-LD | ✔ `OffersTest`; Rich-Results-Test noch manuell |
| Handbuch als Admin-Seite (Planpunkt 10) | ✔ `HandbookTest` |
| Konverter Alt-Termine 2016–2025 | ✔ gegen alle zwölf echten Seiten gelaufen: 489 Termine, 171 Orte, 4 Hinweise (Anmeldung nur per Telefon, bleibt in der Beschreibung); Dry-Run und Import in die Dev-Instanz fehlerfrei. **Inhaltlich noch nicht redaktionell geprüft** |
| Gutenberg-Seitenleiste statt Metaboxen | ✗ nicht umgesetzt: bräuchte einen JS-Build (`@wordpress/scripts`) und ersetzt eine funktionierende Eingabe; „reine Komfortverbesserung“ laut Spec. Vorschlag: nur auf Wunsch |

Stand der Tests: 78 Unit, 362 Integration, 67 E2E – lokal grün; phpcs und PHPStan sauber.

**Hinweise**

- Klick-Karte: Die Adresssuche nutzt den öffentlichen Nominatim-Dienst (Nutzungsrichtlinie: wenige Anfragen, nur auf Klick). Bei hohem Verkehr Koordinatenfelder am Ort ergänzen.
- Der Konverter setzt keine Kategorien; Vereinsveranstaltungen erkennt er am Logo vor dem Titel.

## Tags statt Club-Flag (0.11.0)

Entscheidung des Auftraggebers (2026-10-13): Das Schallwende-spezifische Club-Flag wird durch frei vergebbare Tags ersetzt; „Club“ ist ein Tag. Alle Tests (Integration, E2E) auf das neue Modell umgestellt, neue Tests `TagTest` und `tags.spec.ts` (Tag im echten Block-Editor setzen, Pille auf der Website). Migration und Capabilities beim Update geprüft. Das Austauschformat ist in `.doc/AUSTAUSCHFORMAT.md` für die Joomla-Seite beschrieben.

Offen: gleiche Umsetzung in DinkyCal (Joomla) – bis dahin ignoriert Joomla `tags`/`tag_ids` und liest die Club-Kategorie (Kompatibilitätsmodus).

## Nächste Schritte

1. Offene manuelle Prüfungen: Skin im echten Schallwende-Theme, Laien-Test, ICS-Validator/Kalender-App, Rich-Results-Test (inkl. `offers`), Alt-Termine redaktionell prüfen, bevor sie importiert werden.
2. Entscheidung: Gutenberg-Seitenleiste ja/nein.
3. Release 1.0.0: Version anheben, ZIP bauen (`php build-package.php`), SHA-256 notieren.

## Testdrehbuch (Abnahme)
Eine Person ohne Vorkenntnisse löst ohne Hilfe, in unter 15 Minuten, mindestens 5 von 6 Aufgaben:
1. „Lege den Termin ‚Sommerfest‘ am 18. Juli 2027, 15–20 Uhr im ‚Gasthaus Goeke‘ an und veröffentliche ihn.“
2. „Verschiebe ihn auf den 25. Juli.“
3. „Der Termin am 14. November fällt aus – kennzeichne das.“
4. „Lege eine Kopie des EM-Breakfasts für das nächste Jahr an.“
5. „Füge zum Phobos-Festival einen Link zum Kartenverkauf hinzu.“
6. „Markiere das Grillfest als Vereinsveranstaltung.“

Die Aufgaben 1–6 sind als automatisierte Tests in der echten Bearbeitungsansicht abgebildet (`tests/e2e/editor-tasks.spec.ts`); der Test mit einer realen Person steht noch aus.
