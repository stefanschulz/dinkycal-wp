# Changelog

## 1.1.0 – 2026-12-27

Events and venues have simpler forms: performers, admission and the ticket button are gone, and events keep one link. Venues can have a stored map picture, and the handbook now also comes in English.

### Added
- The handbook is also available in English and follows the language of the user.
- Venues keep position and map picture from imports and export them again.
- Venue form: find the address, set the marker and take the map picture.
- The event page shows the stored map picture and links to the stored position.

### Changed
- Events and venues use the classic edit screen instead of blocks: event fields in tabs (details, venue, tour), category and notice in the sidebar.
- The venue field opens a list to browse and narrows it while typing; free text is only shown without a venue.
- Deleting a category now warns how many published events are left without one.
- The REST API refuses to publish an event without date or category.

### Removed
- The "Excerpt" box of events; previews and search use the description.
- Performers, admission, admission amount and the main button; an event has one link. Values stored before are no longer shown.
- The map that loaded after a click; the setting now offers picture and link, or link only. Sites that saved their settings before show the link only: choose "Map picture and link" to show pictures.

### Fixed
- Events with the same date, time and title keep a fixed order across pages.
- The tag on a past event led to a list that did not contain the event.

## 1.0.1 – 2026-12-24

Updates for DinkyCal WP now appear in WordPress under Plugins and can be installed there.

### Added
- Update check against the-loom.de; nothing about your site is sent with the request.

## 1.0.0 – 2026-12-24

The first stable release: manage events and venues and show them as lists, detail pages and calendar feeds, without cookies or third-party requests until you ask for a map. Import and export use the format of DinkyCal for Joomla.

### Added
- Events with dates, times, categories, tags, image, links and notice badges; shared venues with duplicate check and merge.
- Tours that group the same show across several dates.
- Event list and detail pages, blocks and shortcodes.
- Filter the list by tag; tag labels link to the tag's page; category and tag pages show the event list.
- Publishing requires a date and a category; the editor says why an event stayed a draft.
- iCalendar and RSS/Atom feeds, add-to-calendar links, schema.org data.
- Import and export as JSON, ZIP with images or iCalendar, with dry run, also via WP-CLI.
- German translation and a handbook for editors.

## 0.11.2 – unreleased (image paths as agreed with DinkyCal J!)

- Exported images are written as `images/uploads/<path in the uploads folder>` (in the ZIP below `media/`), so they stay apart from DinkyCal J!'s own images. The import removes the prefix again; DinkyCal style paths (`images/events/a.jpg`) and older WordPress exports (`images/2026/10/a.jpg`) import as before.

## 0.11.1 – unreleased (alignment with DinkyCal J! 1.7.1)

- Tour keys follow the shared exchange format: 1 to 32 letters and digits, case kept (before, only 16 hexadecimal characters were accepted, so other keys were dropped on import).
- The export header carries the optional `generator` (`dinkycal-wp`); the import reports `tag_ids` that point to no tag of the file.
- `.doc/AUSTAUSCHFORMAT.md` now follows the Joomla document `export-format.md` and lists the open points (image paths, slugs of tours, HTML filtering, club).

## 0.11.0 – unreleased (tags instead of the club flag)

- Events can carry any number of **tags** (taxonomy `dinkycal_tag`, standard tag box in the editor, management under Events > Tags). They appear as pills (three at most in lists, all on the detail page). Shortcodes and blocks filter with `tag="open-air"`.
- "Club" is now an ordinary tag. Which tag stands for club events (filter chip, organizer in the structured data, club category of exported files) is set under Settings > Club tag (default `verein`). The old "Club event" checkbox and the setting "Label for club events" are gone; existing club events get the tag automatically on update.
- The exchange file gets an optional section `tags` and a list `tag_ids` per event (format version stays 1, older readers ignore it, older files import as before); see `.doc/AUSTAUSCHFORMAT.md`.
- Event list: the "Club events only" list also offers "Non-club events only"; bulk "Add/Remove the club tag"; the Tags column replaces the Club column.
- Duplicating an event copies its tags.
- Tags: like categories, the list shows only an "Add New Tag" button and the form opens on a page of its own.

## 0.10.0 – unreleased (M9: phase 2)

