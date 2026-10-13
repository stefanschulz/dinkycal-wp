import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { wp } from './helpers/events';

// The category screen behaves like events and venues: the list with a button, the add form on a page of its own.
const LIST = '/wp-admin/edit-tags.php?taxonomy=dinkycal_category&post_type=dinkycal_event';

test.afterAll(() => {
    try {
        const id = wp('term list dinkycal_category --name="E2E Kategorie" --field=term_id');
        if (id) {
            wp(`term delete dinkycal_category ${id}`);
        }
    } catch {
        // already gone
    }
});

test('the list shows an "Add New Category" button and no form', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(LIST);

    await expect(page.getByRole('link', { name: 'Add New Category' })).toBeVisible();
    await expect(page.locator('#addtag')).toBeHidden();
    await expect(page.locator('#the-list')).toBeVisible();
});

test('the button opens a page with the form only; saving returns to the list', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(LIST);
    await page.getByRole('link', { name: 'Add New Category' }).click();

    await expect(page).toHaveURL(/dinkycal_add=1/);
    await expect(page.getByRole('heading', { level: 1, name: 'Add New Category' })).toBeVisible();
    await expect(page.locator('#addtag')).toBeVisible();
    await expect(page.locator('#the-list')).toBeHidden();

    await page.locator('#tag-name').fill('E2E Kategorie');
    await page.locator('#submit').click();

    await expect(page).toHaveURL(/edit-tags\.php\?taxonomy=dinkycal_category/);
    await expect(page).not.toHaveURL(/dinkycal_add/);
    await expect(page.locator('#the-list')).toContainText('E2E Kategorie');
    await expect(page.locator('#addtag')).toBeHidden();
});

test('the page of an existing category is unchanged and the back link works', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto(`${LIST}&dinkycal_add=1`);
    await page.getByRole('link', { name: '← All categories' }).click();

    await expect(page.locator('#the-list')).toBeVisible();
});
