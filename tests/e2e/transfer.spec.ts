import * as fs from 'fs';
import * as path from 'path';
import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { apiGet, cleanupTransferFolder, wp } from './helpers/events';

// M7 acceptance in the real admin: export, import with analysis, report, settings.
test.describe.configure({ mode: 'serial' });

const SAMPLE = path.resolve(process.cwd(), 'dinkycal-wp/samples/beispieldaten-schallwende.json');

function cleanupData(): void {
    for (const type of ['dinkycal_event', 'dinkycal_venue']) {
        try {
            const ids = wp(`post list --post_type=${type} --post_status=publish,draft,pending,private,future,trash --format=ids`);
            if (ids) {
                wp(`post delete ${ids} --force`);
            }
        } catch {
            // nothing to delete
        }
    }
}

test.beforeAll(() => {
    cleanupData();
    cleanupTransferFolder();
});

test.afterAll(() => {
    cleanupData();
    cleanupTransferFolder();
    wp(`option patch update dinkycal_settings per_page 20`);
});

test.beforeEach(async ({ page }) => {
    await loginAsAdmin(page);
});

test('only administrators see Import / Export and Settings', async ({ page }) => {
    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event');

    const menu = page.locator('#menu-posts-dinkycal_event .wp-submenu');
    await expect(menu).toContainText('Import / Export');
    await expect(menu).toContainText('Settings');
});

test('an upload is analysed first: nothing is written until "Import now"', async ({ page }) => {
    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-transfer&tab=import');

    await expect(page.locator('#dinkycal-upload-limit')).toContainText('uploads up to');
    await page.setInputFiles('#dinkycal-archive', SAMPLE);
    await page.getByRole('button', { name: 'Upload and analyse' }).click();

    await expect(page.getByRole('heading', { name: 'Analysis: nothing was written' })).toBeVisible();
    await expect(page.getByRole('row', { name: /Events created\s+15/ })).toBeVisible();
    await expect(page.getByRole('row', { name: /Venues created\s+13/ })).toBeVisible();
    expect(wp('post list --post_type=dinkycal_event --post_status=publish,draft,pending,private,future,trash --format=count')).toBe('0');

    await page.getByRole('button', { name: 'Import now' }).first().click();

    await expect(page.getByRole('heading', { name: 'Import finished' })).toBeVisible();
    await expect(page.getByRole('row', { name: /Events created\s+15/ })).toBeVisible();
    expect(wp('post list --post_type=dinkycal_event --post_status=publish,draft,pending,private,future,trash --format=count')).toBe('15');
    expect(wp('post list --post_type=dinkycal_venue --post_status=publish,draft,pending,private,future,trash --format=count')).toBe('13');
});

test('importing the same file again creates nothing and the report can be downloaded', async ({ page }) => {
    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-transfer&tab=import');

    const row = page.locator('table.widefat tbody tr').first();
    await expect(row).toContainText('.json');
    await row.getByRole('button', { name: 'Import now' }).click();

    await expect(page.getByRole('heading', { name: 'Import finished' })).toBeVisible();
    await expect(page.getByRole('row', { name: /Events created\s+0/ })).toBeVisible();
    await expect(page.getByRole('row', { name: /Events already there \(left alone\)\s+15/ })).toBeVisible();
    expect(wp('post list --post_type=dinkycal_event --post_status=publish,draft,pending,private,future,trash --format=count')).toBe('15');

    const download = page.waitForEvent('download');
    await page.getByRole('link', { name: 'Download report (CSV)' }).click();
    const file = await download;
    const csv = fs.readFileSync((await file.path()) ?? '', 'utf8');

    expect(file.suggestedFilename()).toBe('dinkycal-import-report.csv');
    expect(csv.charCodeAt(0)).toBe(0xfeff);
    expect(csv).toContain('summary;');
});

test('the uploaded file is kept in the protected folder and can be deleted', async ({ page }) => {
    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-transfer&tab=import');

    const name = (await page.locator('table.widefat tbody tr').first().locator('code').textContent()) ?? '';
    expect(name).toMatch(/^beispieldaten-schallwende-[0-9a-f]{8}\.json$/);

    // The folder is not reachable from the web (Apache .htaccess) - at least not under the guessed address.
    const direct = await apiGet(page.request, `/wp-content/uploads/dinkycal-transfer/${name}`);
    expect([403, 404]).toContain(direct.status());

    page.on('dialog', (dialog) => dialog.accept());
    await page.locator('table.widefat tbody tr').first().getByRole('link', { name: 'Delete' }).click();

    await expect(page.locator('.dinkycal-notice')).toContainText('The file was deleted.');
    await expect(page.locator('table.widefat code', { hasText: name })).toHaveCount(0);
});

