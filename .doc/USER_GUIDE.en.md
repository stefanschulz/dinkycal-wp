# DinkyCal WP – Editors' handbook

This handbook is for the people who maintain events.

## 1. The most important tasks

### Add an event
1. Choose **Events → Add New Event** in the menu.
2. Enter the title.
3. On the **Details** tab, enter at least the **date**, and choose a **category** on the right. Description, time, venue (**Venue** tab) and link are optional.
4. Click **Publish** – the event is online right away.

Important: the publication date in the sidebar is **not** the date of the event. An event without a date or without a category is only saved as a draft. Older events that were already published without a category stay online; a message reminds you when you save them.

Example "Summer party": title *Summer party*, date from *18 July 2027*, start *15:00*, end *20:00*, venue *Gasthaus Goeke* (tab *Venue*, click into the field and choose it) – publish.

### Move or change an event
Open the event, change the date on the **Details** tab and click **Update**. The list is up to date immediately.

If visitors should see a notice, choose "Postponed", "Programme change" or "Sold out" in the **Notice** box on the right and add your own text if you like.

### Cancel an event
Choose **Cancelled** in the **Notice** box on the right. The event stays visible, is struck through and marked as cancelled; calendar subscriptions show it as cancelled. (If cancelled events should not appear in lists, switch that off under **Events → Settings → Display**, "Cancelled events in lists".)

### Copy an event
Point at the event in the event list and choose **Duplicate**. The copy is a **draft** – adjust the date and publish it. Handy for "the same as last year".

### Add a link
On the **Details** tab under **Link**, enter the address (`https://…`), with a label if you like, for example "Tickets". An event has one link; it appears on the event page and in the calendar entry.

### Set tags (for example "Club")
Besides the category (exactly one: concert, party, fair …), an event can carry any number of **tags**: extra properties such as "Club", "Open air" or "Family". Enter them in the **Tags** box on the right of the event (type, then **Add**; separate several with commas). The website shows tags as pills (at most three in lists, all on the event page; "Club" comes first). Clicking a pill shows all events with that tag; the event list can also be filtered by **Tag**. Manage tags under **Events → Tags**.

The setting **Club tag** defines which tag stands for **club events** (default: "Club" with the address `verein`). It controls the filter "Club events" of the event list on the website, the organizer in the data for search engines, and the mapping on export and import.

## 2. Venues
Venues are created once (**Events → Venues**) and reused for many events. In an event (tab **Venue**), clicking into the **Venue** field lists all venues to browse; typing narrows the list. The free-text fields only appear while no venue is chosen. If a venue is missing, you can create it from within the event ("Use as venue"). A venue that is still in use is not removed silently: you decide whether its name and address stay in the events as free text.

For a one-off place, the **free text** (name and address) is enough.

### Map picture and note
Enter the address of the venue, click **Find address** (or **Choose on map**), move the marker by clicking into the map if needed, adjust the section shown and click **Use as map picture**. Then save the venue. Only these buttons contact OpenStreetMap. To remove the map, tick **Remove position and map picture** and save.

A venue that comes from an import brings its position and map picture along; the link then points exactly to that spot. If the address of the venue changes, both are discarded.

The **internal note** below is for editors only; it is never shown on the website.

### Tidy up venues
In the venue list, the column **Events** shows how often a venue is used. The selection **Check venues** shows only venues **without events** or **possible duplicates** (same name – upper/lower case and country codes such as "(NL)" do not count – or same address; duplicates are listed next to each other). To merge, tick the venues and choose **Merge venues…**. The confirmation page preselects the venue with the most events; the events of the others move to it, and the other venues are **deleted permanently**. The message afterwards names the deleted venues and their addresses.

### Change several events at once
Tick events in the event list and choose under **Bulk actions**:
- **Publish**, **Set to draft**, **Add the club tag** / **Remove the club tag** take effect immediately.
- **Set category…**, **Set venue…**, **Remove venue…**, **Put into a tour…**, **Remove from tour…** lead to a confirmation page first. It shows **how many events** will be changed; only "Change events" does it. When a venue is removed, name and address stay in the event as free text.

### Tours
A **tour** is the same programme on several dates, for example in different cities. In an event, choose "Start a new tour with this event" or an existing tour on the **Tour** tab; the other dates of the tour are listed there. The event page shows "More dates of this tour" (upcoming, not cancelled ones only). The **Tour** filter of the event list shows one tour. To put several events into a tour at once, use the bulk action "Put into a tour…". **Duplicate** keeps the tour – handy for the next date.

