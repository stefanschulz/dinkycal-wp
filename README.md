# DinkyCal WP

Lean event management for WordPress (GPL-3.0-or-later): events, venues, categories, list and detail pages, blocks and shortcodes, iCalendar feed, schema.org data – no external requests, no cookies, no bookings. The WordPress edition of DinkyCal (Joomla); data can be exchanged in the DinkyCal JSON/ZIP format. Built for the schallwende e. V. website.

**Status:** phases 1 and 2 implemented (milestones M0–M9, except the optional block-editor sidebar). Requires WordPress ≥ 7.0 and PHP ≥ 8.2. German (de_DE) translation included.

## Install
Download `dinkycal-wp-<version>.zip` (see `php build-package.php`, SHA-256 file alongside), upload it under *Plugins → Add New → Upload*, activate. Events appear under **Events**; the list is at `/termine/` and the calendar feed at `/termine/feed.ics`.

## Documentation
- Editors: [.doc/USER_GUIDE.md](.doc/USER_GUIDE.md) (German)
- Theme authors: [.doc/THEME_GUIDE.md](.doc/THEME_GUIDE.md) – markup contract, overrides, hooks, skin
- Developers: [.doc/DEVELOPER_GUIDE.md](.doc/DEVELOPER_GUIDE.md), [.doc/ARCHITECTURE.md](.doc/ARCHITECTURE.md)
- Plan and status: [.doc/PLAN.md](.doc/PLAN.md), [.doc/PROJECT_STATUS.md](.doc/PROJECT_STATUS.md), [CHANGELOG.md](CHANGELOG.md)

The plugin itself lives in [`dinkycal-wp/`](dinkycal-wp/); `php build-package.php` zips it for installation.

## Privacy
No requests to third parties when a page is viewed (no fonts, maps, analytics), no cookies. The "find the venue on a map" link opens OpenStreetMap only when clicked. A suggested paragraph for the privacy policy is offered in *Settings → Privacy*.
