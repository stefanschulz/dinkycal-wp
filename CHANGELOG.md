# Changelog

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
