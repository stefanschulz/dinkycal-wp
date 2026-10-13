import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { cleanupEvents, openNewEvent, publish, setTitle, wp } from './helpers/events';

// M4 acceptance: the detail page of an event on a real block theme (Twenty Twenty-Five).
test.describe.configure({ mode: 'serial' });

test.beforeAll(() => {
    cleanupEvents();
    wp('eval-file /repo/tests/e2e/seed-frontend.php');
});

test.afterAll(() => {
    cleanupEvents();
});

test('the list links to the detail page, which shows only what is filled', async ({ page }) => {
    await page.goto('/termine/?q=detail');
    await page.getByRole('link', { name: 'E2E Detail' }).click();

    await expect(page).toHaveURL(/\/termine\/e2e-detail\/$/);
    await expect(page.getByRole('heading', { level: 1, name: 'E2E Detail' })).toBeVisible();

    const facts = page.locator('.dinkycal-facts');
    await expect(facts.locator('dt')).toHaveText(['Date', 'Time', 'Venue', 'With', 'Admission', 'Info']);
    await expect(facts).toContainText(/(19:30 – 22:00|7:30 pm – 10:00 pm)/); // follows the site's time format
    await expect(facts).toContainText('E2E Halle');
    await expect(facts).toContainText('Teststraße 1, 44801 Bochum');
    await expect(facts).toContainText('Meesha, Axess & Maxxess');
    await expect(facts).toContainText('€ 33,00 VVK · € 40,00 AK');
    await expect(facts.getByRole('link', { name: 'Organizer' })).toHaveAttribute('href', 'https://example.org/organizer');
    await expect(page.locator('.dinkycal-event-description')).toContainText('Ambient and more.');

    await expect(page.getByRole('link', { name: 'Tickets' })).toHaveAttribute('href', 'https://example.org/tickets');
    await expect(page.getByRole('link', { name: 'Find the venue on a map (OpenStreetMap)' })).toHaveAttribute('href', /openstreetmap\.org\/search\?query=E2E%20Halle/);
    await expect(page.getByRole('link', { name: '← All events' })).toHaveAttribute('href', /\/termine\/$/);

    // The detail page links to further events, never to itself.
    const related = page.locator('.dinkycal-related .dinkycal-event-title a');
    await expect(related.first()).toBeVisible();
    await expect(page.locator('.dinkycal-related')).not.toContainText('E2E Detail');
});

test('the detail page makes no requests to other hosts and needs no JavaScript', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();
    const external: string[] = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.protocol.startsWith('http') && !['dinkycal-wp.localhost', 'localhost'].includes(url.hostname)) {
            external.push(request.url());
        }
    });

    await page.goto('http://dinkycal-wp.localhost/termine/e2e-detail/');
    await expect(page.locator('.dinkycal-facts')).toContainText('E2E Halle');
    await expect(page.locator('iframe')).toHaveCount(0);
    expect(external).toEqual([]);

    await context.close();
});

test('a cancelled event is marked in words', async ({ page }) => {
    await page.goto('/termine/e2e-abgesagt/');

    const alert = page.getByRole('alert').filter({ hasText: 'This event is cancelled.' });
    await expect(alert).toBeVisible();
    await expect(page.locator('.dinkycal-event-single')).toHaveClass(/dinkycal-event--cancelled/);
});

test('an event without optional fields has no empty rows', async ({ page }) => {
    await page.goto('/termine/e2e-konzert-c/');

    await expect(page.locator('.dinkycal-facts dt')).toHaveText(['Date']);
    await expect(page.locator('.dinkycal-btn--primary')).toHaveCount(0);
    await expect(page.locator('.dinkycal-event-map-link')).toHaveCount(0);
});

test('the detail page has no accessibility violations (WCAG 2 A/AA)', async ({ page }) => {
    await page.goto('/termine/e2e-detail/');

    const results = await new AxeBuilder({ page }).include('.dinkycal-event-single').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();

    expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
});

test('the detail page fits a phone screen', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 800 });
    await page.goto('/termine/e2e-detail/');

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
});

test('an event with the title of an existing one gets its date in the address', async ({ page }) => {
    await loginAsAdmin(page);
    await openNewEvent(page);
    await setTitle(page, 'E2E Konzert C');
    await page.fill('#dinkycal-date_from', '2027-03-14');
    await publish(page);

    const slugs = wp('post list --post_type=dinkycal_event --post_status=publish --s="E2E Konzert C" --field=post_name');

    expect(slugs.split(/\s+/)).toEqual(expect.arrayContaining(['e2e-konzert-c', 'e2e-konzert-c-2027-03-14'])); // not "e2e-konzert-c-2"
});
