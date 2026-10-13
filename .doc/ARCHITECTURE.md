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

## Tests

`tests/Integration/IntegrationTestCase` registriert Beitragstypen und Meta vor jedem Test neu und legt vor jeder Testklasse die Standardkategorien an – `WP_UnitTestCase` entfernt beides nach jedem Test bzw. jeder Klasse. E2E-Tests (`tests/e2e/editor-tasks.spec.ts`) bilden die Redakteursaufgaben im echten Block-Editor ab und räumen über WP-CLI im Docker-Stack auf (nur lokal).
