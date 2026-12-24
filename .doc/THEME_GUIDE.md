# DinkyCal WP – Theme-Leitfaden

Das Plugin liefert **semantisches, serverseitig erzeugtes Markup mit stabilen Klassen**; das Theme gestaltet es. Es gibt kein Pflicht-JavaScript. Der Markup-Vertrag (Klassen, Struktur) ist verbindlich und steht in der Spezifikation `04`; hier die Kurzfassung für Theme-Autoren.

## 1. Stile
| Datei | Zweck |
|---|---|
| `assets/css/dinkycal.css` | neutrale Grundstile (nur Anordnung), wird nur geladen, wenn eine Liste/Karte erscheint |
| `assets/css/dinkycal-single.css` | Detailseite |
| `assets/css/skin-schallwende.css` | optionales Skin (Einstellung *Erscheinungsbild*, Filter `dinkycal_skin`) |

Alle Stile abschalten: `add_filter( 'dinkycal_enqueue_styles', '__return_false' );` (dann ist das Theme für alles verantwortlich).

### Skin „Schallwende“
Abgeleitet aus dem Click-Dummy. Farben kommen aus den Theme-Variablen `--bg2`, `--panel`, `--line`, `--text`, `--muted`, `--strong`, `--cyan`, `--cyan-l`, `--yellow` (sowie `--r`, `--mono`), falls das Theme sie definiert; sonst gelten die Rückfallwerte im Skin (hell, dunkel bei `data-theme="dark"` auf `<html>`). Ein Theme, das für den Dunkelmodus seine Variablen umschaltet, schaltet damit das Skin mit um. Das Skin rät nicht aus `prefers-color-scheme`, weil es nicht wissen kann, ob das Theme dem folgt.

## 2. Templates und Overrides
Ein Ordner `<theme>/dinkycal/` überschreibt Plugin-Templates (Klassische Themes und Block-Themes):

| Datei | Inhalt |
|---|---|
| `events-list.php` | Liste (Abschnitt mit Monatsüberschriften, Paginierung, Abo-Link) |
| `event-item.php` | ein Termin in der Listenansicht |
| `event-card.php` | ein Termin als Karte (auch „Weitere Termine“) |
| `event-next.php` | Hero-Karte „Nächster Termin“ |
| `event-single.php` | Detailseite |
| `events-chips.php`, `events-filter.php`, `events-pagination.php` | Filter-Chips, Suchformular, Seitenlinks |

Kategorie- und Tag-Seiten (`/termine/kategorie/<slug>/`, `/termine/tag/<slug>/`) verwenden die Vorlage `archive-dinkycal_event`, sofern das Theme keine eigene `taxonomy-dinkycal_category` bzw. `taxonomy-dinkycal_tag` hat. Filterparameter der Liste: `ansicht`, `kategorie`, `schlagwort` (Tag), `verein`, `q`, `von`, `bis`, `seite`.

Block-Themes können außerdem die registrierten Block-Vorlagen `archive-dinkycal_event` und `single-dinkycal_event` im Site-Editor ändern. Der Pfad eines Plugin-Templates ist per Filter `dinkycal_template_path` änderbar.

## 3. Klassen (Auswahl)
| Prototyp (`vorschau/style.css`) | Plugin-Klasse |
|---|---|
| `.timeline` / `.timeline li` | `.dinkycal-event-list` / `.dinkycal-event` |
| `.timeline .d` | `.dinkycal-event-datebox` (mit `-day`, `-month`, `-year`) |
| `.timeline h3` | `.dinkycal-event-title` |
| `.timeline p` | `.dinkycal-event-date`, `.dinkycal-event-location`, `.dinkycal-event-performers` |
| `.timeline a.go` | `.dinkycal-event-details` |
| `.pill`, `.pill.red` | `.dinkycal-badge--club`, `.dinkycal-badge--cancelled` (`--soldout`, `--changed`, `--postponed`) |
| `.timeline li.cancelled` | `.dinkycal-event--cancelled` |
| `.chips`, `.chip-btn` | `.dinkycal-chips`, `.dinkycal-chip` (`aria-current="true"` = aktiv) |
| `.cell` | `.dinkycal-card` |
| `.nextbox` | `.dinkycal-next` |
| Detail: `.facts-dl`, `.aside-card`, `.alert` | `.dinkycal-facts`, `.dinkycal-event-actions`, `.dinkycal-alert` |

