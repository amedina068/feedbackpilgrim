import { expect, logInAsOwner, test, type Page } from './support/test';

const title = 'Dark mode for the dashboard';

/** The column of the board that has this stage name as its heading. */
function column(page: Page, stage: string) {
    return page.locator('section').filter({ has: page.getByRole('heading', { name: stage, exact: true }) });
}

test('the board shows the stages and their posts', async ({ page }) => {
    await logInAsOwner(page);
    await page.goto('/board');

    for (const stage of ['Open', 'Under Review', 'Planned', 'In Progress', 'Complete', 'Closed']) {
        await expect(column(page, stage)).toBeVisible();
    }

    await expect(column(page, 'Open').getByRole('link', { name: title })).toBeVisible();
});

test('the owner drags a post to another stage', async ({ page }) => {
    await logInAsOwner(page);
    await page.goto('/board');

    const post = page.getByRole('link', { name: title });
    const saved = page.waitForResponse((response) => /\/posts\/\d+\/stage$/.test(response.url()));

    // Take the card by its text. The browser drags a link as a URL.
    await column(page, 'Open')
        .getByText('The dashboard is too bright at night.')
        .dragTo(column(page, 'Under Review').getByRole('list'));

    expect((await saved).status()).toBe(200);
    await expect(column(page, 'Under Review').getByRole('link', { name: title })).toBeVisible();

    await page.reload();

    await expect(column(page, 'Under Review').getByRole('link', { name: title })).toBeVisible();
    await expect(post).toHaveCount(1);
});
