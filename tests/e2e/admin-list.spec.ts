import { expect, test } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';

// The filter row of the event list wraps cleanly: gaps between the rows, the date range never breaks apart.
for (const width of [1400, 800, 500, 360]) {
    test(`filter row at ${width} px: date range stays together and rows have a gap`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await loginAsAdmin(page);
        await page.goto('/wp-admin/edit.php?post_type=dinkycal_event');

        const tops = await page.evaluate(() =>
            ['label[for="dinkycal-filter-from"]', '#dinkycal-filter-from', 'label[for="dinkycal-filter-to"]', '#dinkycal-filter-to'].map((selector) => {
                const box = document.querySelector(selector)?.getBoundingClientRect();
                return box ? Math.round(box.top + box.height / 2) : -1;
            })
        );
        expect(Math.max(...tops) - Math.min(...tops), 'From, date, to, date sit on one line').toBeLessThanOrEqual(12);

        // Vertical gap between bulk actions and the filter row (when they are stacked) and between filter lines.
        const gaps = await page.evaluate(() => {
            const items = [...document.querySelectorAll('.tablenav.top .actions > *')]
                .map((element) => element.getBoundingClientRect())
                .filter((box) => box.width > 0 && box.height > 0);
            const rows: { top: number; bottom: number }[] = [];
            for (const box of items) {
                const row = rows.find((candidate) => Math.abs(candidate.top - box.top) < 6 || (box.top < candidate.bottom && box.bottom > candidate.top));
                if (row) {
                    row.top = Math.min(row.top, box.top);
                    row.bottom = Math.max(row.bottom, box.bottom);
                } else {
                    rows.push({ top: box.top, bottom: box.bottom });
                }
            }
            rows.sort((a, b) => a.top - b.top);
            return rows.slice(1).map((row, index) => Math.round(row.top - rows[index].bottom));
        });
        for (const gap of gaps) {
            expect(gap).toBeGreaterThanOrEqual(4);
        }
    });
}
