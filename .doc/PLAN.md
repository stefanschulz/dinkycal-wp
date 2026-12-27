# DinkyCal WP – Umsetzungsplan

Stand: 2026-10-13 · Status: **freigegeben (13.10.2026)** – M0 umgesetzt, siehe `.doc/PROJECT_STATUS.md`

Grundlage: Spezifikationspaket `P:\templates\schallwende\wp-plugin-spec\` (Dateien `00`–`10`, Anhang). Dieses Dokument ersetzt das in `10` vorgesehene `docs/plan.md`; es hält fest, **wie** die Spec umgesetzt wird, und wo wir bewusst von ihr abweichen.

---

## 1. Ziel in drei Sätzen

Ein schlankes WordPress-Plugin (`dinkycal-wp`, GPL-3.0-or-later) verwaltet Veranstaltungen des schallwende e. V. als Beitragstypen (`dinkycal_event`, `dinkycal_venue`) plus Taxonomie, gibt sie als Liste/Detailseite/Block/Shortcode mit stabilem `dinkycal-*`-Markup aus und liefert ICS-Abo-Feed, Einzel-ICS und JSON-LD. Es kommt ohne externe Anfragen, Buchungen, Serien und Frontend-Konten aus. Daten lassen sich im DinkyCal-Austauschformat (`format_version 1`, Erweiterungen in `ext`) in beide Richtungen übertragen.

## 2. Festlegungen und Abweichungen von der Spec

Die Spec steht; die folgenden Punkte sind **Anpassungen aus dem Auftrag** (Struktur analog Vote Flow Manager, Projektdokumente in `.doc/`) oder **Klärungen von Lücken**. Alles andere gilt unverändert.

| # | Thema | Spec | Plan | Grund |
|---|---|---|---|---|
| A1 | Repo-Layout | Plugin-Dateien direkt im Repo-Root (`10`, Abschn. 3) | Plugin liegt im **Unterordner `dinkycal-wp/`** (wird als ZIP ausgeliefert), Entwicklungswerkzeug im Root – wie bei Vote Flow Manager (`voteflowmanager/`) | Auftrag |
| A2 | Dokumentation | `docs/` im Repo | **`.doc/`** (Projekt-/Entwicklerdoku). Redaktions-/Theme-Anleitung ebenfalls in `.doc/`; der Build kopiert sie bei Bedarf ins Plugin-ZIP (für die Admin-Hilfeseite, `03` §8) | Auftrag |
| A3 | Plan-Datei | `docs/plan.md` | `.doc/PLAN.md` (dieses Dokument) | A2 |
| A4 | Testumgebung | `@wordpress/env` | **Docker-Compose im Repo (`.docker/`) + `.docker/test.sh` + `bin/install-wp-tests.sh`** nach VFM-Muster (Unit / Integration / E2E, siehe `.doc/TESTING.md` in VFM). Entscheidung 1 in §9 | VFM-Struktur, erprobt |
| A5 | PHP-/WP-Mindestversion | PHP ≥ 8.2, WP ≥ 6.6 | PHP ≥ 8.2 (**keine** 8.4-Property-Hooks wie in VFM), **WP ≥ 7.0** (Entscheidung 2). Rückwärtskompatibilität nur bei Bedarf | Auftraggeber; Test-Matrix PHP 8.2–8.4 |
| A6 | Autoload | PSR-4 `Dinkycal\WP` | Eigener kleiner `spl_autoload_register` (PSR-4, `src/`), **kein** Composer-Laufzeit-Autoload | Spec `01` (keine Laufzeit-Pakete); VFM nutzt ebenfalls eigenen Autoloader |
| A7 | Version | „an einer Stelle" | Plugin-Header; Konstante `DINKYCAL_VERSION` per `get_file_data()` | wie VFM, aber ohne `die()` |
| A8 | Editor-Blöcke ohne Build | „kleinste Lösung" | **VFM-Muster:** `block.json` + serverseitiges `render.php` + handgeschriebenes `edit.js` (ES5, `wp.element`, `ServerSideRender`) + `edit.asset.php`; kein Build | Phase 1 ohne JS-Build; in VFM erprobt |
| A9 | Block-Vorlagen | Spec nennt WP ≥ 6.6 | Mit WP ≥ 7.0 steht `register_block_template()` zur Verfügung; **kein** Fallback für ältere Versionen | Entscheidung 2 |
| A10 | Reservierte Slugs | – | `/termine/feed.ics`, `/termine/kategorie/…`, `/termine/<slug>/ics/` sind Rewrite-Regeln mit Vorrang vor `/termine/<slug>/`; Termine dürfen daher nie den Slug `feed.ics` oder `kategorie` bekommen (Slug-Filter `wp_unique_post_slug`) | Rewrite-Konflikt |
| A11 | URL-Parameter | `seite=N` | Plugin-Links nutzen `seite`; WordPress' `/page/N/` und `paged` werden zusätzlich akzeptiert | Kompatibilität mit Theme/Pagination-Blöcken |
| A12 | Tag-Filter | nicht vorgesehen (`04`) | Parameter `schlagwort` und Auswahlfeld in der Liste, Pillen verlinken auf die Tag-Seite (`tag` belegt WordPress selbst) | Abgleich mit DinkyCal J!, Auftraggeber 2026-12-24 |
| A13 | Kategorie | freiwillig (`02`) | Pflicht beim Veröffentlichen (Formular, Schnell-/Mehrfachbearbeitung, Stapel „Veröffentlichen“); Import und schon veröffentlichte Termine bleiben unberührt | wie DinkyCal J! 1.5.5, Auftraggeber 2026-12-24 |
| A14 | Karte | Link, optional Klick-Karte (`04`) | Gespeichertes Kartenbild am Ort mit Link (`map_mode`: `picture`, `link`, `off`); die Klick-Karte entfällt | Wie DinkyCal J! 1.8, Auftraggeber; keine Anfrage an Dritte beim Seitenaufruf |
| A15 | Bearbeitung | Block-Editor mit Metaboxen | Klassische Ansicht für Termine und Orte; Terminfelder in Reitern wie DinkyCal J!, ein Ortsfeld zum Blättern und Suchen | Auftraggeber; Blöcke passen nicht zum Austauschformat |
| A16 | Terminfelder | Mitwirkende, Eintritt, Hauptbutton, mehrere Links, Textauszug (`02`) | Entfallen; ein Link mit Beschriftung. Bereits gespeicherte Werte bleiben in der Datenbank, werden aber nicht ausgegeben | Auftraggeber: Felder wie DinkyCal J! |

## 3. Projektstruktur

```
dinkycal-wp/                          (Repo-Root = Entwicklungsumgebung)
├── CLAUDE.md                          # Arbeitsvereinbarungen (aus Spec 10, Abschn. 9)
├── README.md  LICENSE  CHANGELOG.md
├── composer.json                      # nur require-dev: phpunit, phpcs/wpcs, phpcompat, phpstan
├── package.json                       # nur dev: Playwright, axe
├── phpunit.xml.dist                   # Unit-Suite
├── phpunit-integration.xml.dist       # Integration-Suite (WP-Testbibliothek)
├── phpcs.xml.dist  phpstan.neon
├── playwright.config.ts
├── build.xml  build-package.php       # ZIP dinkycal-wp-<version>.zip + SHA-256 (VFM-Muster)
├── bin/install-wp-tests.sh
├── .docker/                           # docker-compose.yml, test.sh, README.md
├── .doc/                              # Projektdokumentation (siehe .doc/README.md)
├── .github/workflows/ci.yml           # (falls GitHub, Entscheidung 4)
├── tests/
│   ├── bootstrap-unit.php  bootstrap-integration.php
│   ├── Unit/  Integration/  e2e/
│   └── fixtures/                      # beispieldaten-schallwende.json (Kopie), Randfall-Dateien,
│                                      # echte DinkyCal-Exportdatei (Roundtrip)
└── dinkycal-wp/                       # <<< das ausgelieferte Plugin
    ├── dinkycal-wp.php                # Header, Konstanten, Autoloader, Hooks
    ├── uninstall.php
    ├── readme.txt
    ├── src/                           # Namespace Dinkycal\WP
    │   ├── Plugin.php  Activator.php  Capabilities.php  Rewrite.php  Time.php
    │   ├── Settings/        (Settings, SettingsPage)
    │   ├── PostTypes/       (EventPostType, VenuePostType, CategoryTaxonomy)
    │   ├── Meta/            (EventMeta, Validation, Sanitizers, Notice)
    │   ├── Admin/           (EventListTable-Anpassungen, EventMetabox, VenuePicker,
    │   │                     DuplicateAction, ImportExportPage, Notices, Help)
    │   ├── Query/           (EventQuery, Scope, DateRange)
    │   ├── Frontend/        (Archive, Single, Shortcodes, Assets, Seo, Blocks/,
    │   │                     Markup/Renderer, Breadcrumb)
    │   ├── Feeds/           (IcalWriter, FeedEndpoint, SingleIcs)
    │   ├── Schema/          (JsonLd)
    │   ├── Transfer/        (Exporter, Importer, ArchiveReader, MediaPath, Storage, Report)
    │   └── Cli/             (Commands)
    ├── templates/                     # überschreibbar durch <theme>/dinkycal/
    ├── blocks/                        # events/, next-event/, event/ (block.json, render.php, edit.js, edit.asset.php)
    ├── assets/css/dinkycal.css  assets/css/skin-schallwende.css
    ├── assets/js/                     # admin-links.js, venue-picker.js (vanilla, ohne Build)
    └── languages/                     # dinkycal.pot, dinkycal-de_DE.po/.mo
