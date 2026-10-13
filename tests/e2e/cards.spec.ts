import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { cleanupEvents, cleanupPages, wp } from './helpers/events';

// M6 acceptance: "next event" hero and single-event card in a page (home page use) and in the block editor.
test.describe.configure({ mode: 'serial' });

test.beforeAll(() => {
    cleanupEvents();
    cleanupPages();
    wp('eval-file /repo/tests/e2e/seed-frontend.php');
    wp('eval-file /repo/tests/e2e/seed-cards-page.php');
});

test.afterAll(() => {
    cleanupPages();
    cleanupEvents();
});

test('the hero shows the next event that is not cancelled', async ({ page }) => {
    await page.goto('/e2e-cards/');

    const hero = page.locator('.dinkycal-next');
    await expect(hero).toHaveCount(1);
    await expect(hero.locator('.dinkycal-next-label')).toHaveText('Next concert');
    await expect(hero.getByRole('heading', { level: 3 })).toHaveText('E2E Konzert A');
    await expect(hero.locator('.dinkycal-event-performers')).toHaveText('Lunaar');
    await expect(hero.locator('.dinkycal-event-datebox')).toHaveAttribute('aria-hidden', 'true');

    await hero.getByRole('link', { name: 'Details: E2E Konzert A' }).click();
    await expect(page).toHaveURL(/\/termine\/e2e-konzert-a\/$/);
});

test('a chosen event is shown as a card with the chosen heading level', async ({ page }) => {
    await page.goto('/e2e-cards/');

    const card = page.locator('.dinkycal-card');
    await expect(card).toHaveCount(1);
    await expect(card.getByRole('heading', { level: 2 })).toHaveText('E2E Detail');
    await expect(card).toContainText('Meesha, Axess & Maxxess');
    await expect(card.getByRole('link', { name: 'Details: E2E Detail' })).toHaveAttribute('href', /\/termine\/e2e-detail\/$/);
});

test('the blocks have no accessibility violations', async ({ page }) => {
    await page.goto('/e2e-cards/');

    const results = await new AxeBuilder({ page }).include('.dinkycal-next').include('.dinkycal-card').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();

    expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
});

test('the hero changes to the following event when the first one is cancelled', async ({ page }) => {
    const id = wp('post list --post_type=dinkycal_event --post_status=publish --s="E2E Konzert A" --field=ID').split(/\s+/)[0];
    wp(`post meta update ${id} _dinkycal_notice cancelled`);

    await page.goto('/e2e-cards/');

    await expect(page.locator('.dinkycal-next').getByRole('heading', { level: 3 })).toHaveText('E2E Vereinstreff');
});

test('without an upcoming event the page shows nothing, not even an empty container', async ({ page }) => {
    cleanupEvents();

    await page.goto('/e2e-cards/');

    await expect(page.locator('.dinkycal-next')).toHaveCount(0);
    await expect(page.locator('.wp-block-dinkycal-next-event')).toHaveCount(0);
    await expect(page.locator('.wp-block-dinkycal-event')).toHaveCount(0);
    await expect(page.getByText('Between the blocks.')).toBeVisible();

    // The seeded events are gone: bring them back for the editor test.
    wp('eval-file /repo/tests/e2e/seed-frontend.php');
});

test('in the editor the blocks show a live preview and their settings', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/wp-admin/post-new.php');

    const close = page.getByRole('dialog').getByRole('button', { name: 'Close' }).first();
    if (await close.isVisible({ timeout: 4000 }).catch(() => false)) {
        await close.click();
    }

    await page.waitForFunction(() => (window as any).wp?.data?.select('core/block-editor'));
    const detailId = Number(wp('post list --post_type=dinkycal_event --post_status=publish --s="E2E Detail" --field=ID').split(/\s+/)[0]);

    await page.evaluate((eventId) => {
        const { createBlock } = (window as any).wp.blocks;
        (window as any).wp.data.dispatch('core/block-editor').insertBlocks([createBlock('dinkycal/next-event'), createBlock('dinkycal/event', { eventId })]);
    }, detailId);

    const canvas = page.frameLocator('iframe[name="editor-canvas"]').locator('body').or(page.locator('.editor-styles-wrapper'));

    await expect(canvas.locator('.dinkycal-next').first()).toBeVisible({ timeout: 15000 });
    await expect(canvas.locator('.dinkycal-next .dinkycal-event-title').first()).toHaveText('E2E Konzert A');
    await expect(canvas.locator('.wp-block-dinkycal-event .dinkycal-event-title').first()).toHaveText('E2E Detail');

    // The sidebar shows the settings of the selected block.
    await page.evaluate(() => {
        const editor = (window as any).wp.data;
        const first = editor.select('core/block-editor').getBlocks()[0];
        editor.dispatch('core/block-editor').selectBlock(first.clientId);
    });

    const settings = page.getByRole('button', { name: 'Settings', exact: true }).first();
    if ((await settings.getAttribute('aria-pressed')) === 'false') {
        await settings.click();
    }

    await expect(page.getByLabel('Label above the card')).toBeVisible();
});

test('in the editor an event can be searched and chosen', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/wp-admin/post-new.php');

    const close = page.getByRole('dialog').getByRole('button', { name: 'Close' }).first();
    if (await close.isVisible({ timeout: 4000 }).catch(() => false)) {
        await close.click();
    }

    await page.waitForFunction(() => (window as any).wp?.data?.select('core/block-editor'));
    await page.evaluate(() => {
        const editor = (window as any).wp.data;
        const block = (window as any).wp.blocks.createBlock('dinkycal/event');
        editor.dispatch('core/block-editor').insertBlocks([block]);
        editor.dispatch('core/block-editor').selectBlock(block.clientId);
    });

    const canvas = page.frameLocator('iframe[name="editor-canvas"]').locator('body').or(page.locator('.editor-styles-wrapper'));
    await expect(canvas.getByText('Choose an event in the sidebar.')).toBeVisible({ timeout: 15000 });

    const settings = page.getByRole('button', { name: 'Settings', exact: true }).first();
    if ((await settings.getAttribute('aria-pressed')) === 'false') {
        await settings.click();
    }

    const picker = page.getByRole('combobox', { name: 'Event' });
    await picker.click();
    await picker.fill('Konzert B');
    await page.getByRole('option', { name: 'E2E Konzert B' }).click();

    await expect(canvas.locator('.wp-block-dinkycal-event .dinkycal-event-title').first()).toHaveText('E2E Konzert B', { timeout: 15000 });
});
