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

test('the order of a column stays after a new load', async ({ page }) => {
    await logInAsOwner(page);
    await page.goto('/board');

    const target = column(page, 'Under Review');
    const titles = target.getByRole('listitem').getByRole('link');
    const saved = page.waitForResponse((response) => /\/posts\/\d+\/stage$/.test(response.url()));

    // The column has the post of the last test. Drop at its lower part.
    await column(page, 'Open')
        .getByText('We send a monthly report to our board.')
        .dragTo(target.getByRole('list'), { targetPosition: { x: 40, y: 110 } });

    expect((await saved).status()).toBe(200);
    await expect(titles).toHaveText([title, 'Export the posts to CSV']);

    await page.reload();

    await expect(titles).toHaveText([title, 'Export the posts to CSV']);
});

test('moves at the same time give each post its own place', async ({ page }) => {
    await logInAsOwner(page);
    await page.goto('/board');

    // The seeder makes the posts 1 to 3 and the stages of the first project.
    const orders = await page.evaluate(async () => {
        const planned = 3;
        const { axios } = window as any;
        const move = (post: number) => axios.patch(`/posts/${post}/stage`, { stage_id: planned, position: 0 });
        const answers = await Promise.all([1, 2, 3].map(move));

        return answers.map(({ data }) =>
            data.data.find((stage: any) => stage.id === planned).posts.map((post: any) => post.stage_position),
        );
    });

    // The answer of the last move has the three posts.
    expect(orders).toContainEqual([0, 1, 2]);
});
