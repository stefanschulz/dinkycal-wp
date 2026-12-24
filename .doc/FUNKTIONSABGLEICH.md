# Funktionsabgleich DinkyCal WP ↔ DinkyCal J!

Stand: 2026-12-24 · **J! 1.7.4** (`P:\dev\dinkycal`) gegen **WP 1.0.0** (vorbereitet, noch nicht getaggt).
Grundlage: Code beider Seiten, für Stapelbearbeitung, Website-Suche und Tag-Adresse zusätzlich Proben im Dev-System.
Gewollte Abweichungen stehen in Spec `08`. Das Austauschformat behandelt [AUSTAUSCHFORMAT.md](AUSTAUSCHFORMAT.md).

## 1. Lücken in WP

### In 1.0.0 geschlossen (2026-12-24)

Tag-Filter in der Liste (`?schlagwort=…` und Auswahlfeld), verlinkte Tag-Marken, Tag- und Kategorie-Seiten als Terminliste,
Kategorie als Pflicht beim Veröffentlichen.

### Kleinere Lücken

| # | J! | WP heute |
|---|---|---|
| 4 | Suche der Website findet Termine auch über Ort und Tags | WordPress-Suche findet Titel und Text, nicht Ortsname oder Adresse (Mitwirkende laut Code ebenfalls nicht) |
| 5 | Stapel „Tags entfernen“ für beliebige Tags | Hinzufügen über „Mehrfach bearbeiten“, entfernen nur das Club-Tag |
| 6 | Terminliste filtert nach Tag, „ohne Ort“, „mit/ohne Tour“ | Diese Filter fehlen (dafür Filter nach Hinweis und Club) |
| 7 | „Als Tour-Kopie speichern“ | Duplizieren übernimmt nur eine vorhandene Tour |
| 8 | Tour-Liste auf der Detailseite: alle Termine, vergangene markiert, abgesagte mit Hinweis | Nur kommende, nicht abgesagte |
| 9 | Liste/Modul: Tags, Kategorie, Ort, Datum ausblendbar | Nur Bild, Details-Link, Mitwirkende schaltbar; sonst Template-Override |
| 10 | Modul: „nur die nächsten N Tage“ | Fehlt |
| 11 | Sortierung nach Status, Tour, ID; Standardsortierung einstellbar | Nur Titel und Datum |
| 12 | Kategorien, Orte, Tags: unveröffentlicht/Papierkorb; manuelle Reihenfolge für Kategorien und Orte | Kein Status, alphabetisch |

## 2. Gewollt oder anders gelöst

| Thema | J! | WP |
|---|---|---|
| Karte | Leaflet lädt beim Seitenaufruf von cdnjs; Vorschau im Backend | Link oder Karte nach Klick, keine Vorschau (Datenschutz) |
| iCagenda-Migration | eingebaut | Konverter `bin/convert-legacy-events.py`, Weiterleitungen als Option |
| Ende-Datum | folgt dem Beginn, Knopf „Beginn übernehmen“ | leeres Ende = eintägig |
| Datumsformat | Komponentenoption | Einstellung von WordPress |
| Rechte | Joomla-ACL, einstellbar | WordPress-Rollen |
| Transfer-Ordner | Option | Konstante `DINKYCAL_TRANSFER_DIR` |
| Menüpunkte, Modul, Plugins | einzeln | ein Plugin mit Blöcken und Shortcodes |

## 3. Gleichwertig vorhanden

Termine mit Datum, Uhrzeit, Kategorie, Tags, Bild, Link, Hinweis mit eigenem Text · gemeinsame Orte mit Dubletten-Warnung,
„Als Ort übernehmen“, Filter „unbenutzt/Dubletten“, Zusammenführen, geschütztes Löschen · Touren anlegen, beitreten, verlassen ·
Stapel für Kategorie, Ort, Tour · Liste kommend/Archiv, Monatsgruppen, Seiten, Suche, Kategorie- und Datumsfilter ·
Detailseite · Export JSON/ZIP/ICS, Import mit Probelauf, Dateien auf dem Server, Bericht.

## 4. Nur in WP

Öffentlicher ICS-Feed und „Zum Kalender hinzufügen“, RSS/Atom, JSON-LD, Open Graph, Mitwirkende, Eintritt/Preis/Tickets,
mehrere Links, Hinweis „verschoben“, Club-Tag, Kartenlayout, Block „Nächster Termin“, Handbuch im Backend, WP-CLI.

## 5. Korrekturen an früheren Angaben

- README: „change many events at once (… tags)“ heißt: Tags hinzufügen, entfernen nur das Club-Tag.
- Die WP-Spalte in J!s `.doc/feature-uebersicht.md` ist bei Suchformular (Tag), Liste nach Tag und Stapel für Tags zu günstig (Suchformular und Liste nach Tag stimmen seit 1.0.0).
