import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { cleanupEvents, wp } from './helpers/events';

// M8 acceptance: the "Schallwende" skin in light and dark at 360, 768 and 1280 px.
test.describe.configure({ mode: 'serial' });

const WIDTHS = [360, 768, 1280];

test.beforeAll(() => {
    cleanupEvents();
    wp('eval-file /repo/tests/e2e/seed-frontend.php');
    wp('option patch insert dinkycal_settings skin schallwende');
});

test.afterAll(() => {
    wp('option patch insert dinkycal_settings skin none');
    cleanupEvents();
});

for (const scheme of ['light', 'dark'] as const) {
    for (const width of WIDTHS) {
        test(`list and detail page pass axe with the skin (${scheme}, ${width} px)`, async ({ browser }) => {
            const context = await browser.newContext({ colorScheme: scheme, viewport: { width, height: 900 } });
            const page = await context.newPage();
            const external: string[] = [];
            page.on('request', (request) => {
                const url = new URL(request.url());
                if (url.protocol.startsWith('http') && !['dinkycal-wp.localhost', 'localhost'].includes(url.hostname)) {
                    external.push(request.url());
                }
            });

            for (const path of ['/termine/', '/termine/e2e-detail/']) {
                await page.goto(`http://dinkycal-wp.localhost${path}`);
                await expect(page.locator('link[href*="skin-schallwende.css"]')).toHaveCount(1);

                if (scheme === 'dark') {
                    // Stand-in for a dark theme: it sets data-theme and paints its own dark page.
                    await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'dark'));
                    await page.addStyleTag({ content: 'body,.wp-site-blocks{background:#06131b !important;color:#e6f1f6 !important} a{color:#6fd3f0}' });
                }

                const wide = await page.evaluate(() =>
                    [...document.querySelectorAll('body *')]
                        .filter((e) => e.getBoundingClientRect().right > document.documentElement.clientWidth + 0.5)
                        .map((e) => `${e.tagName}.${e.className} ${Math.round(e.getBoundingClientRect().right)}`)
                );
                expect(wide, `${path} must not scroll sideways`).toEqual([]);

                const results = await new AxeBuilder({ page }).include('.dinkycal-events, .dinkycal-event-single').withTags(['wcag2a', 'wcag2aa', 'wcag21aa']).analyze();
                expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
            }

            expect(external).toEqual([]);
            await context.close();
        });
    }
}

test('the skin is off by default', async ({ page }) => {
    wp('option patch insert dinkycal_settings skin none');
    await page.goto('/termine/');
    await expect(page.locator('link[href*="skin-schallwende.css"]')).toHaveCount(0);
    wp('option patch insert dinkycal_settings skin schallwende');
});
