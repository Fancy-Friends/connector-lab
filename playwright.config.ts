import { defineConfig } from '@playwright/test';

/**
 * The browser suite, against the HOSTED lab.
 *
 * `LAB_URL` defaults to https://ff.gen — the real site, served by Genie, with the
 * real worker behind it. Not a dev server the tests start themselves: the goal's
 * bar is "fully functional, browser-confirmed", and a run that completes only
 * because the test process happened to run the queue inline would confirm a
 * different system from the one people use.
 *
 * Serial on purpose. The tests share one database and one queue worker, and
 * "Design proposals" runs 28 fake-mode graphs; two of those in parallel would
 * be measuring contention rather than the lab.
 */
export default defineConfig({
    testDir: './e2e',
    timeout: 90_000,
    expect: { timeout: 15_000 },
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    use: {
        baseURL: process.env.LAB_URL ?? 'https://ff.gen',
        // Genie's local CA signs `.gen`; the bundled Chromium does not trust it.
        ignoreHTTPSErrors: true,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
});
