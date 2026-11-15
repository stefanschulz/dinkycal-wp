# DinkyCal WP – Architektur (Stand M1)

Konzept und Begründungen: [PLAN.md](PLAN.md). Hier stehen die umgesetzten Verträge und die Entscheidungen, die beim Bauen gefallen sind.

## Datenmodell

| Element | Umsetzung |
|---|---|
| Termin | Beitragstyp `dinkycal_event` (Titel, Inhalt, Beitragsbild, Auszug), eigene Capabilities `*_dinkycal_events`, `custom-fields` aktiv (Meta über REST) |
| Ort | Beitragstyp `dinkycal_venue`, nicht öffentlich, Capabilities `*_dinkycal_venues` |
| Kategorie | Taxonomie `dinkycal_category`, nicht hierarchisch, `meta_box_cb => false` (Auswahl in der Metabox „Termin-Details“, ein Begriff) |
| Felder | Post-Meta `_dinkycal_<feld>`, Liste in `Meta/Fields.php`; alle `show_in_rest`, mit Sanitizer und `auth_callback` |
| Speicherform | **Immer gespeichert:** `date_from`, `date_to`, `time_from` (auch leer) – Listen-Joins brauchen sie. **Sonst sparsam:** leere Werte werden gelöscht. `links` = JSON-String, `club_event` = `'1'` |

## Validierung (`Meta/Validation`)

`Validation::validate(array $raw)` verarbeitet nur die übergebenen Schlüssel und liefert `values` + `messages`. Einzelwerte (REST, direkte Meta-Schreibzugriffe) laufen über `sanitize_single()` (Sanitizer-Callback der Meta-Registrierung) – ohne Feldübergreifende Regeln. Alle Regeln aus Spec `02` sind in `tests/Integration/ValidationTest.php` abgedeckt.

## Speichern (Metabox)

`Admin/EventMetabox::save()` läuft nur bei echtem Formular-Submit: Nonce → kein Autosave/keine Revision → `edit_post`. Quick Edit und Bulk Edit senden das Nonce nicht und berühren die Event-Meta deshalb nie.

**Veröffentlichen ohne Datum:** nach dem Speichern der Metabox wird ein veröffentlichter Termin ohne `date_from` auf Entwurf zurückgesetzt (+ Meldung). Im Block-Editor speichert WordPress den Beitrag (REST) *vor* den Meta-Boxen (Hintergrund-POST `meta-box-loader`); deshalb greift die Prüfung erst im zweiten Schritt, und `admin-event.js` lädt die Seite neu, damit die Meldung sichtbar wird. Bulk-/Quick-Edit prüfen in `PublishGuard::filter_post_data()` anhand der gespeicherten Meta.

**Veröffentlichungsdatum ≠ Termin:** `PublishGuard` setzt Status `future` auf `publish` und Datum auf „jetzt“.

## Meldungen (`Admin/Notices`)

Transient je Benutzer. Der Block-Editor speichert Meta-Boxen per POST, der auf eine GET-Seite weiterleitet, und verwirft deren HTML. Meldungen werden daher nur bei echten Seitenaufrufen (`Sec-Fetch-Dest: document`, oder Header fehlt) ausgegeben und gelöscht.

## Block-Editor (WP 7)

- Der Meta-Box-Bereich ist standardmäßig eingeklappt. `admin-event.js` setzt per `core/preferences` die **Defaults** (`metaBoxesMainIsOpen`, `metaBoxesMainOpenHeight` = 45 % der Fensterhöhe). Ohne Höhe füllt der geöffnete Bereich das ganze Fenster und der Editor hat Höhe 0. Nutzerwerte überschreiben die Defaults.
- Beschriftung des Speichern-Buttons bei veröffentlichten Beiträgen: „Save“ (nicht „Update“) – wichtig für E2E-Tests.

## Abfragen (`Query/`)