- Tours: pick or start a tour in the event form (with the other dates listed), filter the event list by tour, bulk "Put into a tour…", and a "More dates of this tour" section on the detail page.
- Venues: filter "Check venues" (without events, possible duplicates) and bulk action "Merge venues…" with a confirmation page; the events move to the venue that stays, the others are deleted, the message names them.
- Bulk actions "Set category…", "Set venue…", "Remove venue…", "Put into a tour…" and "Remove from tour…" with a confirmation page that names the number of events.
- RSS/Atom feed of the event list (`/termine/feed/`, `/termine/feed/atom/`) ordered by event date, with the date in the title. Optional redirects of the old website addresses (`/news/Termine.html`, `/news/Termine<year>.html`, `/atom/Termine.xml`).
- Map after a click (Settings > Map): privacy notice and "Show map" button; Leaflet is shipped with the plugin, OpenStreetMap is contacted only after the click.
- Optional numeric admission amount; with it the structured data contain an `offers` entry (currency filter `dinkycal_currency`).
- Editors' handbook under Events > Handbook.
- Event list: the filter row keeps a vertical gap to the bulk actions and between its lines, and the date range ("From … to …") never breaks apart when the row wraps. "Club events only" is now a list ("All events", "Club events only", "Non-club events only") instead of a checkbox.
- Categories: the list shows only an "Add New Category" button; the form opens on a page of its own (like events and venues) and returns to the list after saving.
- `bin/convert-legacy-events.py`: converts the old schallwende "Termine" pages (2016–2026) into an import file (checked with all pages: 489 events, 171 venues).

## 0.9.0 – unreleased (M8: skin, privacy, translation, documentation)

- Optional skin "Schallwende" (Settings > Design > Appearance, filter `dinkycal_skin`): look of the club website for list, cards, hero card and detail page, light and dark. Colours come from the theme variables (`--panel`, `--line`, `--text`, `--cyan-l`, `--yellow`, ...) with fallbacks; dark fallbacks apply with `data-theme="dark"`. Loaded after the basic styles; no fonts or images.
- Long unbreakable titles no longer widen the page on small screens.
- Suggested text for the privacy policy in *Settings > Privacy* (no third-party requests, no cookies, iCal subscription in the server log).
- Complete German translation (de_DE: .po, .mo and JSON files for the block editor) and a `.pot` template; helper `bin/de_DE_translations.py`.
- Documentation: editor handbook `.doc/USER_GUIDE.md`, theme guide `.doc/THEME_GUIDE.md`, new README.

## 0.8.0 – unreleased (M7: import/export, settings, WP-CLI)

- Admin page "Import / Export": export as JSON, ZIP (with images) or iCalendar, as a download or saved in the protected transfer folder; import of JSON/ZIP with analysis first ("nothing is written"), then "Import now"; CSV report; file list with download and delete.
- Exchange format `dinkycal-export` v1 with `ext` fields; compatibility mode (default) maps postponed → changed, first link → `link`, club event → category, so DinkyCal (Joomla) can import the file. DinkyCal exports can be imported as well.
- Import only adds, never overwrites; importing the same file again creates nothing. Venues without an address or with placeholder text become free-text locations. Images are restored with checksum check; non-images, SVG and unsafe paths are refused.
- Transfer folder `uploads/dinkycal-transfer` (protected) or any folder set with the constant `DINKYCAL_TRANSFER_DIR`.
- Settings page (events per page, list and feed addresses, map mode, …); saving flushes the rewrite rules and warns when a page already uses the chosen address.
- WP-CLI: `wp dinkycal export`, `import` (`--dry-run`), `seed` (sample data of schallwende), `check-venues`.

## 0.7.0 – unreleased (M6: next event and single-event card)

- Block `dinkycal/next-event` and shortcode `[dinkycal_next_event]`: a hero card with the next upcoming event that is not cancelled (an event that is running today counts), with date box, venue, time, shortened performers and a "Details" button. Options: label, category, club events only, performers, button, heading level. Without an event nothing is rendered, not even a wrapper element.
- Block `dinkycal/event` and shortcode `[dinkycal_event id="12"]`: one chosen event as a compact card (searchable event picker in the editor). Draft, private, protected, trashed or deleted events render nothing.
- Cache hints for date-dependent output: filter `dinkycal_cache_ttl` (seconds until midnight of the site time zone, at least a minute) and action `dinkycal_date_dependent_output`, fired when the next-event card is rendered. The plugin keeps no transients of its own.
- Card template accepts a heading level (`<h2>`–`<h5>`) when used as a standalone block.

## 0.6.0 – unreleased (M5: calendar feed and structured data)

- Subscribable iCalendar feed `/termine/feed.ics` (also `?dinkycal_feed=ics`): published events only (cancelled ones with `STATUS:CANCELLED`), default range = events of the last twelve months plus all upcoming ones; parameters `kategorie`, `verein`, `scope=upcoming|past|all`, `limit`. `ETag`, `Last-Modified`, `304 Not Modified`, `Cache-Control: public, max-age=900`; `X-Robots-Tag: noindex`.
- iCalendar rules ported from DinkyCal: floating times, all-day and multi-day events, events past midnight, RFC 5545 escaping, UTF-8 safe line folding, stable `UID` (`dinkycal-<id>@<host>`).
- Single file `/termine/<slug>/ics/` (also `?format=ics`) and an "Add to calendar" link on the detail page that works without JavaScript; the link also carries `data-dinkycal-ics`, `data-uid`, `data-start`, `data-end`, `data-title`, `data-loc` for themes. Unpublished or protected events answer 404.
- "Subscribe to the calendar (iCal)" link on the archive.
- schema.org `MusicEvent` as JSON-LD on detail pages (empty keys left out, `EventCancelled`/`EventPostponed`, one `PerformingGroup` with the whole performers text, `organizer` for club events, no `offers` for free-text prices; filter `dinkycal_jsonld`).
- Optional Open Graph and description metadata on detail pages; switches itself off when Yoast SEO, Rank Math, The SEO Framework or All in One SEO is active; filter `dinkycal_open_graph`.
- Text for machine-readable output (titles, venues, categories) is HTML-decoded: no `&amp;` in calendars or structured data.

