import { execSync } from 'child_process';
import { APIRequestContext, APIResponse, expect, Page } from '@playwright/test';

export const PREFIX = 'E2E ';

const COMPOSE = 'docker compose -f .docker/docker-compose.yml run --rm -T wpcli wp';

/** Run WP-CLI inside the dev stack (local only; CI would use its own wp-env/stack). */
export function wp(command: string): string {
    return execSync(`${COMPOSE} ${command}`, { cwd: process.cwd(), encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim();
}

export function cleanupEvents(): void {
    try {
        const ids = wp(`post list --post_type=dinkycal_event --post_status=publish,draft,pending,private,future,trash --s="${PREFIX}" --format=ids`);
        if (ids) {
            wp(`post delete ${ids} --force`);
        }
    } catch {
        // nothing to clean up
    }
}

export function cleanupPages(): void {
    try {
        const ids = wp(`post list --post_type=page --post_status=publish,draft,pending,private,future,trash --s="${PREFIX}" --format=ids`);
        if (ids) {
            wp(`post delete ${ids} --force`);
        }
    } catch {
        // nothing to clean up
    }
}

export function cleanupVenues(): void {
    try {
        const ids = wp(`post list --post_type=dinkycal_venue --post_status=publish,draft,pending,private,future,trash --s="${PREFIX}" --format=ids`);
        if (ids) {
            wp(`post delete ${ids} --force`);
        }
    } catch {
        // nothing to clean up
    }
}

export function ensureVenue(title: string, address: string): void {
    const existing = wp(`post list --post_type=dinkycal_venue --post_status=publish,draft,pending,private,future,trash --title="${title}" --format=ids`);
    if (!existing) {
        wp(`post create --post_type=dinkycal_venue --post_status=publish --post_title="${title}" --porcelain`);
    }
    void address;
}

export async function openNewEvent(page: Page): Promise<void> {
    await page.goto('/wp-admin/post-new.php?post_type=dinkycal_event');
    await page.locator('#dinkycal-date_from').waitFor({ state: 'visible' });
    // A category is required for publishing.
    await page.selectOption('#dinkycal-category', { index: 1 });
}

export async function openNewVenue(page: Page): Promise<void> {
    await page.goto('/wp-admin/post-new.php?post_type=dinkycal_venue');
    await page.locator('#dinkycal-venue-address').waitFor({ state: 'visible' });
}

export async function setTitle(page: Page, title: string): Promise<void> {
    await page.locator('#title').fill(title);
}

/** Choose a venue the way an editor does: open the list, click the entry. */
export async function chooseVenue(page: Page, name: string): Promise<void> {
    await page.locator('#dinkycal-tabname-venue').click();
    await page.locator('#dinkycal-venue_search').fill(name);
    await page.getByRole('option', { name }).first().click();
}

export async function clickPublish(page: Page): Promise<void> {
    // WordPress drops the click while it is busy with a draft in the background: click until the form is sent.
    await expect(async () => {
        const sent = page.waitForRequest((request) => request.method() === 'POST' && request.url().endsWith('/wp-admin/post.php'), { timeout: 3000 });
        await page.locator('#publish').click();
        await sent;
    }).toPass({ timeout: 20000 });
    await page.waitForURL(/post\.php\?post=\d+&action=edit/);
}

export async function publish(page: Page): Promise<void> {
    await clickPublish(page);
    await expect(page.locator('#message').first()).toBeVisible({ timeout: 15000 });
}

export async function update(page: Page): Promise<void> {
    await publish(page);
}

export async function listRow(page: Page, title: string, view = 'all') {
    await page.goto(`/wp-admin/edit.php?post_type=dinkycal_event&dinkycal_view=${view}&s=${encodeURIComponent(PREFIX)}`);
    return page.locator('#the-list tr', { hasText: title });
}

/**
 * GET without a browser. Node does not resolve *.localhost, so the request goes to the published port of the
 * dev stack (E2E_API_URL, default http://127.0.0.1:8093) with the site's Host header.
 */
export async function apiGet(request: APIRequestContext, path: string, headers: Record<string, string> = {}): Promise<APIResponse> {
    const base = process.env.E2E_API_URL ?? 'http://127.0.0.1:8093';
    const host = new URL(process.env.E2E_BASE_URL ?? 'http://dinkycal-wp.localhost').host;

    return request.get(base + path, { headers: { Host: host, ...headers }, maxRedirects: 0 });
}

/** Remove the files of the plugin's transfer folder in the dev stack (uploads, exports saved on the server). */
export function cleanupTransferFolder(): void {
    try {
        execSync('docker compose -f .docker/docker-compose.yml exec -T wordpress sh -c "rm -f /var/www/html/wp-content/uploads/dinkycal-transfer/*.json /var/www/html/wp-content/uploads/dinkycal-transfer/*.zip /var/www/html/wp-content/uploads/dinkycal-transfer/*.ics"', {
            cwd: process.cwd(),
            stdio: 'ignore',
        });
    } catch {
        // nothing to clean up
    }
}
