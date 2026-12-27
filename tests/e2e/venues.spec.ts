import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { cleanupEvents, cleanupVenues, openNewEvent, openNewVenue, PREFIX, publish, setTitle, update } from './helpers/events';

// M2 acceptance: venues can be created, assigned and changed; the same name+address is reused; no silent orphans.
test.describe.configure({ mode: 'serial' });

const VENUE = PREFIX + 'Gasthaus Goeke';
const ADDRESS = 'Josephinenstraße 65, 44807 Bochum';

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

test('create a venue with an address', async ({ page }) => {
    await openNewVenue(page);
    await setTitle(page, VENUE);
    await page.fill('#dinkycal-venue-address', ADDRESS);
    await publish(page);

    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_venue&s=${encodeURIComponent(PREFIX)}`);
    const row = page.locator('#the-list tr', { hasText: VENUE });
    await expect(row).toContainText(ADDRESS);
    await expect(row).toContainText('Published');
});

test('a similar venue triggers a duplicate warning but is saved', async ({ page }) => {
    await openNewVenue(page);
    await setTitle(page, VENUE + ' (DE)');
    await page.fill('#dinkycal-venue-address', 'Elsewhere 1');
    await publish(page);

    await expect(page.locator('.notice').filter({ hasText: 'already exists' }).first()).toBeVisible({ timeout: 15000 });

    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_venue&s=${encodeURIComponent(PREFIX)}`);
    await expect(page.locator('#the-list tr', { hasText: VENUE + ' (DE)' })).toContainText('Published');
});

test('search the venue in the event form and select it', async ({ page }) => {
    await openNewEvent(page);
    await setTitle(page, PREFIX + 'Mit Ort');
    await page.fill('#dinkycal-date_from', '2027-05-01');

    await page.locator('#dinkycal-tabname-venue').click();
    const search = page.locator('#dinkycal-venue_search');
    await search.click();
    await expect(page.getByRole('option', { name: `${VENUE} – ` })).toBeVisible(); // browsing without typing
    await search.fill('josephinen');
    await expect(page.getByRole('listbox', { name: 'Venue' }).or(page.locator('#dinkycal-venue-list')).first().getByRole('option')).toHaveCount(2); // "none" + the venue found by part of its address
    await search.press('Enter');
    await expect(search).toHaveValue(new RegExp(VENUE));
    await expect(page.locator('#dinkycal-location')).toBeHidden();

    await publish(page);

    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_event&dinkycal_view=all&s=${encodeURIComponent(PREFIX + 'Mit')}`);
    await expect(page.locator('#the-list tr', { hasText: 'Mit Ort' })).toContainText('Goeke');
});

test('"Use as venue" reuses a venue with the same name and address and creates a new one otherwise', async ({ page }) => {
    await openNewEvent(page);
    await setTitle(page, PREFIX + 'Freitext');
    await page.fill('#dinkycal-date_from', '2027-06-01');

    await page.locator('#dinkycal-tabname-venue').click();

    // Same name and address as the existing venue (different case/punctuation): reused.
    await page.fill('#dinkycal-location', VENUE.toLowerCase());
    await page.fill('#dinkycal-address', 'josephinenstraße 65 44807 bochum');
    await page.getByRole('button', { name: 'Use as venue' }).click();
    await expect(page.locator('#dinkycal-venue_id option:checked')).toContainText(VENUE);
    await expect(page.locator('[data-dinkycal-venue-status]')).toContainText('existing venue');
    await expect(page.locator('#dinkycal-location')).toHaveValue('');

    const before = await page.locator('#dinkycal-venue_id option').count();

    // A new venue is created and selected.
    await page.locator('#dinkycal-venue_search').click();
    await page.locator('#dinkycal-venue-list [role="option"]').first().click(); // none
    await page.fill('#dinkycal-location', PREFIX + 'Neuer Ort');
    await page.fill('#dinkycal-address', 'Neustraße 1, Bochum');
    await page.getByRole('button', { name: 'Use as venue' }).click();
    await expect(page.locator('#dinkycal-venue_id option:checked')).toContainText('Neuer Ort');
    expect(await page.locator('#dinkycal-venue_id option').count()).toBe(before + 1);

    await publish(page);
});

test('a venue in use is not trashed silently: confirmation converts the events to free text', async ({ page }) => {
    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_venue&s=${encodeURIComponent(PREFIX + 'Gasthaus')}`);
    const row = page.locator('#the-list tr', { hasText: VENUE }).first();
    await expect(row).toContainText('1'); // events column
    await row.hover();
    await row.getByRole('link', { name: 'Trash…' }).click();

    await expect(page.locator('.wrap')).toContainText('Name and address will be kept');
    await page.getByRole('button', { name: /move the venue to the Trash/ }).click();

    await expect(page.locator('.dinkycal-notice')).toContainText('free text');

    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_event&dinkycal_view=all&s=${encodeURIComponent(PREFIX + 'Mit')}`);
    const eventRow = page.locator('#the-list tr', { hasText: 'Mit Ort' });
    await expect(eventRow).toContainText(VENUE);
});

test('changing a venue address works', async ({ page }) => {
    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_venue&s=${encodeURIComponent(PREFIX + 'Neuer')}`);
    await page.locator('#the-list tr', { hasText: 'Neuer Ort' }).getByRole('link', { name: 'Neuer Ort' }).first().click();
    await page.locator('#dinkycal-venue-address').waitFor({ state: 'visible' });
    await page.fill('#dinkycal-venue-address', 'Neustraße 2, Bochum');
    await update(page);

    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_venue&s=${encodeURIComponent(PREFIX + 'Neuer')}`);
    await expect(page.locator('#the-list tr', { hasText: 'Neuer Ort' })).toContainText('Neustraße 2');
});
