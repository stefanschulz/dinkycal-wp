import { expect, test } from '@playwright/test';
import { cleanupEvents, wp } from './helpers/events';

// M9 acceptance: the map is loaded only after a click; nothing leaves the site before that.
test.describe.configure({ mode: 'serial' });

test.beforeAll(() => {
    cleanupEvents();
    wp('eval-file /repo/tests/e2e/seed-frontend.php');
    wp('option patch insert dinkycal_settings map_mode click');
});

test.afterAll(() => {
    wp('option patch insert dinkycal_settings map_mode link');
    cleanupEvents();
});

const OWN_HOSTS = ['dinkycal-wp.localhost', 'localhost'];

test('no request to another host before the click, then only OpenStreetMap', async ({ page }) => {
    const external: string[] = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.protocol.startsWith('http') && !OWN_HOSTS.includes(url.hostname)) {
            external.push(url.hostname);
        }
    });

    // The services are answered by the test, so it does not depend on the internet.
    await page.route('https://nominatim.openstreetmap.org/**', (route) =>
        route.fulfill({ contentType: 'application/json', body: JSON.stringify([{ lat: '51.4818', lon: '7.2162' }]) })
    );
    await page.route('https://tile.openstreetmap.org/**', (route) => route.fulfill({ status: 204 }));

    await page.goto('/termine/e2e-detail/');
    const box = page.locator('[data-dinkycal-map]');
    await expect(box).toContainText('only when you click the button');
    await expect(page.getByRole('button', { name: 'Show map' })).toBeVisible();
    await expect(page.locator('.leaflet-container')).toHaveCount(0);
    expect(external).toEqual([]);

    await page.getByRole('button', { name: 'Show map' }).click();

    await expect(page.locator('.leaflet-container')).toBeVisible();
    await expect(page.locator('.leaflet-control-attribution')).toContainText('OpenStreetMap');
    expect([...new Set(external)].sort()).toEqual(['nominatim.openstreetmap.org', 'tile.openstreetmap.org']);
});

test('an address that cannot be found says so and keeps the button usable', async ({ page }) => {
    await page.route('https://nominatim.openstreetmap.org/**', (route) => route.fulfill({ contentType: 'application/json', body: '[]' }));

    await page.goto('/termine/e2e-detail/');
    await page.getByRole('button', { name: 'Show map' }).click();

    await expect(page.locator('[data-dinkycal-map-status]')).toContainText('The map could not be loaded.');
    await expect(page.getByRole('button', { name: 'Show map' })).toBeEnabled();
});

test('a venue with a stored position is shown without looking up the address', async ({ page }) => {
    // The seeded detail event has a free-text place; give it a venue with a position for this test.
    const eventId = wp('post list --post_type=dinkycal_event --name=e2e-detail --field=ID');
    const venueId = wp('post create --post_type=dinkycal_venue --post_status=publish --post_title="E2E Ort mit Position" --porcelain');
    wp(`post meta update ${venueId} _dinkycal_lat 51.4818`);
    wp(`post meta update ${venueId} _dinkycal_lon 7.2162`);
    wp(`post meta update ${eventId} _dinkycal_venue_id ${venueId}`);

    const external: string[] = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.protocol.startsWith('http') && !OWN_HOSTS.includes(url.hostname)) {
            external.push(url.hostname);
        }
    });
    await page.route('https://tile.openstreetmap.org/**', (route) => route.fulfill({ status: 204 }));

    try {
        await page.goto('/termine/e2e-detail/');
        await page.getByRole('button', { name: 'Show map' }).click();

        await expect(page.locator('.leaflet-container')).toBeVisible();
        expect([...new Set(external)]).toEqual(['tile.openstreetmap.org']);
    } finally {
        wp(`post meta delete ${eventId} _dinkycal_venue_id`);
        wp(`post delete ${venueId} --force`);
    }
});
