# Austauschformat `dinkycal-export` (Stand 0.11.0)

Gemeinsames Format von DinkyCal (Joomla) und DinkyCal WP. Diese Seite beschreibt es so, dass beide Seiten es unabhängig umsetzen können.

## Regeln der Weiterentwicklung

1. `format_version` bleibt **1**. Ein Anheben sperrt jede ältere Installation aus (der Joomla-Import lehnt Versionen über 1 ab).
2. Neue Angaben sind **additiv und optional**: ein neuer Abschnitt oder ein neues Feld. Ältere Importer lesen nur, was sie kennen, und ignorieren den Rest (geprüft am Joomla-Importer 1.5.2).
3. Fehlt ein optionaler Abschnitt, bedeutet das „nichts“ (keine Tags, keine Touren …), nie einen Fehler.
4. Zuordnung über **Alias** (Fallback: Titel), nie über die IDs der Datei – diese gelten nur innerhalb der Datei.
5. Der Import **ergänzt nur** und überschreibt nie. Ein schon vorhandener Termin (Schlüssel Titel|Daten|Beginn|Ort) wird nicht verändert, auch nicht um Tags.
6. `ext` ist für Angaben, die die Joomla-Seite nicht kennt. Sobald Joomla eine Angabe unterstützt, wandert sie aus `ext` in ein eigenes Feld; die neuere Software liest zur Not beide.

## Kopf und Abschnitte

```json
{
  "format": "dinkycal-export",
  "format_version": 1,
  "component_version": "0.11.0",
  "exported_at": "2026-10-13T17:00:00Z",
  "categories": [ { "id": 1, "title": "…", "alias": "…", "description": "", "published": 1, "ordering": 1, "created": null, "modified": null } ],
  "tags":       [ { "id": 5, "title": "Open air", "alias": "open-air", "description": "" } ],
  "venues":     [ … ],
  "events":     [ … ]
}
```

Pflicht sind `categories`, `venues` und `events`. **Neu: `tags`** (optional).

## Tags (neu)

- Abschnitt `tags`: je Tag `id` (nur in der Datei gültig), `title`, `alias`, optional `description`.
- Je Termin `tag_ids`: Liste der `id`s aus `tags`. Fehlt sie oder ist sie leer, hat der Termin keine Tags.
- Import: Tags werden über den `alias` gesucht (Fallback: Titel, daraus der Alias) und bei Bedarf angelegt. Unbekannte IDs in `tag_ids` werden übersprungen.
- **Club-Veranstaltungen** sind in DinkyCal WP das Tag, dessen Alias in den Einstellungen steht (Standard `verein`). Ältere Dateien sagen es anders; der Import erkennt alle Wege: `tag_ids` (Alias = Club-Tag), `ext.club_event` = `true` und – im Kompatibilitätsmodus – die Club-Kategorie (Einstellung `map_category_to_club`).

### Umsetzung in DinkyCal (Joomla)

Empfehlung: das **Joomla-Tag-System** (`com_tags`, Tabelle `#__tags`, Zuordnung `#__contentitem_tag_map`) nutzen statt einer eigenen Tabelle. Export: `tags` = Tags, die mindestens ein Termin trägt (`alias`, `title`); `tag_ids` aus der Zuordnung. Import: Tag per Alias suchen, sonst anlegen, Zuordnung ergänzen. Joomla-Tags sind hierarchisch; in der Datei zählt nur der Alias, die Hierarchie wird nicht übertragen.

## Kompatibilitätsmodus (DinkyCal WP → ältere DinkyCal-Versionen)

Standard beim Export aus DinkyCal WP: „verschoben“ wird „Programmänderung“, der erste Info-Link wird `link`, und Club-Termine ohne Kategorie bekommen die Club-Kategorie. `tags`/`tag_ids` und `ext` werden **immer** mitgeschrieben; ältere Importer ignorieren sie.

## `ext` (Angaben ohne Entsprechung in DinkyCal Joomla)

`performers`, `price`, `price_amount` (optional, Dezimalstring), `ticket` (`label`, `url`), `links` (Liste), `club_event` (Wahrheitswert, nur Rückwärtskompatibilität), `notice` (Originalart, z. B. `postponed`).