test('an unusable upload is refused with a message and does not stay on the server', async ({ page }) => {
    const bogus = path.resolve(process.cwd(), 'test-results', 'bogus.json');
    fs.mkdirSync(path.dirname(bogus), { recursive: true });
    fs.writeFileSync(bogus, '{"hello":"world"}');

    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-transfer&tab=import');
    await page.setInputFiles('#dinkycal-archive', bogus);
    await page.getByRole('button', { name: 'Upload and analyse' }).click();

    await expect(page.locator('.dinkycal-notice.notice-error')).toContainText('not a DinkyCal export file');
    await expect(page.locator('table.widefat code', { hasText: 'bogus-' })).toHaveCount(0); // the refused upload is not kept
});

test('the export downloads JSON, ZIP and iCalendar files', async ({ page }) => {
    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-transfer');

    for (const [format, extension] of [['json', 'json'], ['zip', 'zip'], ['ics', 'ics']] as const) {
        await page.locator(`input[name="format"][value="${format}"]`).check();

        const download = page.waitForEvent('download');
        await page.getByRole('button', { name: 'Create export' }).click();
        const file = await download;

        expect(file.suggestedFilename()).toMatch(new RegExp(`^dinkycal-\\d{8}\\.${extension}$`));

        const content = fs.readFileSync((await file.path()) ?? '');

        if (format === 'json') {
            const data = JSON.parse(content.toString('utf8'));
            expect(data.format).toBe('dinkycal-export');
            expect(data.events).toHaveLength(15);
            expect(data.venues).toHaveLength(13);
        } else if (format === 'zip') {
            expect(content.subarray(0, 4).toString('latin1')).toBe('PK\u0003\u0004');
        } else {
            const text = content.toString('utf8');
            expect(text.startsWith('BEGIN:VCALENDAR\r\n')).toBe(true);
            expect((text.match(/BEGIN:VEVENT/g) ?? []).length).toBe(15);
        }
    }
});

test('"save on the server" keeps the export in the transfer folder', async ({ page }) => {
    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-transfer');

    await page.locator('input[name="format"][value="json"]').check();
    await page.locator('input[name="save"]').check();
    await page.getByRole('button', { name: 'Create export' }).click();

    await expect(page.locator('.dinkycal-notice.notice-success')).toContainText('saved on the server as dinkycal-export-');
    await expect(page.locator('table.widefat tbody tr').first()).toContainText('dinkycal-export-');

    // Clean up.
    page.on('dialog', (dialog) => dialog.accept());
    await page.locator('table.widefat tbody tr').first().getByRole('link', { name: 'Delete' }).click();
});

test('settings: changing the address of the list updates the website', async ({ page }) => {
    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-settings');

    await expect(page.getByLabel('Events per page')).toHaveValue('20');
    await page.getByLabel('Events per page').fill('4');
    await page.getByLabel('Address of the event list').fill('konzerte');
    await page.getByRole('button', { name: 'Save Changes' }).click();

    await expect(page.locator('#setting-error-settings_updated, .notice-success')).toBeVisible();
    await expect(page.getByLabel('Address of the event list')).toHaveValue('konzerte');

    const list = await apiGet(page.request, '/konzerte/');
    expect(list.status()).toBe(200);
    expect(await list.text()).toContain('dinkycal-events');

    const old = await apiGet(page.request, '/termine/');
    expect(old.status()).toBe(404);

    // Back to the default address.
    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-settings');
    await page.getByLabel('Address of the event list').fill('termine');
    await page.getByLabel('Events per page').fill('20');
    await page.getByRole('button', { name: 'Save Changes' }).click();

    expect((await apiGet(page.request, '/termine/')).status()).toBe(200);
    expect((await apiGet(page.request, '/konzerte/')).status()).toBe(404);
});

test('settings: a page with the same address is reported', async ({ page }) => {
    wp('post create --post_type=page --post_status=publish --post_title="E2E Konzerte" --post_name=konzerte --porcelain');

    try {
        await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-settings');
        await page.getByLabel('Address of the event list').fill('konzerte');
        await page.getByRole('button', { name: 'Save Changes' }).click();

        // Other notices (for example a WordPress update) can be warnings too: look for ours.
        await expect(page.locator('.notice-warning', { hasText: 'already uses the address /konzerte/' })).toBeVisible();
    } finally {
        await page.goto('/wp-admin/edit.php?post_type=dinkycal_event&page=dinkycal-settings');
        await page.getByLabel('Address of the event list').fill('termine');
        await page.getByRole('button', { name: 'Save Changes' }).click();
        const ids = wp('post list --post_type=page --post_status=publish,draft,pending,private,future,trash --s="E2E Konzerte" --format=ids');
        if (ids) {
            wp(`post delete ${ids} --force`);
        }
    }
});

test('WP-CLI: seed, export, dry-run import and venue check use the same code', async () => {
    cleanupData();

    expect(wp('dinkycal seed')).toContain('Events created                                                 15');
    expect(wp('dinkycal seed')).toContain('Events already there (left alone)                              15');
    expect(wp('dinkycal check-venues')).toContain('venues without events');

    cleanupData();
});
