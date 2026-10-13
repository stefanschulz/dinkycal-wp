import { expect, test } from '@playwright/test';
import { apiGet, cleanupEvents, wp } from './helpers/events';

// M5 acceptance: iCalendar feed, single ICS, "Add to calendar" and structured data on a real site.
// Needs pretty permalinks (see .docker/README.md).
test.describe.configure({ mode: 'serial' });

test.beforeAll(() => {
    cleanupEvents();
    wp('eval-file /repo/tests/e2e/seed-frontend.php');
    wp('post create --post_type=dinkycal_event --post_status=draft --post_title="E2E Secret Draft" --porcelain');
});

test.afterAll(() => {
    cleanupEvents();
});

function unfold(body: string): string {
    return body.replace(/\r\n /g, '');
}

test('the feed is a valid, subscribable iCalendar file', async ({ request }) => {
    const response = await apiGet(request, '/termine/feed.ics');

    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toBe('text/calendar; charset=utf-8');
    expect(response.headers()['cache-control']).toBe('public, max-age=900');
    expect(response.headers()['etag']).toMatch(/^"[0-9a-f]{32}"$/);
    expect(response.headers()['last-modified']).toMatch(/GMT$/);

    const body = await response.text();

    expect(body.startsWith('BEGIN:VCALENDAR\r\n')).toBe(true);
    expect(body.endsWith('END:VCALENDAR\r\n')).toBe(true);
    expect(body).toContain('PRODID:-//dinkycal-wp//');
    expect(body).toContain('REFRESH-INTERVAL;VALUE=DURATION:PT6H');
    expect((body.match(/BEGIN:VEVENT/g) ?? []).length).toBe((body.match(/END:VEVENT/g) ?? []).length);
    expect(body).not.toMatch(/(?<!\r)\n/); // CRLF only

    for (const line of body.split('\r\n')) {
        expect(Buffer.byteLength(line, 'utf8')).toBeLessThanOrEqual(75);
    }

    const text = unfold(body);
    expect(text).toContain('SUMMARY:E2E Konzert A');
    expect(text).toContain('SUMMARY:E2E Archiv Alt'); // recent past events stay in the feed
    expect(text).toMatch(/UID:dinkycal-\d+@dinkycal-wp\.localhost/);
    expect(text).not.toContain('&amp;');
    expect(text).not.toContain('E2E Secret Draft');

    // The cancelled event is in the feed, marked as cancelled.
    const cancelled = text.split('BEGIN:VEVENT').find((event) => event.includes('SUMMARY:E2E Abgesagt')) ?? '';
    expect(cancelled).toContain('STATUS:CANCELLED');

    // Floating time: a timed event has DTSTART without zone or Z.
    expect(text).toMatch(/DTSTART:\d{8}T200000\r\n/);
    // All-day events use VALUE=DATE.
    expect(text).toMatch(/DTSTART;VALUE=DATE:\d{8}/);
});

test('calendar apps can poll cheaply: ETag and If-Modified-Since give 304', async ({ request }) => {
    const first = await apiGet(request, '/termine/feed.ics');
    const etag = first.headers()['etag'];
    const lastModified = first.headers()['last-modified'];

    const byEtag = await apiGet(request, '/termine/feed.ics', { 'If-None-Match': etag });
    expect(byEtag.status()).toBe(304);
    expect(await byEtag.text()).toBe('');

    const bySince = await apiGet(request, '/termine/feed.ics', { 'If-Modified-Since': lastModified });
    expect(bySince.status()).toBe(304);

    const changed = await apiGet(request, '/termine/feed.ics', { 'If-None-Match': '"something-else"' });
    expect(changed.status()).toBe(200);
});

test('feed parameters: club events only, upcoming only, limit', async ({ request }) => {
    const club = unfold(await (await apiGet(request, '/termine/feed.ics?verein=1')).text());
    expect(club).toContain('SUMMARY:E2E Vereinstreff');
    expect(club).not.toContain('SUMMARY:E2E Konzert A');

    const upcoming = unfold(await (await apiGet(request, '/termine/feed.ics?scope=upcoming')).text());
    expect(upcoming).toContain('SUMMARY:E2E Konzert A');
    expect(upcoming).not.toContain('SUMMARY:E2E Archiv Alt');

    const limited = await (await apiGet(request, '/termine/feed.ics?limit=2')).text();
    expect((limited.match(/BEGIN:VEVENT/g) ?? []).length).toBe(2);
});

test('the archive links to the feed', async ({ page }) => {
    await page.goto('/termine/');

    const link = page.getByRole('link', { name: 'Subscribe to the calendar (iCal)' });
    await expect(link).toHaveAttribute('href', /\/termine\/feed\.ics$/);
});

