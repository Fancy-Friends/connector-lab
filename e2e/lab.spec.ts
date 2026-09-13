import { expect, test, type Page } from '@playwright/test';

/**
 * End to end, in a real browser, against the hosted lab.
 *
 * Every assertion here was first made by hand with a browser open, and each one
 * caught something the PHP suite could not: a migration that had never run
 * against the live database, a flash that never reached Inertia's props, a
 * proposal that imported cleanly and died on Run. Committing them is what turns
 * "I checked" into "it is checked".
 *
 * The suite is TOLERANT of accumulated state — flows, runs and proposals from
 * earlier passes stay in the database — so it asserts "at least" where an
 * earlier pass could have left more, and never "exactly one".
 */

const NAV = ['Dashboard', 'Flows', 'Runs', 'Overseer', 'Lanes', 'Catalogue', 'Docs'];

async function expectLabShell(page: Page) {
    const nav = page.getByRole('navigation', { name: 'Lab' });
    await expect(nav).toBeVisible();
    for (const label of NAV) {
        await expect(nav.getByRole('link', { name: label, exact: true })).toBeVisible();
    }
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
}

test.describe('the lab shell', () => {
    for (const path of ['/dashboard', '/flows', '/runs', '/overseer', '/lanes', '/catalogue', '/docs']) {
        test(`${path} renders inside the one navigation`, async ({ page }) => {
            await page.goto(path);
            await expectLabShell(page);
        });
    }
});

