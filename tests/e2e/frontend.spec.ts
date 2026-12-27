import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { cleanupEvents, wp } from './helpers/events';

// M3 acceptance: the public list on a real block theme (Twenty Twenty-Five).
// Needs pretty permalinks: wp rewrite structure '/%postname%/' --hard (see .docker/README.md).
test.describe.configure({ mode: 'serial' });

test.beforeAll(() => {
    cleanupEvents();
    wp('eval-file /repo/tests/e2e/seed-frontend.php');
    wp('option patch update dinkycal_settings per_page 3');
});

test.afterAll(() => {
    wp('option patch update dinkycal_settings per_page 20');
    cleanupEvents();
});

test('the archive lists upcoming events in date order with badges and makes no external requests', async ({ page }) => {
    const external: string[] = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.protocol.startsWith('http') && !['dinkycal-wp.localhost', 'localhost'].includes(url.hostname)) {
            external.push(request.url());
        }
    });

    await page.goto('/termine/');

    await expect(page.locator('.dinkycal-event-title')).toHaveText(['E2E Konzert A', 'E2E Vereinstreff', 'E2E Abgesagt']); // 3 per page
    await expect(page.locator('.dinkycal-event--cancelled .dinkycal-badge--cancelled')).toHaveText('Cancelled');
    await expect(page.locator('.dinkycal-event--club .dinkycal-badge--club')).toHaveText('Club');
    await expect(page.locator('.dinkycal-chips [aria-current="true"]')).toHaveText('Upcoming');
    await expect(page.locator('.dinkycal-month-heading').first()).toBeVisible();

    expect(external).toEqual([]);
});

test('chips are links: club events, archive and back', async ({ page }) => {
    await page.goto('/termine/');

    await page.getByRole('link', { name: 'Club events' }).click();
    await expect(page).toHaveURL(/verein=1/);
    await expect(page.locator('.dinkycal-event-title')).toHaveText(['E2E Vereinstreff', 'E2E Vereinsabend']);
    await expect(page.locator('.dinkycal-chips [aria-current="true"]')).toHaveText('Club events');
    await expect(page.getByRole('link', { name: 'Reset filters' })).toBeVisible();

    await page.getByRole('link', { name: 'Archive' }).click();
    await expect(page).toHaveURL(/ansicht=archiv/);
    await expect(page.locator('.dinkycal-event-title')).toHaveText(['E2E Archiv Alt', 'E2E Archiv Älter']); // newest first
    await expect(page.getByRole('link', { name: 'Reset filters' })).toHaveCount(0);

    await page.getByRole('link', { name: 'Upcoming' }).click();
    await expect(page.locator('.dinkycal-event-title').first()).toHaveText('E2E Konzert A');
});

test('search finds the location and works without JavaScript', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();

    await page.goto('http://dinkycal-wp.localhost/termine/');
    await page.getByLabel('Search', { exact: true }).fill('lunaar');
    await page.getByRole('button', { name: 'Show events' }).click();

    await expect(page).toHaveURL(/q=lunaar/);
    await expect(page.locator('.dinkycal-event-title')).toHaveText(['E2E Konzert A']);
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex/);

    await context.close();
});

test('date range narrows the list and invalid values are ignored', async ({ page }) => {
    await page.goto('/termine/?von=nonsense&bis=2026-99-99&seite=-4');
    await expect(page.locator('.dinkycal-event-title').first()).toHaveText('E2E Konzert A');

    const from = new Date(Date.now() + 8 * 86400000).toISOString().slice(0, 10);
    await page.goto(`/termine/?von=${from}`);
    await expect(page.locator('.dinkycal-event-title').first()).toHaveText('E2E Konzert B');
});

test('pagination keeps the filters and shows the right page', async ({ page }) => {
    await page.goto('/termine/?kategorie=konzerte');
    await expect(page.locator('.dinkycal-event-title')).toHaveText(['E2E Konzert A', 'E2E Abgesagt', 'E2E Festival']);

    await page.locator('.dinkycal-pagination a.next').click();
    await expect(page).toHaveURL(/kategorie=konzerte/);
    await expect(page).toHaveURL(/seite=2/);
    await expect(page.locator('.dinkycal-event-title')).toHaveText(['E2E Konzert B', 'E2E Konzert C']);
    await expect(page.locator('.dinkycal-pagination [aria-current="page"]')).toHaveText('2');
});

test('the list has no accessibility violations (WCAG 2 A/AA)', async ({ page }) => {
    await page.goto('/termine/');

    const results = await new AxeBuilder({ page }).include('.dinkycal-events').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();

    expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
});

test('the list works at phone width without horizontal scrolling', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 800 });
    await page.goto('/termine/');

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
});