- `EventQuery::args($params)` baut `WP_Query`-Argumente (Scope kommend/Archiv/alle, von/bis, Kategorie, Ort, Verein, Hinweis, Suche). „Heute“ immer über `Time::today()`.
- Benannte Meta-Klauseln `dinkycal_date_from` (und `dinkycal_no_date`) in einer OR-Gruppe → `WP_Meta_Query` nutzt LEFT JOINs, Termine ohne Datums-Meta (frische Entwürfe) fallen aus unbegrenzten Listen nicht heraus. Sortierung: kommend `date_from ASC`, Archiv/alle `DESC`, dann Titel. Die Uhrzeit ist noch **kein** Sortierkriterium (offen für M3).
- **Suche (Entscheidung):** `Query/Search` ersetzt per `posts_search` die Standardsuche, wenn die Query das Argument `dinkycal_search` trägt. Jedes Wort muss in Titel, Inhalt, Auszug, Freitext-Ort/Adresse oder Ortstitel vorkommen (korrelierte `EXISTS`-Unterabfragen). Keine zweite Abfrage; Seitenzählung bleibt korrekt. Wiederverwendbar im Frontend (M3).
- Admin-Liste (`Admin/EventList`): Standardansicht „Kommende“ inkl. Entwürfe ohne Datum (stehen oben); Ansichten `dinkycal_view=upcoming|past|all`, `post_status=draft|trash`; `id:12` springt auf einen Termin.

## Orte (M2)

- `Venues/VenueRepository` ist die einzige Stelle für Ortsabfragen: `all()`, `search()` (Name enthält **oder** Adresse beginnt mit), `find_duplicates()`, `find_exact()`, `create_or_reuse()`, `usage_counts()` (ein Query für alle Orte einer Listenseite), `detach_from_events()`.
- `Venues/Normalizer` (rein, ohne WP): Namen ohne Groß-/Kleinschreibung, Mehrfach-Leerzeichen und angehängtes Länderkürzel `(NL)`; Adressen zusätzlich ohne Satzzeichen. „Gleicher Ort“ = gleicher Name **und** gleiche Adresse (Wiederverwendung); Dublettenwarnung = gleicher Name **oder** gleiche Adresse.
- Ort-Auswahl (`Admin/VenuePicker`, `assets/js/venue-picker.js`): bis `LOCAL_LIMIT` (300) Orte stehen im Seitenquelltext und werden im Browser gefiltert, darüber fragt die Suche den Server (entprellt). Ohne JavaScript bleibt das normale Auswahlfeld. Der gewählte Ort ist immer eine Option. AJAX: `dinkycal_venue_search`, `dinkycal_venue_adopt` (Nonce + Capability).
- Löschschutz (`Admin/VenueTrash`): `pre_trash_post` verweigert den Papierkorb für Orte in Benutzung (Hinweis); die Zeilenaktion „Papierkorb…“ führt zu einer Bestätigungsseite, die Name und Adresse als Freitext in die Termine schreibt (alle Status, auch Papierkorb) und dann den Ort in den Papierkorb legt. `before_delete_post` übernimmt beim endgültigen Löschen ebenfalls.
- Meldungen im Block-Editor: nach dem Speichern der Meta-Boxen holt `admin-event.js` anstehende Meldungen per AJAX (`dinkycal_pending_notices`) und zeigt sie als Snackbar (Orte-Bildschirm). Termine laden stattdessen neu (siehe oben).

## Öffentliche Liste (M3)

- **Ein Renderer, ein Markup:** `Frontend/Renderer` erzeugt Liste/Karten für Archiv, Block und Shortcode; Markup liegt in `templates/` (`events-list`, `event-item`, `event-card`, `events-chips`, `events-filter`, `events-pagination`, `archive-template`) und ist über `<theme>/dinkycal/<name>.php` überschreibbar (`Frontend/Templates`). Jedes Template bekommt nur `$context`.
- **Archiv über die Hauptabfrage:** `Frontend/Archive::pre_get_posts()` wendet die URL-Parameter (`Frontend/Params`, rein, ungültige Werte werden ignoriert) via `EventQuery` auf die Hauptabfrage an (Post-Typ-Archiv und Kategorie-Archiv). Der Block mit `archive: true` rendert diese Hauptabfrage – so funktionieren 404-Behandlung, `paged` und Seitenzahlen ohne zweite Abfrage. Block-Themes bekommen die Vorlage per `register_block_template()` (WP ≥ 7), klassische Themes per `template_include`, falls das Theme keine eigene `archive-dinkycal_event.php` hat.
- **Blöcke/Shortcodes** nutzen eine eigene Abfrage; URL-Parameter gelten dort nur, wenn die Liste interaktiv ist (Filter, Suche oder Seitenblätterung aktiv). Ohne diese Optionen ist die Liste statisch und vom Request unabhängig.
- **Zeit:** „heute“ = `Time::today()`; Datum/Uhrzeit werden als schwebende Werte ohne Zeitzonenverschiebung formatiert (`Frontend/Format`: UTC-Formatierung, Namen über `wp_date`). „Uhr“ gehört in das WordPress-Zeitformat (`H:i \U\h\r`), nicht ins Plugin. Sortierung: `date_from`, dann `time_from` (Termine ohne Uhrzeit zuerst), dann Titel; kommend aufsteigend, Archiv absteigend.
- **Performance:** Orte, Kategorien, Meta und Beitragsbilder werden vorab geladen; < 15 zusätzliche Abfragen für 20 Termine (Test). Stylesheet nur bei Ausgabe einer Liste.
- **Suche** erweitert gegenüber der Spec: auch das Feld „Mitwirkende“ (Künstler sind der häufigste Suchbegriff).
- **A11y:** axe (WCAG 2 A/AA, 2.1/2.2 AA) im E2E-Test; das Plugin-CSS sorgt für 24 px Zielgröße der Seitenlinks.