test.describe('flows', () => {
    test('a flow created from the parity graph opens in the editor with its three nodes', async ({ page }) => {
        await page.goto('/flows');
        await page.locator('#new-flow-0001-stripe-customer-fake').click();

        await expect(page).toHaveURL(/\/flows\/\d+$/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Stripe customer (fake)');
        await expect(page.getByText('3 nodes · 2 edges')).toBeVisible();

        // The connector kinds are in the palette — the generated registry did
        // its job. One from each end of the alphabet.
        await expect(page.getByRole('button', { name: /Stripe customer/ }).first()).toBeVisible();
        await expect(page.getByRole('button', { name: /YouTube playlist item/ }).first()).toBeVisible();
    });

    test('check parity names every lane, its engine and its version', async ({ page }) => {
        await page.goto('/flows');
        await page.locator('#new-flow-0001-stripe-customer-fake').click();
        await expect(page).toHaveURL(/\/flows\/\d+$/);

        await page.locator('#check-parity').click();
        await expect(page.getByText(/lane\(s\) compared/)).toBeVisible();

        const panel = page.getByRole('alert').filter({ hasText: /graph [0-9a-f]{12}/ });
        await expect(panel).toBeVisible();
        await expect(panel.getByText(/particle-academy\/fancy-flow-php \d+\.\d+\.\d+/)).toBeVisible();
        await expect(panel.getByText(/@particle-academy\/fancy-flow \d+\.\d+\.\d+/)).toBeVisible();
        // The declared gap is on the page, in the engine's own words — never a
        // lane silently missing from the list. Anchored: the Python engine is
        // plain `fancy-flow`, which is also the tail of Node's package name.
        await expect(panel.getByText(/^fancy-flow \d+\.\d+\.\d+/)).toBeVisible();
    });

    test('run queues a durable run that completes through the worker', async ({ page }) => {
        await page.goto('/flows');
        await page.locator('#new-flow-0001-stripe-customer-fake').click();
        await expect(page).toHaveURL(/\/flows\/\d+$/);

        await page.locator('#run-flow').click();
        await expect(page).toHaveURL(/\/runs\/\d+$/);

        // The worker is a separate process. Reload until it has carried the run
        // to a terminal state, and refuse to call "still pending" a pass.
        await expect
            .poll(
                async () => {
                    await page.reload();
                    const status = await page.locator('main').getByText(/^(pending|running|completed|failed)$/).first().textContent();
                    return status?.trim();
                },
                { timeout: 60_000, intervals: [1_000, 2_000, 3_000] },
            )
            .toBe('completed');

        // The terminal node published the golden's authored anchor — a literal
        // in the provider's faker fixture that no engine could fabricate.
        await expect(page.getByText('cus_fake_abaeeb55ae4a').first()).toBeVisible();
        await expect(page.getByText('1767225600').first()).toBeVisible();
        await expect(page.getByText('did not run')).toHaveCount(0);
    });

    test('the runs index lists it, newest first', async ({ page }) => {
        await page.goto('/runs');
        await expectLabShell(page);
        await expect(page.getByRole('link', { name: /^run_[0-9a-f]+$/ }).first()).toBeVisible();
    });
});

test.describe('the overseer', () => {
    /**
     * A planning pass is QUEUED, not run in the request: the worker designs the
     * proposals and the page polls every two seconds while a batch is queued or
     * running. So the thing to wait for is the newest batch settling, and the
     * button re-enabling is the page saying nothing is in flight any more.
     */
    async function designAndAwait(page: Page) {
        await page.goto('/overseer');
        await page.locator('#plan-proposals').click();
        await expect(page.getByText('Planning pass queued. The page refreshes as it runs.')).toBeVisible();

        const batch = page.locator('li[id^="batch-"]').first();
        await expect(batch.getByText('done', { exact: true })).toBeVisible({ timeout: 60_000 });
        await expect(page.locator('#plan-proposals')).toBeEnabled();

        return batch;
    }

    test('designs a runnable proposal for every connector action, and says what it did not', async ({ page }) => {
        const batch = await designAndAwait(page);

        const designed = Number((await batch.textContent())?.match(/(\d+) proposals?/)?.[1] ?? 0);
        expect(designed).toBeGreaterThanOrEqual(20);
        await expect(batch.getByText(/coverage · spec/)).toBeVisible();

        // Every tool it may use is free and read-only, rendered rather than
        // documented.
        for (const tool of ['describe_connectors', 'describe_kind', 'describe_goldens', 'describe_lanes']) {
            await expect(page.getByText(tool, { exact: true })).toBeVisible();
        }

        // A rationale says what a run proves AND what it does not.
        await expect(page.getByText('A workflow completing is not a connector working.').first()).toBeVisible();
    });

    test('accepting a proposal is what creates the flow', async ({ page }) => {
        await designAndAwait(page);

        const accept = page.locator('button[id^="accept-"]').first();
        const title = await accept.locator('xpath=ancestor::li[1]').locator('span').first().textContent();
        await accept.click();

        await expect(page).toHaveURL(/\/flows\/\d+$/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(title?.trim() ?? /fake/);
    });

    test('rejecting records the reason', async ({ page }) => {
        await designAndAwait(page);

        const reject = page.locator('button[id^="reject-"]').first();
        const id = (await reject.getAttribute('id'))!.replace('reject-', '');
        await reject.click();
        await page.locator(`#reason-${id}`).fill('covered by the parity suite already');
        await page.locator(`#confirm-reject-${id}`).click();

        await expect(page.getByText('Rejected: covered by the parity suite already').first()).toBeVisible();
    });
});

test.describe('lanes', () => {
    test('shows three engines with versions, and declares the gap rather than hiding it', async ({ page }) => {
        await page.goto('/lanes');
        await expectLabShell(page);

        // Each lane's card carries its engine version. Scoped to the card: the
        // recent-runs table below repeats a version per row, so a page-wide
        // count says how many runs there have been, not how many lanes.
        for (const language of ['PHP', 'Node', 'Python']) {
            const heading = page.getByRole('heading', { level: 2, name: language });
            await expect(heading).toBeVisible();
            await expect(heading.locator('xpath=ancestor::div[2]').getByText(/^\d+\.\d+\.\d+$/)).toBeVisible();
        }

        // Declared, not skipped — the same constant the parity suite reads. The
        // sentence is the callout's accessible NAME, not its text.
        await expect(page.getByRole('alert', { name: /parity is unproven — declared, not skipped/ })).toBeVisible();
        await expect(page.getByText(/Closed by:/)).toBeVisible();
    });
});
