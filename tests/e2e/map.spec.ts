import { expect, test } from '@playwright/test';
import { cleanupEvents, openNewVenue, publish, setTitle, wp } from './helpers/events';
import { loginAsAdmin } from './helpers/login';

// The event page never asks a third party: the map is a link, and a picture stored on this site.
test.beforeAll(() => {
    cleanupEvents();
    wp('eval-file /repo/tests/e2e/seed-frontend.php');
    wp('option patch insert dinkycal_settings map_mode picture');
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

test('the venue form takes a map picture that the event page shows', async ({ page }) => {
    const external: string[] = [];
    // A grey tile, allowed for use in a canvas; the services are answered by the test.
    const tile = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNsaGj4DwAFhAKAg3mDWwAAAABJRU5ErkJggg==', 'base64');
    await page.route('https://nominatim.openstreetmap.org/**', (route) =>
        route.fulfill({
            contentType: 'application/json',
            headers: { 'access-control-allow-origin': '*' },
            body: JSON.stringify([{ lat: '51.4818', lon: '7.2162', display_name: 'E2E' }]),
        })
    );
    await page.route('https://tile.openstreetmap.org/**', (route) =>
        route.fulfill({ contentType: 'image/png', headers: { 'access-control-allow-origin': '*' }, body: tile })
    );
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.hostname.endsWith('openstreetmap.org')) {
            external.push(url.hostname);
        }
    });

    await loginAsAdmin(page);
    await openNewVenue(page);
    await setTitle(page, 'E2E Kartenort');
    await page.locator('#dinkycal-venue-address').fill('Teststraße 1, 44801 Bochum');
    await expect(page.getByRole('button', { name: 'Find address' })).toBeVisible();
    expect(external).toEqual([]);

    await page.getByRole('button', { name: 'Find address' }).click();
    const take = page.getByRole('button', { name: 'Use as map picture' });
    await expect(take).toBeEnabled();
    await expect(page.locator('[data-dinkycal-venue-map] img.leaflet-tile:not(.leaflet-tile-loaded)')).toHaveCount(0);
    await take.click();
    await expect(page.locator('[data-dinkycal-venue-preview]')).toBeVisible();
    await publish(page);

    const venue = () => wp('post list --post_type=dinkycal_venue --name=e2e-kartenort --field=ID');
    await expect.poll(() => wp(`post list --post_type=dinkycal_venue --name=e2e-kartenort --meta_key=_dinkycal_map_image --field=ID`), { timeout: 30_000 }).not.toBe('');
    const event = wp('post list --post_type=dinkycal_event --name=e2e-detail --field=ID');
    wp(`post meta update ${event} _dinkycal_venue_id ${venue()}`);

    try {
        await page.goto('/termine/e2e-detail/');
        const picture = page.getByRole('img', { name: 'Map showing E2E Kartenort' });
        await expect(picture).toBeVisible();
        expect(await picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(200);
    } finally {
        wp(`post meta delete ${event} _dinkycal_venue_id`);
        wp(`post delete ${venue()} --force`);
    }
});
