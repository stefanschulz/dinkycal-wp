import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { cleanupEvents, openNewEvent, publish, setTitle, wp } from './helpers/events';

// Testdrehbuch task 6: "mark the event as a club event" is now a tag in the standard Tags box of the editor.
test.describe.configure({ mode: 'serial' });

const TITLE = 'E2E Grillfest';

test.beforeAll(() => cleanupEvents());
test.afterAll(() => cleanupEvents());

test('an event gets the club tag in the Tags panel and shows the pill', async ({ page }) => {
    await loginAsAdmin(page);
    await openNewEvent(page);
    await setTitle(page, TITLE);
    await page.fill('#dinkycal-date_from', '2027-08-14');

    // The Tags panel sits in the document settings sidebar (WordPress 7: "Tags" token field).
    const panel = page.getByRole('button', { name: 'Tags', exact: true });
    if ((await panel.getAttribute('aria-expanded')) === 'false') {
        await panel.click();
    }
    const field = page.getByRole('combobox', { name: 'Add new Tag' }).or(page.getByLabel('Add new tag')).first();
    await field.fill('Club');
    await field.press('Enter');
    await field.fill('Open air');
    await field.press('Enter');

    await publish(page);

    const slugs = wp('post list --post_type=dinkycal_event --name=e2e-grillfest --field=ID')
        .split('\n')
        .map((id) => wp(`post term list ${id} dinkycal_tag --field=slug`))
        .join(',');
    expect(slugs.split('\n').sort()).toEqual(['open-air', 'verein']);

    await page.goto('/termine/?q=Grillfest');
    const row = page.locator('.dinkycal-event', { hasText: TITLE });
    await expect(row.locator('.dinkycal-badge--club')).toHaveText('Club');
    await expect(row.locator('.dinkycal-badge--tag-open-air')).toHaveText('Open air');
});
