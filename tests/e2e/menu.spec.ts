import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';

test('M0: the Events menu exists and the empty list renders without PHP notices', async ({ page }) => {
    await loginAsAdmin(page);

    await page.goto('/wp-admin/edit.php?post_type=dinkycal_event');

    await expect(page.locator('#adminmenu')).toContainText('Events');
    await expect(page.locator('.wrap h1')).toContainText('Events');
    await expect(page.locator('body')).not.toContainText(/Warning:|Notice:|Deprecated:|Fatal error/);

    await page.goto('/wp-admin/edit-tags.php?taxonomy=dinkycal_category&post_type=dinkycal_event');
    await expect(page.locator('#the-list')).toContainText('verein');
});
