import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { cleanupEvents, cleanupVenues, wp } from './helpers/events';

// M9 acceptance in the real admin: bulk change with confirmation, tours, merging venues, handbook.
test.describe.configure({ mode: 'serial' });
test.setTimeout(120_000); // every fixture is a WP-CLI call (a few seconds each)

const LIST = '/wp-admin/edit.php?post_type=dinkycal_event&dinkycal_view=all';

function createEvent(title: string, date: string, extra = ''): string {
    const id = wp(`post create --post_type=dinkycal_event --post_status=publish --post_title="${title}" --porcelain`);
    wp(`post meta update ${id} _dinkycal_date_from ${date}`);
    wp(`post meta update ${id} _dinkycal_date_to ${date}`);
    wp(`post meta update ${id} _dinkycal_time_from ""`);
    if (extra) {
        wp(`post meta update ${id} ${extra}`);
    }
    return id;
}

test.beforeAll(() => {
    cleanupEvents();
    cleanupVenues();
});

test.afterAll(() => {
    cleanupEvents();
    cleanupVenues();
});

test.beforeEach(async ({ page }) => {
    await loginAsAdmin(page);
});

test('bulk "Put into a tour…" names the number of events and then changes them', async ({ page }) => {
    const a = createEvent('E2E Tour Erlensee', '2027-03-10');
    const b = createEvent('E2E Tour Würzburg', '2027-03-11');

    await page.goto(`${LIST}&s=E2E+Tour`);
    await page.locator(`#cb-select-${a}`).check();
    await page.locator(`#cb-select-${b}`).check();
    await page.locator('#bulk-action-selector-top').selectOption('dinkycal_set_tour');
    await page.locator('#doaction').click();

    await expect(page.getByRole('heading', { name: 'Put into a tour' })).toBeVisible();
    await expect(page.getByText('2 events will be changed.')).toBeVisible();

    await page.getByRole('button', { name: 'Change events' }).click();

    await expect(page.locator('.notice-success')).toContainText('2 events changed.');
    const keyA = wp(`post meta get ${a} _dinkycal_tour`);
    expect(keyA).toMatch(/^[0-9a-f]{16}$/);
    expect(wp(`post meta get ${b} _dinkycal_tour`)).toBe(keyA);
});

test('the tour shows on the detail page and in the event form; leaving works', async ({ page }) => {
    const id = wp('post list --post_type=dinkycal_event --s="E2E Tour Erlensee" --format=ids');

    await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);
    await page.locator('#dinkycal-tabname-tour').click();
    await expect(page.locator('#dinkycal-tour')).toBeVisible();
    await expect(page.locator('.dinkycal-tour-dates')).toContainText('E2E Tour Würzburg');

    await page.goto('/termine/e2e-tour-erlensee/');
    await expect(page.getByRole('heading', { name: 'More dates of this tour' })).toBeVisible();
    await expect(page.locator('.dinkycal-tour')).toContainText('E2E Tour Würzburg');

    // Bulk "Remove from tour…" for one event.
    await page.goto(`${LIST}&s=E2E+Tour+Erlensee`);
    await page.locator(`#cb-select-${id}`).check();
    await page.locator('#bulk-action-selector-top').selectOption('dinkycal_remove_tour');
    await page.locator('#doaction').click();
    await expect(page.getByText('1 event will be changed.')).toBeVisible();
    await page.getByRole('button', { name: 'Change events' }).click();

    await expect(page.locator('.notice-success')).toContainText('1 event changed.');
    await page.goto('/termine/e2e-tour-wurzburg/');
    await expect(page.locator('.dinkycal-tour')).toHaveCount(0);
});

test('bulk "Set venue…" and "Remove venue…" keep name and address as free text', async ({ page }) => {
    const venue = wp('post create --post_type=dinkycal_venue --post_status=publish --post_title="E2E Bulk Halle" --porcelain');
    wp(`post meta update ${venue} _dinkycal_address "Bulkweg 1, 44801 Bochum"`);
    const event = createEvent('E2E Bulk Ort', '2027-04-01');

    await page.goto(`${LIST}&s=E2E+Bulk+Ort`);
    await page.locator(`#cb-select-${event}`).check();
    await page.locator('#bulk-action-selector-top').selectOption('dinkycal_set_venue');
    await page.locator('#doaction').click();
    await page.locator('#dinkycal-bulk-value').selectOption(venue);
    await page.getByRole('button', { name: 'Change events' }).click();
    expect(wp(`post meta get ${event} _dinkycal_venue_id`)).toBe(venue);

    await page.goto(`${LIST}&s=E2E+Bulk+Ort`);
    await page.locator(`#cb-select-${event}`).check();
    await page.locator('#bulk-action-selector-top').selectOption('dinkycal_remove_venue');
    await page.locator('#doaction').click();
    await page.getByRole('button', { name: 'Change events' }).click();

    expect(wp(`post meta get ${event} _dinkycal_location`)).toBe('E2E Bulk Halle');
    expect(wp(`post meta get ${event} _dinkycal_address`)).toBe('Bulkweg 1, 44801 Bochum');
});

test('venues: find duplicates and merge them', async ({ page }) => {
    const keep = wp('post create --post_type=dinkycal_venue --post_status=publish --post_title="E2E Dubletten Halle" --porcelain');
    const twin = wp('post create --post_type=dinkycal_venue --post_status=publish --post_title="E2E dubletten halle (DE)" --porcelain');
    wp(`post meta update ${keep} _dinkycal_address "Zwillingsweg 1"`);
    wp(`post meta update ${twin} _dinkycal_address "Zwillingsweg 1"`);
    createEvent('E2E Merge A', '2027-05-01', `_dinkycal_venue_id ${keep}`);
    createEvent('E2E Merge B', '2027-05-02', `_dinkycal_venue_id ${twin}`);
    createEvent('E2E Merge C', '2027-05-03', `_dinkycal_venue_id ${twin}`);

    await page.goto('/wp-admin/edit.php?post_type=dinkycal_venue&dinkycal_check=duplicates');
    await expect(page.locator('#the-list tr')).toHaveCount(2);

    await page.locator(`#cb-select-${keep}`).check();
    await page.locator(`#cb-select-${twin}`).check();
    await page.locator('#bulk-action-selector-top').selectOption('dinkycal_merge');
    await page.locator('#doaction').click();

    await expect(page.getByRole('heading', { name: 'Merge venues' })).toBeVisible();
    // The venue with the most events is suggested.
    await expect(page.locator(`#dinkycal-keep-${twin}`)).toBeChecked();
    await page.getByRole('button', { name: 'Merge venues and delete the others' }).click();

    await expect(page.locator('.dinkycal-notice, .notice-success').first()).toContainText('Deleted: E2E Dubletten Halle (Zwillingsweg 1)');
    expect(wp(`post list --post_type=dinkycal_venue --s="E2E Dubletten" --post_status=any --format=count`)).toBe('1');
    const merged = wp('post list --post_type=dinkycal_event --name=e2e-merge-a --format=ids');
    expect(wp(`post meta get ${merged} _dinkycal_venue_id`)).toBe(twin);
});

test('the handbook is part of the admin', async ({ page }) => {
    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-handbook');

    await expect(page.getByRole('heading', { name: 'Einen Termin anlegen' })).toBeVisible();
    await expect(page.locator('.dinkycal-handbook table').first()).toBeVisible();
});
