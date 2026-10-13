# DinkyCal WP – Dokumentation

WordPress-Plugin zur Terminverwaltung für den schallwende e. V.; Konzept und Austauschformat von DinkyCal (Joomla). Projektdokumente liegen in diesem Ordner (`.doc/`), Struktur analog zu Vote Flow Manager.

## Inhalt

| Datei | Zweck |
|---|---|
| [PLAN.md](PLAN.md) | **Umsetzungsplan**: Festlegungen/Abweichungen von der Spec, Projektstruktur, Architektur, Meilensteine M0–M9, Risiken, offene Entscheidungen |
| [PROJECT_STATUS.md](PROJECT_STATUS.md) | Stand der Meilensteine, Abnahmeergebnisse, nächste Schritte |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Umgesetzte Verträge und Bauentscheidungen (Datenmodell, Speichern, Suche, Block-Editor) |
| [DEVELOPER_GUIDE.md](DEVELOPER_GUIDE.md) | Einrichtung, Befehle, Konventionen |
| [../.docker/README.md](../.docker/README.md) | Docker-Entwicklungsumgebung, Integrationstests |
| [../CHANGELOG.md](../CHANGELOG.md) | Änderungen je Version |
| [USER_GUIDE.md](USER_GUIDE.md) | Handbuch für die Redaktion (inkl. Testdrehbuch) |
| [AUSTAUSCHFORMAT.md](AUSTAUSCHFORMAT.md) | Format `dinkycal-export` für beide Implementierungen (WordPress, Joomla), Regeln der Weiterentwicklung |
| [THEME_GUIDE.md](THEME_GUIDE.md) | Markup-Vertrag, Overrides, Hooks, Skin für Theme-Autoren |

Weitere Dateien (`TESTING.md`) entstehen bei Bedarf, siehe PLAN §7.

## Quellen (nur lesen)

| Was | Wo |
|---|---|
| Spezifikationspaket (verbindlich) | `P:\templates\schallwende\wp-plugin-spec\` (`00`–`10`, `anhang/beispieldaten-schallwende.json`) |
| Vorbild Funktion/Austauschformat | `P:\dev\dinkycal` (Joomla, GPL-3.0-or-later) |
| Vorbild Projektstruktur/Tests | `P:\dev\voteflowmanager` |
| Referenzdesign (Click-Dummy) | `P:\templates\schallwende\vorschau\` |