## Detailseite (M4)

- `Frontend/SingleRenderer` baut den Kontext, `templates/event-single.php` druckt ihn (Spec `04` §4). Block-Themes: Block `dinkycal/event-single` (nimmt `postId` aus dem Kontext) in der registrierten Vorlage `single-dinkycal_event`; klassische Themes: `template_include` auf `templates/single-template.php`, falls das Theme keine eigene `single-dinkycal_event.php` hat.
- Links werden bei der Ausgabe erneut geprüft (`Validation::url`), auch wenn die Meta-Sanitizer schon filtern (Altdaten, direkte DB-Schreibzugriffe).
- Karte: nur ein OSM-Suchlink (`rel="noopener"`), kein Embed; `map_mode=off` blendet ihn aus, `click` (Phase 2) verhält sich bis dahin wie `link`.
- „Weitere Termine“: die nächsten drei kommenden, nicht abgesagten Termine ohne den aktuellen (Karten-Template `event-card`). Tour-Liste folgt in Phase 2.
- CSS der Detailseite liegt getrennt in `dinkycal-single.css` und wird nur dort geladen (das Listen-CSS bleibt unter 3 KB).
- Slugs (`Frontend/Slugs`): `wp_unique_post_slug_is_bad_flat_slug` sperrt reservierte Wörter; `wp_unique_post_slug` bevorzugt `<slug>-<datum>`; weil der Block-Editor erst den Beitrag und danach das Formular mit dem Datum speichert, ersetzt `Slugs::apply_date_suffix()` nach dem Speichern der Metabox eine von WordPress erzeugte Zahl (`-2`) durch das Datum – ein vom Redakteur selbst gewählter Slug bleibt unangetastet.
- „Zum Kalender hinzufügen“ erscheint auf der Detailseite erst mit M5 (Einzel-ICS).

## Kalender und strukturierte Daten (M5)

- **`Feeds/IcalWriter`** ist rein (Arrays rein, Text raus) und aus DinkyCal `IcalExporter` portiert; `Feeds/IcalEvent` übersetzt einen Termin-Beitrag in dieses Array (UID, Ort, Beschreibung, Kategorien). Derselbe Writer bedient Feed, Einzel-ICS und später den Admin-Export (M7).
- **Feed:** `Feeds/FeedEndpoint` hängt sich in `template_redirect` ein; `response()` liefert Status, Header und Text (testbar), `maybe_serve()` gibt sie aus und beendet die Anfrage. Der ETag ist ein MD5 des Textes (verrät nichts Internes), `Last-Modified` das jüngste `post_modified_gmt`. Standardumfang: Termine mit Ende ≥ heute − 12 Monate (benannte `from`-Klausel von `EventQuery`).
- **Adressen:** `Rewrite` registriert `^termine/feed\.ics/?$` und `^termine/([^/]+)/ics/?$` mit Priorität „top“; geflusht wird nur bei Aktivierung (und – sobald die Einstellungsseite existiert – beim Ändern von `archive_slug`/`feed_slug`). Ohne sprechende Adressen gelten `?dinkycal_feed=ics` und `?format=ics`.
- **Einzel-ICS:** `Feeds/SingleIcs`. Nicht veröffentlichte, passwortgeschützte oder datumslose Termine ergeben die normale 404-Seite.
- **Maschinenlesbare Texte** (Titel, Orte, Kategorien) werden mit `IcalWriter::html_to_text()` entschlüsselt: WordPress speichert Begriffsnamen (und Titel von Nutzern ohne `unfiltered_html`) HTML-maskiert, im Kalender soll `&` stehen, nicht `&amp;`. Dafür wird der rohe `post_title` benutzt, nicht `get_the_title()` (das würde typografische Entities erzeugen).
- **JSON-LD** (`Schema/JsonLd`): Aufbau nach Spec `05` §4, `endDate` nach denselben Regeln wie `DTEND`; Ausgabe in `wp_head` nur für veröffentlichte Detailseiten; `</` wird als `<\/` ausgegeben.
- **Open Graph** (`Frontend/OpenGraph`): kleines optionales Modul, schaltet sich bei aktivem SEO-Plugin selbst ab.