Weitere Klassen der Detailseite: `.dinkycal-tour` (Abschnitt „Weitere Termine dieser Tour“, Karten wie `.dinkycal-related`), `.dinkycal-map` (Klick-Karte: `.dinkycal-map-notice`, `.dinkycal-map-status`, `.dinkycal-map-canvas`; Button `[data-dinkycal-map-load]`).

Tags: jedes Tag ist eine verlinkte Pille (`<a>`, Ziel ist die Tag-Seite) `.dinkycal-badge.dinkycal-badge--tag.dinkycal-badge--tag-<slug>`; das Club-Tag trägt zusätzlich `.dinkycal-badge--club`. Listen zeigen höchstens drei (Club zuerst, dann alphabetisch), die Terminseite alle (`.dinkycal-tags`). `.dinkycal-event--club` bleibt als Modifier der Zeile für Club-Termine.

Modifier an `.dinkycal-event`: `--club`, `--cancelled`, `--soldout`, `--changed`, `--postponed`. Hinweise sind immer **sichtbarer Text** (nicht nur Farbe oder Durchstreichung); nutze beim Gestalten keine reine Deckkraft, um Kontrast ≥ 4,5 : 1 zu halten.

## 4. Hooks
| Hook | Art | Zweck |
|---|---|---|
| `dinkycal_enqueue_styles` | Filter | Plugin-Stile an/aus |
| `dinkycal_skin` | Filter | Skin wählen (`none`, `schallwende`) |
| `dinkycal_today` | Filter | „heute“ überschreiben (Tests, Vorschau), Format `Y-m-d` |
| `dinkycal_event_query_args` | Filter | `WP_Query`-Argumente der Listen |
| `dinkycal_event_item_html` | Filter | HTML eines Termins in der Liste |
| `dinkycal_template_path` | Filter | Template-Pfad |
| `dinkycal_notice_types` | Filter | Hinweisarten (Schlüssel => Standardtext) |
| `dinkycal_breadcrumb_items` | Filter | Brotkrumen; Hilfsfunktion `dinkycal_breadcrumb_items()` |
| `dinkycal_jsonld` | Filter | schema.org-Daten der Detailseite |
| `dinkycal_open_graph` | Filter | Open-Graph-Metadaten ein/aus |
| `dinkycal_ics_description` | Filter | Beschreibung im Kalender |
| `dinkycal_currency` | Filter | Währung des Eintrittsbetrags im JSON-LD (Standard `EUR`) |
| `dinkycal_cache_ttl` | Filter | Sekunden bis zur nächsten Änderung der Anzeige (Mitternacht) |
| `dinkycal_date_dependent_output` | Action | meldet datumsabhängige Ausgabe (Seiten-Cache) |
| `dinkycal_after_import` | Action | nach einem echten Import |

## 5. Blöcke und Shortcodes
Blöcke `dinkycal/events`, `dinkycal/next-event`, `dinkycal/event`, `dinkycal/event-single`; Shortcodes `[dinkycal_events]` (`scope`, `category`, `club`, `tag`, `limit`, `filter`, `search`, `pagination`, `month`, `details`, `image`, `performers`, `layout`), `[dinkycal_next_event]` und `[dinkycal_event id=…]` (`label`, `category`, `club`, `tag` (nur Liste und Nächster Termin), `performers`, `details`, `image`, `heading`).

## 6. Feeds
`/termine/feed.ics` (iCalendar), `/termine/feed/` und `/termine/feed/atom/` (RSS/Atom, kommende Termine nach Termindatum, Datum im Titel). Themes sollten den RSS-Link der Terminliste mit `<link rel="alternate">` anbieten, wenn sie das wünschen.

## 7. Brotkrumen und Seitenkopf
Das Plugin gibt keinen Seitenkopf aus. `dinkycal_breadcrumb_items()` liefert Startseite › Termine › Termin als Array; das Theme entscheidet, ob und wie es sie zeigt.

## 8. Datenschutz und Leistung
Keine externen Anfragen beim Seitenaufruf, keine Cookies, kein `localStorage`. Die Klick-Karte (Einstellung „Karte nach einem Klick“) lädt Leaflet vom eigenen Server (`assets/vendor/leaflet`) und fragt OpenStreetMap erst nach dem Klick. Seiten mit „Nächster Termin“ ändern sich um Mitternacht (Website-Zeitzone): Seiten-Caches sollten sie höchstens bis dahin halten; der Hook `dinkycal_date_dependent_output` meldet die Restzeit.