test('the detail page offers "Add to calendar" as a download that works without JavaScript', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();

    await page.goto('http://dinkycal-wp.localhost/termine/e2e-detail/');

    const button = page.getByRole('link', { name: 'Add to calendar' });
    await expect(button).toHaveAttribute('href', /\/termine\/e2e-detail\/ics\/$/);
    await expect(button).toHaveAttribute('data-uid', /^dinkycal-\d+@/);
    await expect(button).toHaveAttribute('data-start', /^\d{8}T193000$/);
    await expect(button).toHaveAttribute('data-end', /^\d{8}T220000$/);
    await expect(button).toHaveAttribute('data-title', 'E2E Detail');
    await expect(button).toHaveAttribute('data-loc', 'E2E Halle, Teststraße 1, 44801 Bochum');

    const download = page.waitForEvent('download');
    await button.click();
    const file = await download;

    expect(file.suggestedFilename()).toBe('e2e-detail.ics');

    await context.close();
});

test('the single file contains exactly this event', async ({ request }) => {
    const response = await apiGet(request, '/termine/e2e-detail/ics/');

    expect(response.status()).toBe(200);
    expect(response.headers()['content-disposition']).toBe('attachment; filename="e2e-detail.ics"');

    const text = unfold(await response.text());
    expect((text.match(/BEGIN:VEVENT/g) ?? []).length).toBe(1);
    expect(text).toContain('SUMMARY:E2E Detail');
    expect(text).toMatch(/DTSTART:\d{8}T193000\r\n/);
    expect(text).toMatch(/DTEND:\d{8}T220000\r\n/);
    expect(text).toContain('LOCATION:E2E Halle\\, Teststraße 1\\, 44801 Bochum');
    expect(text).toContain('Admission: € 33\\,00 VVK · € 40\\,00 AK');
    expect(text).toContain('Tickets: https://example.org/tickets');
    expect(text).toContain('Organizer: https://example.org/organizer');

    const viaQuery = await apiGet(request, '/termine/e2e-detail/?format=ics');
    expect(viaQuery.status()).toBe(200);
    expect(viaQuery.headers()['content-type']).toBe('text/calendar; charset=utf-8');
});

test('unpublished and unknown events give 404, not a file', async ({ request }) => {
    const draftId = wp('post list --post_type=dinkycal_event --post_status=draft --s="E2E Secret Draft" --field=ID').split(/\s+/)[0];

    // Drafts have no address yet, so ask by ID; anonymous visitors must not get the file or a preview.
    expect((await apiGet(request, `/?p=${draftId}&post_type=dinkycal_event&format=ics`)).status()).toBe(404);
    expect((await apiGet(request, `/?p=${draftId}&post_type=dinkycal_event&dinkycal_ics=1`)).status()).toBe(404);
    expect((await apiGet(request, '/termine/does-not-exist/ics/')).status()).toBe(404);
    expect((await apiGet(request, '/termine/does-not-exist/?format=ics')).status()).toBe(404);
});

test('the detail page carries valid structured data and metadata', async ({ page }) => {
    await page.goto('/termine/e2e-detail/');

    const json = await page.locator('script[type="application/ld+json"]').first().textContent();
    const data = JSON.parse(json ?? '{}');

    expect(data['@context']).toBe('https://schema.org');
    expect(data['@type']).toBe('MusicEvent');
    expect(data.name).toBe('E2E Detail');
    expect(data.startDate).toMatch(/^\d{4}-\d{2}-\d{2}T19:30$/);
    expect(data.endDate).toMatch(/^\d{4}-\d{2}-\d{2}T22:00$/);
    expect(data.eventStatus).toBe('https://schema.org/EventScheduled');
    expect(data.eventAttendanceMode).toBe('https://schema.org/OfflineEventAttendanceMode');
    expect(data.location).toEqual({ '@type': 'Place', name: 'E2E Halle', address: 'Teststraße 1, 44801 Bochum' });
    expect(data.performer).toEqual([{ '@type': 'PerformingGroup', name: 'Meesha, Axess & Maxxess' }]);
    expect(data.url).toMatch(/\/termine\/e2e-detail\/$/);
    expect(data.description).toBe('Ambient and more.');
    expect(data.offers).toBeUndefined();
    expect(data.organizer).toBeUndefined(); // not a club event
    expect(JSON.stringify(data)).not.toMatch(/null|""/);

    await expect(page.locator('meta[property="og:title"]')).toHaveAttribute('content', 'E2E Detail');
    await expect(page.locator('meta[name="description"]')).toHaveAttribute('content', 'Ambient and more.');

    // A cancelled event says so for machines too.
    await page.goto('/termine/e2e-abgesagt/');
    const cancelled = JSON.parse((await page.locator('script[type="application/ld+json"]').first().textContent()) ?? '{}');
    expect(cancelled.eventStatus).toBe('https://schema.org/EventCancelled');

    // Pages without an event carry no event data.
    await page.goto('/termine/');
    await expect(page.locator('script[type="application/ld+json"]')).toHaveCount(0);
});
