#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""One-off converter: old schallwende "Termine" pages (schallwen.de/news/Termine<year>.html) -> DinkyCal exchange file.

Usage:
    python bin/convert-legacy-events.py OUTPUT.json Termine.html Termine2016.html ... [--report REPORT.csv]

Download the pages first (they are ISO-8859-1 encoded HTML tables), for example:
    curl -O https://schallwen.de/news/Termine.html
    curl -O https://schallwen.de/news/Termine2024.html

The result is a draft: check it (REPORT.csv lists everything the converter was unsure about), then import it under
Events > Import / Export. Importing never overwrites, and the same event on several pages (the current page repeats
dates of the year page) is only converted once. See .doc/USER_GUIDE.md.
"""
import csv
import html
import json
import re
import sys

DATE = re.compile(r'(\d{2})\.(\d{2})\.(\d{4})')
TIME = re.compile(r'(\d{1,2}):(\d{2})')
LABELS = {'ort': 'location', 'mit': 'performers', 'eintritt': 'price', 'info': 'info', 'anmeldung': 'register', 'tickets': 'tickets', 'karten': 'tickets'}


def text_of(fragment, keep_breaks=False):
    """Plain text of an HTML fragment (entities decoded, obfuscated e-mail addresses repaired)."""
    fragment = re.sub(r'<FONT>@</FONT>', '@', fragment, flags=re.I)
    fragment = re.sub(r'<BR\s*/?>', '\n' if keep_breaks else ' ', fragment, flags=re.I)
    fragment = re.sub(r'<[^>]+>', '', fragment)
    fragment = html.unescape(fragment).replace('\xa0', ' ')
    return re.sub(r'[ \t]+', ' ', fragment).strip()


def parse_time(value):
    match = TIME.search(value)
    if not match:
        return None
    hours, minutes = int(match.group(1)), int(match.group(2))
    if hours == 24:  # "bis 24:00 Uhr"
        return '23:59:00' if minutes == 0 else None
    if hours > 23 or minutes > 59:
        return None
    return '%02d:%02d:00' % (hours, minutes)


def parse_date_cell(cell, problems):
    """-> (date_from, date_to, time_from, time_to, cancelled, note)"""
    cancelled = bool(re.search(r'f(?:&auml;|ä)llt(?:&nbsp;|\s)aus', cell, re.I))
    text = text_of(re.sub(r'<FONT COLOR="#CC0000">.*?</FONT>', '', cell, flags=re.S | re.I), keep_breaks=True)
    lines = [line.strip() for line in text.split('\n') if line.strip()]
    dates = [f'{y}-{m}-{d}' for d, m, y in DATE.findall(lines[0] if lines else '')]
    if not dates:
        problems.append(('no date', cell))
        return None
    date_from, date_to = dates[0], dates[-1]
    time_from = time_to = None
    note = ''
    if len(lines) > 1:
        line = lines[1]
        times = TIME.findall(line)
        if ' und ' in line and len(times) == 2:
            time_from = parse_time(line)
            note = 'Beginn um %s:%s und %s:%s Uhr' % (times[0] + times[1])
        elif times:
            time_from = parse_time(line)
            if len(times) > 1:
                time_to = parse_time(line[line.index(' bis ') + 5:]) if ' bis ' in line else None
        else:
            problems.append(('unreadable time', line))
    return date_from, date_to, time_from, time_to, cancelled, note


def split_cells(page):
    """Yield (date cell HTML, body HTML) per event of a page."""
    parts = re.split(r'<TD ALIGN="CENTER" VALIGN="TOP"><FONT[^>]*>', page)[1:]
    for part in parts:
        head, _, body = part.partition('</FONT></TD><TD VALIGN="TOP">')
        yield head, body


def parse_body(body, problems):
    """-> dict with title, club, fields (label -> html), paragraphs"""
    title_match = re.search(r'<STRONG>(.*?)</STRONG>', body, re.S | re.I)
    if not title_match:
        problems.append(('no title', body[:80]))
        return None
    inner = title_match.group(1)
    club = 'schwv.png' in inner
    title = text_of(re.sub(r'<IMG[^>]*>', '', inner, flags=re.I))
    # "Kirchenkonzert - fällt aus!": the notice has its own field.
    title_cancelled = bool(re.search(r'\s*[-–]\s*fällt aus!?\s*$', title, re.I))
    title = re.sub(r'\s*[-–]\s*fällt aus!?\s*$', '', title, flags=re.I)
    fields = {}
    paragraphs = []
    for table in re.findall(r'<TABLE CELLPADDING="0".*?</TABLE>', body, re.S | re.I):
        cells = re.findall(r'<TD[^>]*>(.*?)</TD>', table, re.S | re.I)
        if not cells:
            continue
        label_match = re.search(r'<EM>(.*?)</EM>', cells[0], re.S | re.I)
        if label_match:
            label = text_of(label_match.group(1)).rstrip(':').strip().lower()
            if len(cells) > 1:
                fields.setdefault(label, []).append(cells[1])
            elif label.startswith('eintritt'):
                fields.setdefault('eintritt', []).append(text_of(label_match.group(1)))
            else:
                paragraphs.append(text_of(cells[0]))
        else:
            paragraph = text_of(cells[0], keep_breaks=True)
            if paragraph:
                paragraphs.append(paragraph)
    return {'title': title, 'club': club, 'fields': fields, 'paragraphs': paragraphs, 'title_cancelled': title_cancelled}


def links_of(fragment):
    found = []
    for href, label in re.findall(r'<A HREF="([^"]+)"[^>]*>(.*?)</A>', fragment, re.S | re.I):
        url = html.unescape(href).strip()
        if re.match(r'(?i)^https?://', url) or url.lower().startswith('mailto:'):
            found.append((text_of(label) or url, url))
    return found


def address_parts(place):
    """"Alte Molkerei, Werther Straße 16, 46395 Bocholt" -> ("Alte Molkerei", "Werther Straße 16, 46395 Bocholt")"""
    name, _, rest = place.partition(',')
    name, rest = name.strip(), rest.strip()
    if rest and re.search(r'\d', rest):
        return name, rest
    return place.strip(), ''


def convert(pages, problems):
    venues, venue_ids, events, seen = [], {}, [], set()
    for page_name, page in pages:
        for head, body in split_cells(page):
            date = parse_date_cell(head, problems)
            parsed = parse_body(body, problems)
            if not date or not parsed:
                continue
            date_from, date_to, time_from, time_to, cancelled, note = date
            fields = parsed['fields']
            place = text_of(fields['ort'][0]) if 'ort' in fields else ''
            name, address = address_parts(place) if place else ('', '')
            key = (parsed['title'].lower(), date_from, time_from or '', name.lower())
            if key in seen:
                continue
            seen.add(key)

            venue_id = None
            location = ''
            if name and address:
                vkey = (name.lower(), address.lower())
                if vkey not in venue_ids:
                    venue_ids[vkey] = len(venues) + 1
                    venues.append({'id': len(venues) + 1, 'title': name, 'alias': re.sub(r'[^a-z0-9]+', '-', name.lower()).strip('-'), 'address': address, 'description': '', 'published': 1, 'ordering': len(venues) + 1, 'created': None, 'modified': None})
                venue_id = venue_ids[vkey]
            elif name:
                location = place

            links = []
            for fragment in fields.get('info', []):
                links.extend(links_of(fragment))

            ticket = None
            for label in ('anmeldung', 'tickets'):
                for fragment in fields.get(label, []):
                    found = links_of(fragment)
                    if found:
                        ticket = {'label': 'Anmeldung' if label == 'anmeldung' else 'Tickets', 'url': found[0][1]}
                    else:
                        mail = re.search(r'[\w.+-]+@[\w-]+(?:\.[\w-]+)+', text_of(fragment))
                        if mail:
                            ticket = {'label': 'Anmeldung', 'url': 'mailto:' + mail.group(0)}
                        else:
                            # Only a phone number or similar: it stays readable in the description.
                            parsed['paragraphs'].append('Anmeldung: %s' % text_of(fragment))
                            problems.append(('registration without a link, kept in the description', '%s: %s' % (parsed['title'], text_of(fragment))))
            for fragment in fields.get('info', []):
                mail = re.search(r'[\w.+-]+@[\w-]+(?:\.[\w-]+)+', text_of(fragment))
                if mail and not any(url.endswith(mail.group(0)) for _, url in links):
                    links.append(('E-Mail', 'mailto:' + mail.group(0)))
            links = [(label, url) for label, url in links if not url.lower().startswith('mailto:') or ticket is None or url != ticket['url']]

            paragraphs = list(parsed['paragraphs'])
            if note:
                paragraphs.append(note + '.')
            for label, fragments in fields.items():
                if label not in LABELS and label != 'eintritt':
                    for fragment in fragments:
                        paragraphs.append('%s: %s' % (label.capitalize(), text_of(fragment)))
                        problems.append(('unknown label kept in the description', '%s: %s' % (parsed['title'], label)))
            description = ''.join('<p>%s</p>' % html.escape(p).replace('\n', '<br>') for p in paragraphs)

            # An event has one link: the registration or ticket page, otherwise the first web address. Performers,
            # admission and further addresses stay readable in the description.
            found = ([(ticket['label'], ticket['url'])] if ticket else []) + links
            main_link = next((link for link in found if link[1].lower().startswith(('http://', 'https://'))), None)
            facts = []
            if fields.get('mit'):
                facts.append('<p>Mit: %s</p>' % html.escape('; '.join(text_of(f) for f in fields['mit'])))
            if 'eintritt' in fields:
                facts.append('<p>Eintritt: %s</p>' % html.escape('; '.join(text_of(f) for f in fields['eintritt'])))
            others = ['<p>%s: <a href="%s">%s</a></p>' % (html.escape(label or 'Link'), html.escape(url), html.escape(re.sub(r'^mailto:', '', url)))
                      for label, url in found if main_link is None or url != main_link[1]]
            description = ''.join(facts) + description + ''.join(others)

            events.append({
                'id': len(events) + 1, 'title': parsed['title'], 'alias': '', 'category_id': None, 'venue_id': venue_id,
                'date_from': date_from, 'date_to': date_to, 'time_from': time_from, 'time_to': time_to,
                'description': description, 'image': '', 'location': location, 'address': '',
                'link': main_link[1] if main_link else '', 'notice': 'cancelled' if cancelled or parsed['title_cancelled'] else '', 'notice_text': '',
                'tour': '', 'published': 1, 'ordering': 0, 'created': None, 'modified': None,
                'ext': {'links': [{'label': main_link[0], 'url': main_link[1]}] if main_link else [], 'club_event': parsed['club']},
                '_source': page_name,
            })
    return venues, events


def main(argv):
    if len(argv) < 3 or argv[1] in ('-h', '--help'):
        print(__doc__)
        return 1
    report_path = None
    args = argv[1:]
    if '--report' in args:
        index = args.index('--report')
        report_path = args[index + 1]
        del args[index:index + 2]
    output, inputs = args[0], args[1:]

    problems = []
    pages = []
    for path in inputs:
        with open(path, encoding='iso-8859-1', newline='') as handle:
            pages.append((path, handle.read()))

    venues, events = convert(pages, problems)
    events.sort(key=lambda e: (e['date_from'], e['time_from'] or '', e['title']))
    for number, event in enumerate(events, 1):
        event['id'] = number
    sources = {e['id']: e.pop('_source') for e in events}

    document = {
        'format': 'dinkycal-export', 'format_version': 1, 'component_version': 'legacy-converter',
        'exported_at': '2026-01-01T00:00:00Z', 'categories': [], 'venues': venues, 'events': events,
    }
    with open(output, 'w', encoding='utf-8', newline='\n') as handle:
        json.dump(document, handle, ensure_ascii=False, indent=2)

    if report_path:
        with open(report_path, 'w', encoding='utf-8-sig', newline='') as handle:
            writer = csv.writer(handle, delimiter=';')
            writer.writerow(['problem', 'detail'])
            for problem, detail in problems:
                writer.writerow([problem, detail[:200].replace('\n', ' ')])

    free = sum(1 for e in events if not e['venue_id'])
    print('%d events, %d venues, %d events without a venue address, %d cancelled, %d club events, %d things to check%s' % (
        len(events), len(venues), free, sum(1 for e in events if e['notice']), sum(1 for e in events if e['ext']['club_event']),
        len(problems), ' (see ' + report_path + ')' if report_path else ''))
    _ = sources
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
