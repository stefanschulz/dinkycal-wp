# DinkyCal WP

Event calendars on a WordPress site tend to bring more than the job needs: a booking suite, tracking scripts, map and font services that load for every visitor, when all you want is a tidy list of dates and venues. DinkyCal WP is a slim plugin to manage and show events, with categories, free-form tags, reusable venues, tours that group the same show across several dates, a detail page per event, blocks and shortcodes, an iCalendar feed to subscribe to, schema.org data for search engines, and German and English included. Nothing is requested from third parties unless a visitor clicks for a map, and no cookies are set. Data moves in and out in the same format as DinkyCal for Joomla, so a calendar can travel between both and back without losing its venues, tours or images.

GPL-3.0-or-later. Built for the schallwende e. V. website. Requires WordPress 7.0 or newer and PHP 8.2 or newer.

## Features

- Manage events with start and end dates, optional times, categories, any number of tags, a featured image, a description, one link, and flag them with a notice badge (cancelled, sold out, programme change, postponed).
- Keep a shared pool of venues with an address: entered once, reused often; spot duplicates and unused venues, and merge them without losing a single event. The event page links the venue to OpenStreetMap and can show a map picture stored on your own site.
- Group the same show on several dates into a tour: every date keeps its own venue and description, and each date's page lists the other upcoming dates of the tour.
- Show the calendar your way: an event list with upcoming or past entries, category, tag and club filters, search, date range, month grouping, paging, and a list or card layout; place events anywhere with blocks (event list, next event, single event) or shortcodes.
- Get readable URLs from WordPress permalinks, with the date added to the address when two events share a title, an iCalendar feed to subscribe to, an add-to-calendar link on every event, an RSS/Atom feed, and schema.org data for search engines.
- Work comfortably as an editor: duplicate an event as a draft, change many events at once (category, venue, tour, tags), a handbook inside the admin, and a German translation included.
- Keep visitors' data to themselves: no cookies, and nothing is requested from third parties until a visitor follows a map link.
- Move data in and out: export to JSON or a ZIP with the images, to iCalendar for other calendar apps, and import it again, with a dry run first, also from WP-CLI.
- The format is shared with the Joomla sister extension DinkyCal J!, tags and tours included, so a calendar can move between the two systems.

## Install
Download `dinkycal-wp-<version>.zip` (see `php build-package.php`, SHA-256 file alongside), upload it under *Plugins → Add New → Upload*, activate. Events appear under **Events**; the list is at `/termine/` (the address can be changed in the settings), the calendar feed at `/termine/feed.ics`.

## Documentation
- Editors: [.doc/USER_GUIDE.md](.doc/USER_GUIDE.md) (German) and [.doc/USER_GUIDE.en.md](.doc/USER_GUIDE.en.md) (English); shown under *Events → Handbook* in the language of the user
- Theme authors: [.doc/THEME_GUIDE.md](.doc/THEME_GUIDE.md) – markup contract, overrides, hooks, skin
- Exchange format: [.doc/AUSTAUSCHFORMAT.md](.doc/AUSTAUSCHFORMAT.md)
- Developers: [.doc/DEVELOPER_GUIDE.md](.doc/DEVELOPER_GUIDE.md), [.doc/ARCHITECTURE.md](.doc/ARCHITECTURE.md)
- Plan and status: [.doc/PLAN.md](.doc/PLAN.md), [.doc/PROJECT_STATUS.md](.doc/PROJECT_STATUS.md), [CHANGELOG.md](CHANGELOG.md)

The plugin itself lives in [`dinkycal-wp/`](dinkycal-wp/); `php build-package.php` zips it for installation.

## Privacy
No requests to third parties when a page is viewed (no fonts, maps, analytics), no cookies. The "find the venue on a map" link opens OpenStreetMap only when clicked; the stored map picture is a file of your own site. In the admin, the venue form contacts OpenStreetMap only when an editor presses a map button. In the admin, WordPress’ update check reads a version file from www.the-loom.de; nothing about the site is sent with it. A suggested paragraph for the privacy policy is offered in *Settings → Privacy*.
