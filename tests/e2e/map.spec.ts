import { expect, test } from '@playwright/test';
import { cleanupEvents, wp } from './helpers/events';

// The event page never asks a third party: the map is a link, and a picture stored on this site.
test.beforeAll(() => {
    cleanupEvents();
    wp('eval-file /repo/tests/e2e/seed-frontend.php');
});

test.afterAll(() => {
    cleanupEvents();
});

const OWN_HOSTS = ['dinkycal-wp.localhost', 'localhost'];

test('the event page links to OpenStreetMap and asks nobody else', async ({ page }) => {
    const external: string[] = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.protocol.startsWith('http') && !OWN_HOSTS.includes(url.hostname)) {
            external.push(url.hostname);
        }
    });

    await page.goto('/termine/e2e-detail/');
    await expect(page.getByRole('link', { name: 'Find the venue on a map (OpenStreetMap)' })).toHaveAttribute('href', /openstreetmap\.org\/search/);
    await expect(page.getByRole('button', { name: 'Show map' })).toHaveCount(0);
    expect(external).toEqual([]);
});
