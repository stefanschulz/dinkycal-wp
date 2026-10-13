import { defineConfig } from '@playwright/test';

/**
 * Runs against the live Docker dev stack (.docker/docker-compose.yml), not a server Playwright
 * starts itself. Same approach as the Vote Flow Manager suite this setup is modeled on.
 * Override the host with E2E_BASE_URL (e.g. http://localhost:8093); WordPress' siteurl/home must match it.
 */
export default defineConfig({
    testDir: 'tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: 'list',
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://dinkycal-wp.localhost',
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: { browserName: 'chromium' },
        },
    ],
});