## Karten: „Nächster Termin“ und Einzeltermin (M6)

- `Frontend/Cards` liefert beide Ausgaben und gibt bei „nichts anzuzeigen“ einen **leeren String** zurück; die `render.php` der Blöcke gibt dann auch den Wrapper nicht aus (kein Leerraum auf der Startseite).
- Nächster Termin: `EventQuery` (kommend, `hide_cancelled`, Limit 1). Ein mehrtägiger Termin, der heute läuft, gilt als kommend (`date_to >= heute`). Ausverkauft/verschoben/geändert bleiben sichtbar (mit Badge), nur „abgesagt“ wird übersprungen.
- Einzeltermin: nur `publish` ohne Passwort; `event-card.php` rendert allein stehend als `<article>` mit wählbarer Überschriftenebene (2–5), in Listen weiterhin als `<li>`/`<h3>`. Hero: eigenes Template `event-next.php` (`<article class="dinkycal-next …">`, Label, Datumsbox, Details-Button mit `aria-label`).
- **Cache:** `Frontend/Cache::ttl()` = Sekunden bis Mitternacht in der Website-Zeitzone (Sommerzeitwechsel eingerechnet, mindestens 60 s, per `dinkycal_cache_ttl` änderbar). Das Plugin sendet **keine** eigenen Cache-Header (die Ausgabe sitzt mitten in Seiten, die Header sind oft schon raus), sondern meldet die TTL über `do_action( 'dinkycal_date_dependent_output', $ttl )`; Cache-/CDN-Integrationen oder das Theme können sie übernehmen.
- Editor-Blöcke ohne Build; die Event-Auswahl nutzt `ComboboxControl` mit REST-Suche (`/wp/v2/dinkycal-events?search=`).

## Import/Export, Einstellungen, WP-CLI (M7)

- **Austauschformat** `dinkycal-export` v1 plus `ext` (Felder, die DinkyCal Joomla nicht kennt); Kompatibilitätsmodus (Standard) bildet sie auf Joomla-Felder ab. `Transfer/Exporter` baut das Dokument, `Transfer/ArchiveReader` liest JSON oder ZIP (Größenlimit 64 MB), `Transfer/Importer` schreibt, `Transfer/Service` ist die gemeinsame Schicht für Admin-Seite und WP-CLI.
- **Import ergänzt nur.** Idempotenz über den Schlüssel Titel|Datum|Zeit|Ort; `source_id` = `dinkycal:<8 hex>:<id>`. Orte ohne Adresse oder mit Platzhalter werden Freitext (`venues_as_text`). Trockenlauf (`apply( $reader, true )`) schreibt nichts und löst `dinkycal_after_import` nicht aus.
- **Bilder** liegen im Archiv unter dem portablen Pfad `images/uploads/<Upload-Pfad>` (J!-Stil `images/<Pfad>` wird beim Import als `<Pfad>` abgelegt) (`Transfer/MediaPath`), werden per `media_handle_sideload` mit `upload_dir`-Filter wiederhergestellt; SHA-256-Prüfung, bei Kollision mit anderem Inhalt Umbenennen mit Prüfsumme; Nicht-Bilder und SVG werden abgelehnt, Namen aus dem Archiv werden nie als Pfad vertraut.
- **Transferordner** (`Transfer/Storage`): `uploads/dinkycal-transfer` oder Konstante `DINKYCAL_TRANSFER_DIR`; `.htaccess`, `index.php`, zufällige Dateinamen. Berichte: Transient `dinkycal_report_<token>`, CSV mit Schutz vor Formeln (`Report::safe()`).
- **Admin**: `Admin/ImportExportPage` (Untermenü, `manage_options`, `admin-post`-Aktionen mit Nonce) und `Admin/SettingsPage` (Settings API; `Settings::sanitize()`; setzt `FLUSH_FLAG`, `Plugin::maybe_flush_rewrite_rules()` erneuert die Regeln auf `init`).
- **WP-CLI** (`Cli/Commands`): `wp dinkycal export|import|seed|check-venues`; `seed` importiert `samples/beispieldaten-schallwende.json`.

## Tags statt Club-Flag (0.11.0)

