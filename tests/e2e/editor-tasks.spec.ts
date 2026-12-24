import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { cleanupEvents, clickPublish, ensureVenue, listRow, openNewEvent, PREFIX, publish, setTitle, update, wp } from './helpers/events';

// M1 acceptance: the editor tasks from the test script (specification 09), as far as M1 covers them.
test.describe.configure({ mode: 'serial' });

const TITLE = PREFIX + 'Sommerfest';

test.beforeAll(() => {
    cleanupEvents();
    ensureVenue('Gasthaus Goeke', 'Josephinenstraße 65, 44807 Bochum');
});

test.afterAll(() => {
    cleanupEvents();
});

test.beforeEach(async ({ page }) => {
    await loginAsAdmin(page);
});

test('1. create an event with a venue and publish it', async ({ page }) => {
    await openNewEvent(page);
    await setTitle(page, TITLE);

    await page.fill('#dinkycal-date_from', '2027-07-18');
    await page.fill('#dinkycal-time_from', '15:00');
    await page.fill('#dinkycal-time_to', '20:00');
    await page.selectOption('#dinkycal-venue_id', { label: 'Gasthaus Goeke' });

    await publish(page);

    const row = await listRow(page, TITLE);
    await expect(row).toContainText('18.07.2027 15:00 – 20:00');
    await expect(row).toContainText('Gasthaus Goeke');
    await expect(row).toContainText('Published');
});

test('2. change the date', async ({ page }) => {
    const row = await listRow(page, TITLE);
    await row.getByRole('link', { name: TITLE }).first().click();
    await page.locator('#dinkycal-date_from').waitFor({ state: 'visible' });

    await page.fill('#dinkycal-date_from', '2027-07-25');
    await update(page);

    await expect(await listRow(page, TITLE)).toContainText('25.07.2027');
});

test('5. add a ticket link', async ({ page }) => {
    const row = await listRow(page, TITLE);
    await row.getByRole('link', { name: TITLE }).first().click();
    await page.locator('#dinkycal-date_from').waitFor({ state: 'visible' });

    await page.fill('#dinkycal-ticket_label', 'Tickets');
    await page.fill('#dinkycal-ticket_url', 'https://example.org/tickets');
    await update(page);

    await page.reload();
    await expect(page.locator('#dinkycal-ticket_url')).toHaveValue('https://example.org/tickets');
    await expect(page.locator('#dinkycal-ticket_label')).toHaveValue('Tickets');
});

test('3. mark the event as cancelled', async ({ page }) => {
    const row = await listRow(page, TITLE);
    await row.getByRole('link', { name: TITLE }).first().click();
    await page.locator('#dinkycal-date_from').waitFor({ state: 'visible' });

    await page.selectOption('#dinkycal-notice', 'cancelled');
    await expect(page.locator('.dinkycal-cancelled-hint')).toBeVisible();
    await update(page);

    const after = await listRow(page, TITLE);
    await expect(after).toContainText('Cancelled');
    await expect(after).toContainText('Published');
});

test('4. duplicate the event: the copy is a draft with a hint', async ({ page }) => {
    const row = await listRow(page, TITLE);
    await row.hover();
    await row.getByRole('link', { name: /Duplicate/ }).click();

    await expect(page.locator('.dinkycal-notice')).toContainText('Copy saved as a draft');
    await expect(page.locator('#dinkycal-date_from')).toHaveValue('2027-07-25');

    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_event&post_status=draft&s=${encodeURIComponent(PREFIX)}`);
    await expect(page.locator('#the-list tr', { hasText: TITLE })).toContainText('Draft');
});

test('6. an event without a date cannot be published', async ({ page }) => {
    await openNewEvent(page);
    await setTitle(page, PREFIX + 'Ohne Datum');
    await clickPublish(page);

    // The server moves it back to draft; the page reloads and shows why.
    await expect(page.locator('.components-notice, .editor-notices').filter({ hasText: 'Please enter a date' }).first()).toBeVisible({ timeout: 15000 });

    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_event&post_status=draft&s=${encodeURIComponent(PREFIX + 'Ohne')}`);
    await expect(page.locator('#the-list tr', { hasText: 'Ohne Datum' })).toContainText('Draft');
});

test('the list shows archive, upcoming and search results', async ({ page }) => {
    // The hint can be dismissed for good; make the test independent of earlier clicks.
    try {
        wp('user meta delete admin dinkycal_welcome_dismissed');
    } catch {
        // never dismissed
    }

    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event');
    await expect(page.locator('.subsubsub')).toContainText('Upcoming');
    await expect(page.locator('.subsubsub')).toContainText('Archive');
    await expect(page.locator('.dinkycal-welcome')).toBeVisible();

    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_event&dinkycal_view=all&s=goeke`);
    await expect(page.locator('#the-list tr', { hasText: TITLE }).first()).toBeVisible();
});

test('publishing without a category leaves the event as a draft and says why', async ({ page }) => {
    await openNewEvent(page);
    await setTitle(page, PREFIX + 'Ohne Kategorie');
    await page.fill('#dinkycal-date_from', '2027-09-01');
    await page.selectOption('#dinkycal-category', '0');

    await clickPublish(page);

    await expect(page.locator('.components-notice, .editor-notices').filter({ hasText: 'Please choose a category' }).first()).toBeVisible({ timeout: 20000 });
    expect(wp(`post list --post_type=dinkycal_event --post_status=draft --s="${PREFIX}Ohne Kategorie" --format=ids`)).not.toBe('');
});
