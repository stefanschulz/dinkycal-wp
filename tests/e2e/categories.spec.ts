import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { wp } from './helpers/events';

// Categories and tags behave like events and venues: the list with a button, the add form on a page of its own.
const SCREENS = [
    { taxonomy: 'dinkycal_category', add: 'Add New Category', back: '← All categories', name: 'E2E Kategorie' },
    { taxonomy: 'dinkycal_tag', add: 'Add New Tag', back: '← All tags', name: 'E2E Schlagwort' },
];

test.afterAll(() => {
    for (const { taxonomy, name } of SCREENS) {
        try {
            const id = wp(`term list ${taxonomy} --name="${name}" --field=term_id`);
            if (id) {
                wp(`term delete ${taxonomy} ${id}`);
            }
        } catch {
            // already gone
        }
    }
});

for (const { taxonomy, add, back, name } of SCREENS) {
    const LIST = `/wp-admin/edit-tags.php?taxonomy=${taxonomy}&post_type=dinkycal_event`;

    test.describe(taxonomy, () => {
        test.describe.configure({ mode: 'serial' });

        test('the list shows an add button and no form', async ({ page }) => {
            await loginAsAdmin(page);
            await page.goto(LIST);

            await expect(page.getByRole('link', { name: add })).toBeVisible();
            await expect(page.locator('#addtag')).toBeHidden();
            await expect(page.locator('#the-list')).toBeVisible();
        });

        test('the button opens a page with the form only; saving returns to the list', async ({ page }) => {
            await loginAsAdmin(page);
            await page.goto(LIST);
            await page.getByRole('link', { name: add }).click();

            await expect(page).toHaveURL(/dinkycal_add=1/);
            await expect(page.getByRole('heading', { level: 1, name: add })).toBeVisible();
            await expect(page.locator('#addtag')).toBeVisible();
            await expect(page.locator('#the-list')).toBeHidden();

            await page.locator('#tag-name').fill(name);
            await page.locator('#submit').click();

            await expect(page).toHaveURL(new RegExp('edit-tags[.]php[?]taxonomy=' + taxonomy));
            await expect(page).not.toHaveURL(/dinkycal_add/);
            await expect(page.locator('#the-list')).toContainText(name);
            await expect(page.locator('#addtag')).toBeHidden();
        });

        test('the back link leads to the list', async ({ page }) => {
            await loginAsAdmin(page);
            await page.goto(`${LIST}&dinkycal_add=1`);
            await page.getByRole('link', { name: back }).click();

            await expect(page.locator('#the-list')).toBeVisible();
        });
    });
}

test('deleting a category warns about the events left without one', async ({ page }) => {
    const term = wp('term create dinkycal_category "E2E Delete me" --porcelain');
    const event = wp('post create --post_type=dinkycal_event --post_status=publish --post_title="E2E Without category" --porcelain');
    wp(`post term set ${event} dinkycal_category ${term} --by=id`);

    try {
        await loginAsAdmin(page);
        await page.goto('/wp-admin/edit-tags.php?taxonomy=dinkycal_category&post_type=dinkycal_event');
        await expect(page.locator('.dinkycal-delete-hint')).toBeVisible();

        page.on('dialog', (dialog) => dialog.accept());
        const row = page.locator(`#tag-${term}`);
        await row.hover();
        await row.locator('a.delete-tag').click();

        await expect(page.locator('.dinkycal-notice')).toContainText('1 published event now has no category');
    } finally {
        wp(`post delete ${event} --force`);
    }
});
