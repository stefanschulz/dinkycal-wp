# Austauschformat `dinkycal-export` (Stand 1.0.0)

Gemeinsames Format von DinkyCal J! (Joomla) und DinkyCal WP. **Maßgeblich ist `P:\dev\dinkycal\.doc\export-format.md`** (Joomla-Projekt, Stand 1.7.1); diese Seite fasst zusammen, was für die WordPress-Seite zählt, und hält fest, wie DinkyCal WP die Regeln umsetzt. Bei Abweichungen gilt das Joomla-Dokument.

## Regeln der Weiterentwicklung

1. `format_version` bleibt **1**. Ein Anheben sperrt jede ältere Installation aus (der Joomla-Import lehnt Versionen über 1 ab).
2. Neue Angaben sind **additiv und optional**: ein neuer Abschnitt oder ein neues Feld. Ältere Importer lesen nur, was sie kennen, und ignorieren den Rest (geprüft am Joomla-Importer 1.5.2).
3. Fehlt ein optionaler Abschnitt, bedeutet das „nichts“ (keine Tags, keine Touren …), nie einen Fehler.
4. Zuordnung über **Alias** (Fallback: Titel), nie über die IDs der Datei – diese gelten nur innerhalb der Datei.
5. Der Import **ergänzt nur** und überschreibt nie. Ein schon vorhandener Termin (Schlüssel Titel|Daten|Beginn|Ort) wird nicht verändert, auch nicht um Tags.
6. Tour-Schlüssel sind 1 bis 32 Buchstaben und Ziffern (`^[A-Za-z0-9]{1,32}$`), Groß-/Kleinschreibung bleibt erhalten; beide Programme erzeugen 16 Hexzeichen, nehmen aber jeden gültigen Schlüssel an.
7. `ext` ist für Angaben, die die Joomla-Seite nicht kennt. Sobald Joomla eine Angabe unterstützt, wandert sie aus `ext` in ein eigenes Feld; die neuere Software liest zur Not beide.

## Kopf und Abschnitte

```json
{
  "format": "dinkycal-export",
  "format_version": 1,
  "generator": "dinkycal-wp",
  "component_version": "1.0.0",
  "exported_at": "2026-10-13T17:00:00Z",
  "categories": [ { "id": 1, "title": "…", "alias": "…", "description": "", "published": 1, "ordering": 1, "created": null, "modified": null } ],
  "tags":       [ { "id": 5, "title": "Open air", "alias": "open-air", "description": "" } ],
  "venues":     [ … ],
  "events":     [ … ]
}
```

Pflicht sind `categories`, `venues` und `events`. **Neu: `tags`** (optional). Optional im Kopf: `generator` (`dinkycal-wp` bzw. `dinkycal-joomla`), nur zur Herkunftsangabe; Leser dürfen es ignorieren.

## Tags (neu)

- Abschnitt `tags`: je Tag `id` (nur in der Datei gültig), `title`, `alias`, optional `description`.
- Je Termin `tag_ids`: Liste der `id`s aus `tags`. Fehlt sie oder ist sie leer, hat der Termin keine Tags.
- Import: Tags werden über den `alias` gesucht (Fallback: Titel, daraus der Alias) und bei Bedarf angelegt. Unbekannte IDs in `tag_ids` werden übersprungen.
- **Club-Veranstaltungen** sind in DinkyCal WP das Tag, dessen Alias in den Einstellungen steht (Standard `verein`). Ältere Dateien sagen es anders; der Import erkennt alle Wege: `tag_ids` (Alias = Club-Tag), `ext.club_event` = `true` und – im Kompatibilitätsmodus – die Club-Kategorie (Einstellung `map_category_to_club`).

### Umsetzung in DinkyCal J! (Joomla, ab 1.7.0)