```

`.gitignore` ergänzt um `/vendor`, `/node_modules`, `/.phpunit.cache`, `/.idea`, `/dinkycal-wp-*.zip`.

## 4. Architektur-Eckpunkte

**Bootstrap.** `dinkycal-wp.php` → `Plugin::boot()` auf `plugins_loaded`; jede Komponente (`EventPostType`, `EventMetabox`, `FeedEndpoint` …) registriert ihre Hooks in einer `register()`-Methode. Keine globalen Singletons, Abhängigkeiten per Konstruktor. Jede PHP-Datei beginnt mit `defined('ABSPATH') || exit;`.

**Zeit zentral.** `Time::today()` (WP-Zeitzone, per Filter `dinkycal_today` überschreibbar) ist die **einzige** Quelle für „heute". Alle Scope-/Cache-/Block-Logik und alle Tests nutzen sie (Risiko Zeitzone, `09`).

**Abfragen zentral.** `EventQuery::args(array $params): array` liefert `WP_Query`-Argumente mit benannten `meta_query`-Klauseln (`date_from`, `date_to`, `time_from`), Filter `dinkycal_event_query_args`. Das Archiv hängt sich per `pre_get_posts` ein, Blöcke/Shortcodes rufen sie direkt. Suche in Ortstitel/Freitext-Ort: Entscheidung beim Spike in M3 (`posts_search` + Subquery vs. Zweitabfrage), dokumentiert in `ARCHITECTURE.md`. Vorladen von Meta/Terms/Thumbnails/Orten gegen N+1.

**Eine Renderer-Klasse, ein Markup.** `Markup/Renderer` erzeugt Liste, Karte, Detail über `templates/*.php` (Theme-Override via `locate_template('dinkycal/…')`). Archiv, Block, Shortcode und Feed-freie Ausgaben teilen sich dieselben Templates → Markup-Vertrag (`04`) wird einmal gepflegt und per Snapshot-Test abgesichert.

**Rewrite.** Regeln in `Rewrite.php`, `flush_rewrite_rules()` nur bei Aktivierung und Änderung der Slug-Optionen. Zusätzliche Query-Vars `dinkycal_feed`, `dinkycal_ics`; Template-Umleitung per `template_redirect`/`template_include` (Feed und ICS senden eigene Header und beenden).

**Rechte.** `Capabilities` weist bei Aktivierung/Deaktivierung idempotent Administrator + Editor zu (`edit_dinkycal_events`, `publish_…`, `delete_…`, Venues analog, Taxonomie-Caps). Import/Export/Einstellungen: `manage_options`.

**Speichern.** `save_post_dinkycal_event`: Nonce → `DOING_AUTOSAVE`/Revision → Capability → Quick-Edit-Fall → `Validation` → Meta schreiben → Notices (Transient je User, nicht Session). `wp_insert_post_data` korrigiert `post_date` in der Zukunft und blockiert Veröffentlichung ohne `date_from`.

**Austausch.** `Transfer/*` wird aus DinkyCal portiert (Dateikopf „Ported from DinkyCal (Joomla)"); Admin-Seite und WP-CLI rufen dieselben Klassen (`Exporter`, `Importer` mit `dryRun`-Flag, `Report`).

**Ausgabe von Feeds.** `IcalWriter` ist eine reine Klasse ohne WP-Abhängigkeit im Kern (Eingabe: Arrays; Faltung/Escaping/VEVENT-Regeln aus `IcalExporter` portiert) → vollständig unit-testbar; derselbe Writer für Feed, Einzel-ICS und Admin-Export.

## 5. Meilensteine

Je Meilenstein (direkt auf `main`, keine Feature-Branches): Tests zuerst bzw. zugleich, Abnahme-Checkliste im PR, danach Selbstreview (Sicherheit/Datenschutz/A11y), Changelog, 5-Zeilen-Demo („So probierst du es aus"). Die Abnahmekriterien stehen vollständig in Spec `09`; hier die Arbeitspakete.

### M0 – Gerüst
- Repo-Werkzeug aufsetzen: `composer.json`, `package.json`, `phpcs.xml.dist` (WordPress-Extra + PHPCompatibilityWP), `phpstan.neon` (Level 6 + `szepeviktor/phpstan-wordpress`), PHPUnit-Configs, `bin/install-wp-tests.sh`, `.docker/` (WordPress + MariaDB, Plugin-Ordner gemountet, `test.sh`), CI-Workflow.
- Plugin-Header, Autoloader, `Plugin`, `Activator` (Rollen, Standardbegriffe „Konzerte & Festivals"/„Verein", `dinkycal_db_version`), `uninstall.php` (respektiert `uninstall_delete_data`), Textdomain.
- Registrierung `dinkycal_event`, `dinkycal_venue`, `dinkycal_category` samt Capabilities; Menü „Termine".
- `build-package.php` + `build.xml` (ZIP + SHA-256).
- **Tests:** Aktivierung/Deaktivierung idempotent, Rollen (Editor ja, Author nein), Registrierung.
- **Abnahme:** `09` M0.

### M1 – Termin erfassen
- `EventMeta` (Registrierung aller Meta-Keys mit Sanitizer/`auth_callback`, `show_in_rest`), `Validation` (Regeln 1–7 aus `02` als reine Funktionen), `EventMetabox` (Abschnitte Wann/Wo/Wer/Eintritt/Links/Einordnung/Hinweis; Zeile-hinzufügen-Skript `admin-links.js`), Hinweis in „Veröffentlichen"-Box, Post-Date-Schutz, Veröffentlichen-Sperre ohne Datum.
- Listenspalten (Titel+Badge, Datum, Ort, Kategorie, Verein, Status), Ansichten Kommende/Archiv/Alle/Entwürfe/Papierkorb mit Zählern, Filter (Kategorie, Ort, Verein, Hinweis, Zeitraum), Suche inkl. `id:12`, Standardsortierung, Duplizieren → Entwurf, Hilfe-Tabs, Willkommenshinweis.
- Bulk (Phase 1 nur: Papierkorb, Veröffentlichen/Entwurf, Verein setzen/entfernen; Kategorie/Ort setzen → M9 nach Spec `01`).
- **Tests:** jede Validierungsregel; Autosave/Quick-Edit/Revision zerstört keine Meta; Duplizieren; Sortierung/Ansichten.
- **Hinweis zur Spec:** `03` listet Bulk „Kategorie/Ort setzen" in der Liste, `01` ordnet Stapelaktionen Phase 2 zu. Entschieden: Phase 1 nur die oben genannten, Rest M9.

### M2 – Orte
- `VenuePostType` (nicht öffentlich, `show_ui`), Metabox Adresse, Dubletten-Warnung (Normalisierung: ohne Groß-/Kleinschreibung und Länderkürzel), `VenuePicker` (durchsuchbares Select; AJAX ab > 300 Orten, Nonce + Capability), „Als Ort übernehmen" (Wiederverwendung bei gleichem Namen+Adresse), Löschen/Papierkorb mit Rückfrage und Freitext-Übernahme, Ortsspalten Name/Adresse/Termine.
- **Tests:** Wiederverwendung, Dubletten-Erkennung, Löschen mit Terminen, Rechte.

### M3 – Frontend-Liste
- `Scope`/`DateRange`/`EventQuery`, Archiv-Template (Block-Theme + Fallback), URL-Parameter (`ansicht`, `kategorie`, `verein`, `q`, `von`, `bis`, `seite`) mit Whitelist/Ignorieren ungültiger Werte, Chips als Links, Filterformular, Monatsgruppierung, Pagination mit erhaltenen Parametern, Badges, leere Liste, `noindex` bei Filterparametern, Basis-CSS (< 3 KB), Shortcode `[dinkycal_events]`, Block `dinkycal/events`.
- **Spike (vorab, 0,5 Tag):** Suche in Ortstitel; Block ohne Build mit `ServerSideRender` + `InspectorControls`.
- **Tests:** Grenzfälle heute/gestern/mehrtägig/Mitternacht/Zeitumstellung (mit `dinkycal_today`-Filter); Parametererhalt; HTML-Snapshots; Query-Zähler (< 15 zusätzliche Abfragen, 20 Termine); axe.

### M4 – Detailseite
- Single-Template, Faktenliste (nur gefüllte Zeilen), Hauptbutton/Info-Links (URL-Allowlist), OSM-Suchlink (`map_mode`), `dinkycal-alert` bei Hinweis, Beitragsbild + Credit, „Weitere Termine" (3 nächste), `dinkycal_breadcrumb_items()`, Slug-Strategie (Datumszusatz bei Duplikat, reservierte Slugs A10).
- **Tests:** Termin ohne optionale Felder → keine leeren `dt/dd`; Escaping (XSS in Titel/Links/Ort); Snapshot.

### M5 – Kalender & strukturierte Daten
- `IcalWriter` (aus `IcalExporter` portiert), `FeedEndpoint` (`/termine/feed.ics`, `?dinkycal_feed=ics`, Parameter, ETag/Last-Modified/304, Cache-Control, optional Transient mit Invalidierung), `SingleIcs` (`/termine/<slug>/ics/`, `?format=ics`), „Zum Kalender hinzufügen" + `data-dinkycal-*`, `JsonLd` (`MusicEvent`, Regeln aus `05` §4, Filter `dinkycal_jsonld`), optional Open-Graph-Modul mit SEO-Plugin-Erkennung.
- **Tests:** Faltung UTF-8-sicher, Escaping, Ganztag/Mehrtag/über Mitternacht, `STATUS`, UID stabil; Snapshot JSON-LD (leere Felder entfallen, Statuswerte); Entwurf/Papierkorb/Passwortschutz → nie im Feed; 304-Verhalten. Manuell: Abo in Apple/Google/Thunderbird, Rich-Results-Test.

### M6 – „Nächster Termin" und Karte
- Blöcke `dinkycal/next-event` und `dinkycal/event`, Shortcode `[dinkycal_event]`, Filter `dinkycal_cache_ttl` (bis Mitternacht), kein Leerraum ohne Termin.
- **Tests:** nächster nicht abgesagter Termin; Wechsel am Folgetag (gefälschtes „heute"); leere Ausgabe.

### M7 – Import/Export
- `Exporter` (JSON/ZIP/ICS, Kompatibilitätsmodus: `postponed`→`changed`, `links[0]`→`link`, `club_event`→Kategorie), `ArchiveReader`/`MediaPath` (Pfad-Traversal, Zip-Bomben-Limits, SHA-256), `Importer` (Trockenlauf, „ergänzt, überschreibt nie", Dubletten-/Idempotenzregeln, `_dinkycal_source_id`, Platzhalter-Orte → Freitext, Bilder via `media_handle_sideload`), `ImportExportPage` (Download, Upload, Analysieren/Importieren, Protokoll-Download), `TransferStorage`-Ordner (geschützt), WP-CLI (`export`, `import --dry-run`, `seed`, `check-venues`), Aktion `dinkycal_after_import`.
- **Tests:** Import der Beispieldatei → 15 Termine / 13 Orte / 2 Kategorien, zweiter Import legt nichts an; Roundtrip (Export → leere Instanz → Export identisch); echte DinkyCal-Exportdatei als Fixture; DinkyCal-Import der Plugin-Exportdatei in der Joomla-Testinstanz (`P:\dev\dinkycal`, nur lesen/als Ziel nutzen, kein Eingriff in dessen Code); Rechte/Nonce; bösartige ZIPs.

### M8 – Skin, Datenschutz, A11y, Übersetzung, Doku, Release
- `skin-schallwende.css` aus `vorschau/style.css` (Klassenabbildung `04` §3, Variablen mit Fallback, Hell/Dunkel über Theme-Variablen), Datenschutz-Textbaustein, axe-Playwright-Läufe, manueller Tastatur-/Screenreader-Test, `.pot` + `de_DE.po/.mo` vollständig, `README.md`, `.doc/USER_GUIDE.md` (Redaktion), `.doc/THEME_GUIDE.md` (Markup-Vertrag, Overrides, Hooks), Release-ZIP + SHA-256.
- **Abnahme:** Screenshot-Vergleich mit Click-Dummy (360/768/1280, hell/dunkel), Netzwerkanalyse ohne Fremd-Requests, Lighthouse A11y ≥ 95, Laien-Test (6 Aufgaben).

### M9 – Ausbau (Phase 2, nach Rückfrage priorisieren)
Touren, Orte aufräumen/Zusammenführen, Stapelaktionen Kategorie/Ort, Gutenberg-Sidebar, Klick-Karte (selbst gehostetes Leaflet), Atom-Feed, Altadressen-Weiterleitung, Konverter Alt-Termine, `price_amount`/`offers`, `update.json`.

## 6. Reihenfolge und grobe Aufwandsschätzung

| Meilenstein | Aufwand (Personentage, agentisch + Review) | Abhängig von |
|---|---|---|
| M0 Gerüst | 1,5 | – |
| M1 Termin erfassen | 3 | M0 |
| M2 Orte | 2 | M1 |
| M3 Frontend-Liste | 3,5 (inkl. Spike) | M1 (M2 für Ortssuche) |
| M4 Detailseite | 2 | M3 |
| M5 Kalender/JSON-LD | 3 | M4 |
| M6 Nächster Termin | 1 | M3 |
| M7 Import/Export | 4 | M2, M5 (IcalWriter) |
| M8 Skin/A11y/i18n/Doku | 4 | M3–M7 |
| **Phase 1 gesamt** | **≈ 24** | |

M5 und M6 sowie M7 lassen sich nach M4 parallelisieren. Schätzungen sind grob und nach dem Spike in M3 zu überprüfen.

## 7. Querschnitt

- **Definition of Done** je PR: phpcs/phpstan/phpunit grün (PHP 8.2–8.4), Sicherheitscheckliste `07` §2, Strings in de_DE, `WP_DEBUG` ohne Warnungen, `CHANGELOG.md` + Redaktionsdoku, Abnahmeliste dokumentiert, **keine neuen externen Anfragen**.
- **Testpyramide** wie VFM: Unit (ohne WP: `Validation`, `IcalWriter`, `Scope`, Normalisierung, JSON-LD-Builder), Integration (`WP_UnitTestCase`: Meta, Query, Rechte, Import), E2E (Playwright: Laien-Aufgaben, Archiv-Filter, Feed-Abruf, axe). Fixtures in `tests/fixtures/`.
- **Sprache:** Code/Commits Englisch; UI-Quelltext Englisch + de_DE; Projektdoku Deutsch.
- **Nur-lesen-Referenzen:** `P:\dev\dinkycal`, `P:\templates\schallwende\vorschau`. Verhalten wird durch Lesen des DinkyCal-Codes übernommen (Datei je Feature in Spec `08`).
- **Dokumentationspflege:** `.doc/` wird mit jedem Meilenstein aktualisiert (Struktur analog VFM: `ARCHITECTURE`, `DEVELOPER_GUIDE`, `TESTING`, `PROJECT_STATUS`, `USER_GUIDE`, `CHANGES`); die Dateien werden **bei Bedarf angelegt**, nicht vorab als leere Hüllen.

## 8. Risiken und technische Spikes

| Risiko | Maßnahme |
|---|---|
| Rewrite-Konflikte (`/termine/` vs. Seite „Termine", `feed.ics`, `/ics/`, `kategorie`) | Regeln mit `top`-Priorität, reservierte Slugs, Kollisionswarnung in Einstellungen, Tests der Auflösung |
| Block-Template-Registrierung | mit WP ≥ 7.0 kein Problem; Spike M3 nur für Suche und Block-Editor-UI |
| Meta-Query-Performance/Sortierung (3 Klauseln) | < 5 000 Termine, Messung mit 2 000 Datensätzen (Query Monitor); notfalls Hilfsmeta `_dinkycal_sort` (nur nach Rückfrage, ändert Datenmodell) |
| Metabox-Speichern vs. Autosave/Quick-Edit/REST | zentrale Guard-Funktion + Tests je Pfad |
| Laien überfordert | Testdrehbuch früh (nach M1) mit echter Person |
| Austauschformat bricht DinkyCal-Import | Fixtures mit echter DinkyCal-Datei, Roundtrip in CI, Joomla-Testlauf vor Release |
| Theme-Drift vom Markup-Vertrag | Snapshot-Tests, `THEME_GUIDE.md` versioniert |
| Zeitzone/Sommerzeit | nur `Time::today()`; Grenzfalltests; ICS bleibt schwebend |

## 9. Offene Entscheidungen

Aus Spec `00` bereits entschieden (Name/Slug). Für den Start mit **vorgeschlagenem Standard** versehen – bitte bestätigen oder ändern:

| # | Frage | Vorschlag |
|---|---|---|
| 1 | Testumgebung: `wp-env` (Spec) oder repo-eigenes Docker-Compose wie VFM? | **Docker-Compose + `test.sh`** (A4) – ✔ entschieden |
| 2 | WP-Mindestversion? | ✔ **WP 7.0**, ohne Rückwärtskompatibilität (nur bei Bedarf) |
| 3 | Bulk „Kategorie/Ort setzen" in Phase 1 oder 2? | ✔ **Phase 2 (M9)** |
| 4 | Repository-Hoster/CI | ✔ **GitHub**, CI über GitHub Actions (`.github/workflows/ci.yml`) |
| 5 | Karte, Touren, Alt-Termine, Zeitzone, Updates, Handbuch, Beispieldaten (Standardwerte unten) | ✔ bestätigt |
| 5a | Karte (Frage 3) | Phase 1: nur OSM-Link, Klick-Karte M9 |
| 6 | Touren (Frage 4) | Phase 2 (M9); Datenfeld `tour` wird in Phase 1 bereits importiert/exportiert, ohne UI |
| 7 | Alt-Termine 2016–2025 (Frage 5) | Phase 2, Konverter außerhalb des Plugins |
| 8 | Zeitzone (Frage 6) | Schwebende Zeiten, WP-Zeitzone Europe/Berlin – wie Spec |
| 9 | Updates (Frage 7) | Phase 1: manuelles ZIP; `update.json` erst M9 und nur per Option |
| 10 | Redaktionshandbuch als Admin-Seite im Plugin (`03` §8): Quelle `.doc/USER_GUIDE.md`, Build kopiert ins ZIP – okay? | Ja |
| 11 | Beispieldaten: Kopie der JSON in `tests/fixtures/` (Repo eigenständig) statt Verweis auf `P:\templates\…`? | Ja, Kopie + Hinweis auf Quelle |

**Alle Entscheidungen sind getroffen.** M0 ist umgesetzt (Branch `m0-scaffold`); nächster Schritt: M1.