- **Taxonomie** `dinkycal_tag` (nicht hierarchisch, beliebig viele je Termin, REST, eigene Capabilities `*_dinkycal_tags`); die Eingabe nutzt das Standard-Tag-Feld des Block-Editors bzw. der klassischen Seitenleiste.
- **Club-Tag**: `Tags::club_slug()` (Einstellung `club_tag`, Standard `verein`) ersetzt das frühere Meta `_dinkycal_club_event`. Alle Stellen, die „Club“ meinten (Filter `club`/`non_club` in `EventQuery`, Chip, Pille, `organizer` im JSON-LD, Export/Import-Zuordnung, Stapelaktion, Terminliste) fragen jetzt das Tag.
- **Abfrage**: `EventQuery` baut ein `tax_query` mit `AND` aus Kategorie, `tag`, `club` und `non_club` (`NOT IN`).
- **Migration** (`Migration::club_flag_to_tag()`, aus `Plugin::maybe_upgrade()` bei Versionen unter 0.11.0): setzt das Club-Tag bei Terminen mit Flag und löscht das Meta; idempotent. Das Hochstufen vergibt auch neue Capabilities (`Capabilities::grant()`).
- **Austauschformat**: Version bleibt 1; neuer optionaler Abschnitt `tags` und je Termin `tag_ids`, Details in [AUSTAUSCHFORMAT.md](AUSTAUSCHFORMAT.md). `ext.club_event` bleibt für ältere Versionen.

## Phase 2 (M9)

- **Touren** (`Tours/Tours`): kein eigener Datensatz, nur der Schlüssel `_dinkycal_tour` (16 Hex) an den Terminen; `options()` gruppiert per SQL (feste Meta-Schlüssel, nichts Nutzerseitiges), `EventQuery` kennt den Parameter `tour`. Metabox-Feld `tour_choice` (`''`, `new` oder Schlüssel; fehlt das Feld, bleibt die Tour unverändert), Detailseite `SingleRenderer::tour()`.
- **Orte aufräumen**: `VenueRepository::duplicate_groups()` (Union-Find über normalisierten Namen und Adresse, Ketten ergeben eine Gruppe), `without_events()`, `merge()` (Termine umhängen, dann endgültig löschen; `before_delete_post` findet nichts mehr zu entkoppeln). Filter und Stapelaktion in `Admin/VenueList`, Bestätigungsseite `Admin/VenueMerge`.
- **Stapelaktionen mit Wert** (`Admin/EventBulk`): Aktionen der Liste führen auf eine versteckte Bestätigungsseite (Anzahl, Wertfeld, Nonce); `EventBulk::apply()` prüft Kategorie/Ort/Tour-Schlüssel und ändert nur Termine, die der Nutzer bearbeiten darf.
- **Feeds**: `Feeds/EventFeed` ordnet den WordPress-Feed des Archivs (`pre_get_posts`, nur Feed + Beitragstyp) nach Termindatum, Titel mit Datum, Datum/Ort vor dem Text. `Frontend/LegacyRedirects` (Einstellung, Standard aus) leitet alte Adressen nur bei 404 um.
- **Klick-Karte**: `map_mode=click`; Platzhalter im Template `event-single.php`, `assets/js/map.js` (ES5, `defer`) lädt erst nach dem Klick Leaflet (`assets/vendor/leaflet`, BSD-2) und fragt Nominatim; Kacheln von `tile.openstreetmap.org`; Marker als `circleMarker` (keine Bilddateien). Ohne JavaScript bleibt der OSM-Link (`<noscript>`).
- **Eintrittsbetrag** `price_amount` (Dezimalstring, `Validation::amount()`), im Austauschformat unter `ext.price_amount`, im JSON-LD als `offers` (Währung per Filter, Verfügbarkeit aus dem Hinweis).
- **Handbuch** (`Admin/Handbook`, `Support/MiniMarkdown`): `docs/redaktion.md` (der Build kopiert `.doc/USER_GUIDE.md` hinein; im Entwicklungs-Checkout wird das Original gelesen). Der Konverter versteht nur die im Handbuch verwendeten Markdown-Elemente und maskiert alles andere.
- **Alt-Termine**: `bin/convert-legacy-events.py` (einmalig, außerhalb des Plugins).

## Tests

`tests/Integration/IntegrationTestCase` registriert Beitragstypen und Meta vor jedem Test neu und legt vor jeder Testklasse die Standardkategorien an – `WP_UnitTestCase` entfernt beides nach jedem Test bzw. jeder Klasse. E2E-Tests (`tests/e2e/editor-tasks.spec.ts`) bilden die Redakteursaufgaben im echten Block-Editor ab und räumen über WP-CLI im Docker-Stack auf (nur lokal).