J! hat **eigene Tags** (eigene Tabelle, eindeutiger Alias; *nicht* das Tag-System `com_tags`). Im Format zählt nur der Alias. Der Status eines Tags (veröffentlicht/unveröffentlicht) und eine Hierarchie werden nicht übertragen: importierte Tags sind veröffentlicht und flach. J! schreibt alle Tags, die nicht im Papierkorb liegen, auch unbenutzte. Beim Import gilt auf beiden Seiten: `tag_ids` werden nur für Termine ausgewertet, die der Import neu anlegt; unbekannte `tag_ids` werden gemeldet und übersprungen.

## Position und Kartenbild am Ort

Optional in `venues[]` (J! ab 1.8.3, `format_version` bleibt 1): `lat`, `lon` (Zahlen in Grad, beide oder keine, sonst `null`), `map_zoom` (0–19 oder `null`) und `map_image` (nur im ZIP: Eintrag `maps/venue-<ID>-<8 Hex>.jpg`, JPEG bis 1 MB und 1600 px Kantenlänge, nicht in `media[]`).

- **Speicherung in WP:** Orts-Meta `_dinkycal_lat`, `_dinkycal_lon`, `_dinkycal_map_zoom`, `_dinkycal_map_image`; die Bilder liegen unter `uploads/dinkycal-maps/`.
- **Import:** nur für neu angelegte Orte. Ein Bild wird geprüft und neu geschrieben; ein unbrauchbares wird mit Warnung ausgelassen.
- **Verwendung:** Die Terminseite zeigt das Kartenbild und verlinkt auf die Position. Beim Seitenaufruf wird nichts von OpenStreetMap geladen.
- **Adresse geändert:** Position und Bild werden verworfen, sie gehören zur alten Adresse; im Ortsformular lassen sie sich neu anlegen.

## Kompatibilitätsmodus (DinkyCal WP → ältere DinkyCal-Versionen)

Standard beim Export aus DinkyCal WP: „verschoben“ wird „Programmänderung“, der erste Info-Link wird `link`, und Club-Termine ohne Kategorie bekommen die Club-Kategorie. `tags`/`tag_ids` und `ext` werden **immer** mitgeschrieben; ältere Importer ignorieren sie.

## `ext` (Angaben ohne Entsprechung in DinkyCal Joomla)

`links` (Liste mit höchstens einem Eintrag: Beschriftung und Adresse), `club_event` (Wahrheitswert, nur Rückwärtskompatibilität), `notice` (Originalart, z. B. `postponed`).

Ältere WP-Dateien mit `performers`, `price`, `price_amount` oder `ticket` werden gelesen, diese Angaben aber nicht übernommen.

## Offene Punkte mit DinkyCal J!

Entschieden ist noch nichts; WP stellt sich darauf ein, sobald J! festlegt.

1. **Bildpfade – entschieden (0.11.2).** WP schreibt Bilder als `images/uploads/<Pfad unterhalb von uploads>` (z. B. `images/uploads/2026/10/foto.jpg`), im ZIP unter `media/images/uploads/…`, wie J! es vorgeschlagen hat; so sind WP-Bilder in Joomla von eigenen getrennt. Beim Import entfernt WP das Präfix `images/uploads/` wieder (ein WP-Export landet am alten Platz der Mediathek); jeder andere Pfad `images/<Pfad>` (J!-Stil, z. B. `images/events/a.jpg`) landet als `<Pfad>` im Uploads-Ordner. Ältere WP-Exporte (`images/2026/10/…`) lassen sich weiter importieren.
2. **Slugs bei Touren.** Mehrere Termine mit gleichem `alias`: WP macht daraus eindeutige Slugs (`<slug>-<Datum>`), der Alias ist nur ein Vorschlag.
3. **Beschreibungs-HTML.** WP bereinigt mit `wp_kses_post`, J! mit dem Joomla-Textfilter; das Ergebnis kann abweichen.
4. **Club.** J! kennt kein Sonder-Tag „Club“. Die WP-Seite schreibt das Club-Tag als normales Tag und im Kompatibilitätsmodus zusätzlich die Club-Kategorie.