## 0.5.0 – unreleased (M4: event detail page)

- Detail page `/termine/<slug>/`: title, lead line (date · venue), visible notice for cancelled / sold-out / changed / postponed events (`role="alert"` or `status`), image with caption, facts list (date, time, venue, performers, admission, info links – only filled rows), description, plain OpenStreetMap search link (nothing is loaded from OSM; `map_mode` = off hides it), main button (ticket / registration), link back to all events and up to three further upcoming events as cards.
- Templates for block themes (registered block template `single-dinkycal_event` with the new block `dinkycal/event-single`) and classic themes (plugin template as fallback); overridable as `<theme>/dinkycal/event-single.php`.
- Links are validated again at output time (http/https, mailto only for the main button).
- `dinkycal_breadcrumb_items()` for themes (Home > Events > event), filter `dinkycal_breadcrumb_items`.
- Slugs: an event with the title of an existing one gets `<slug>-<date>` instead of `<slug>-2` (also when the date is saved after the post, as in the block editor); the words `kategorie`, `feed`, `feed-ics`, `ics`, `page` are reserved.

## 0.4.0 – unreleased (M3: public event list)

- Event archive `/termine/` (block theme: registered block template `archive-dinkycal_event`; classic themes: plugin template as fallback) and event category archives.
- Lists: upcoming (`date_to >= today`, ascending by date and start time) and archive (descending); URL parameters `ansicht`, `kategorie`, `verein`, `q`, `von`, `bis`, `seite` (invalid values are ignored); filter chips as real links with `aria-current`; search/filter form that works without JavaScript; month grouping; pagination that keeps all filters; friendly empty text.
- Markup contract with `dinkycal-*` classes (list and card layout), badges with text, one link per event, optional "Info" link; theme overrides via `<theme>/dinkycal/*.php`; `dinkycal_event_item_html` and `dinkycal_template_path` filters.
- Shortcode `[dinkycal_events]` and block `dinkycal/events` (server-side rendered, no JS build).
- Neutral base stylesheet (< 3 KB), loaded only when a list is rendered; `dinkycal_enqueue_styles` switches it off. `noindex` for search and date-range results.
- Search (admin and public) now also covers the performers field.

## 0.3.0 – unreleased (M2: venues)

- Venue address (`_dinkycal_address`), "Venue details" metabox, duplicate warning (same name without case/country code like "(NL)", or same address; never blocks saving).
- Searchable venue select in the event form (name or start of the address; in the browser up to 300 venues, via AJAX beyond), "Use as venue" creates a venue from the free text or reuses an existing one with the same name and address.
- Venue list: name, address, number of events (linked to the filtered event list), status; sorted by name.
- No silent orphans: a venue in use cannot be trashed directly; "Trash…" shows what happens and converts name and address to free text in the events. Permanent deletion does the same.
- Notices from background saves in the block editor are shown as snackbars on the venue screen.

## 0.2.0 – unreleased (M1: event editing)

- Event fields (date/time, venue or free text, performers, admission, ticket button, up to 8 info links, club flag, notice badge, category) with server-side validation and the "Event details" metabox.
- Publish protection: the WordPress publish date never schedules an event; events without a start date cannot be published (metabox, bulk edit, quick edit).
- Admin list: Upcoming/Archive/All/Drafts/Trash views with counts, filters (category, venue, club, notice, date range), search (title, description, venue, free-text location, `id:12`), sortable date column, notice badge next to the title, bulk actions (publish, draft, club on/off), "Duplicate" as draft.
- Help tabs and dismissible welcome hint; notices that survive redirects.
- Block editor: meta box panel opens by default with a sensible height.
- Tests: uninstall behaviour, validation rules, queries and list, saving paths, editor tasks in the real block editor.

## 0.1.0 – unreleased (M0: scaffold)

- Plugin skeleton: header (GPL-3.0-or-later, WP ≥ 7.0, PHP ≥ 8.2), PSR-4 autoloader, activation/deactivation/uninstall.
- Post types `dinkycal_event` and `dinkycal_venue`, taxonomy `dinkycal_category` with default terms `konzerte` and `verein`.
- Custom capabilities for events, venues and categories; granted to Administrator and Editor.
- Settings defaults (`dinkycal_settings`), `Time::today()` with `dinkycal_today` filter.
- Tooling: phpcs, PHPStan 6, PHPUnit (unit + integration), Playwright, Docker dev stack, GitHub Actions CI, release ZIP build.