## 3. Show events on the website
- **Event list:** automatically at `/termine/` (the address can be changed in the settings). Add a menu item under **Appearance → Menus** → *Custom Links* with the address of the list (the plugin does not change menus).
- **Block "Events"** can be inserted into any page (options in the sidebar: number, category, list or cards …).
- **Block "Next event"** (for example on the home page): shows the next event that is not cancelled; if there is none, the place stays empty.
- **Block "Single event"**: one chosen event as a card.
- **Filter by tag:** visitors use the **Tag** field of the event list or click a pill (address `/termine/tag/open-air/`). On your own pages: the block setting "Tag (address)" or the shortcode `[dinkycal_events tag="open-air"]` (also for "Next event"); `club="1"` is short for the club tag.
- **Shortcodes** for pages without the block editor: `[dinkycal_events limit="6" category="konzerte"]`, `[dinkycal_next_event label="Next concert"]`, `[dinkycal_event id="12"]`.
- **Calendar subscription:** `/termine/feed.ics` – this address can be subscribed to in Outlook, Apple Calendar or Google Calendar.
- **News feed (RSS/Atom):** `/termine/feed/` or `/termine/feed/atom/` – upcoming events, earliest first, with the date in the title.
- **Map:** the event page links to the venue on OpenStreetMap. If the venue has a stored **map picture**, it is shown above the link with "© OpenStreetMap"; the picture is a file on your own website. Under *Events → Settings → Map* you can choose link only or no map.

## 4. Settings
**Events → Settings** (administrators only):
- **Display:** default list (upcoming or past events), events per page, grouping by month, search field, cancelled events in lists.
- **Addresses:** address of the event list and name of the calendar feed (valid as soon as you save; a warning appears if a page already uses that address), **Redirect old addresses** (sends `/news/Termine.html`, `/news/Termine2024.html` and `/atom/Termine.xml` of the old website to the new pages).
- **Appearance:** "Schallwende" gives the event list the look of the club website.
- **Map:** address search (empty = switched off) and what the event page shows: map picture and link, link only, or no map.
- **Labels:** **Club tag** and club category (for imports).
- **Data:** whether uninstalling deletes all data.

## 5. Backup and moving: Import / Export
**Events → Import / Export** (administrators only).
- **Export:** JSON (without pictures), ZIP (with featured images) or iCalendar. The format is the one of DinkyCal for Joomla.
- **Import:** choose a file, click **Upload and analyse** and read the report (nothing is written yet), then **Import now**. An import only adds and never overwrites; importing the same file twice creates nothing twice. The report is available as CSV.
- Files in the server folder are listed and can be deleted there.

**Old events of the club (2016–2025)** still exist as HTML pages on the old website. The one-off tool `bin/convert-legacy-events.py` turns them into an exchange file:

```bash
curl -O https://schallwen.de/news/Termine.html -O https://schallwen.de/news/Termine2024.html
python bin/convert-legacy-events.py old-events.json Termine.html Termine2024.html --report check.csv
```

Then read `check.csv`, check the file if necessary and import it under *Import / Export* (analyse first). Places with an address become venues, the others free text; performers and admission are written into the description, the registration or ticket link becomes the link of the event, further addresses are listed in the description; "fällt aus!" becomes the notice "Cancelled", the club logo in front of the title marks a club event. An event that appears on several pages is taken only once, existing events stay untouched.

On the command line (WP-CLI): `wp dinkycal export file.json`, `wp dinkycal import file.zip --dry-run`, `wp dinkycal check-venues`.

## 6. Privacy
The plugin loads nothing from other servers for visitors (no fonts, maps or statistics) and sets no cookies. The map link opens OpenStreetMap only when clicked. Under **Settings → Privacy**, WordPress suggests a text for your privacy policy. Names of artists in texts are editorial content – for private persons, please clarify consent or legitimate interest.

## 7. When something does not work
| What you see | Cause / solution |
|---|---|
| "Please enter a date" – the event is a draft | Enter the date on the *Details* tab, then publish |
| "Please choose a category" – the event is a draft | Choose a category in the *Category* box on the right, then publish |
| An event is missing from the list | Date in the past (see *Archive*), draft or trash |
| A venue exists twice | A warning appears when it is created; check under *Venues* |
| `/termine/` shows "Page not found" | Save the settings, or *Settings → Permalinks → Save* |
| An import stops | Read the report (CSV); put files above the upload limit into the transfer folder by FTP |
