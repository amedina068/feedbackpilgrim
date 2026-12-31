import { clickAndWaitForLoad, expect, logInAsOwner, publicSite, test, type Page } from './support/test';

/** Makes a post as the owner and returns its path. */
async function createPost(page: Page, title: string): Promise<string> {
    await page.goto('/posts/create');
    await page.getByLabel('Contact').selectOption({ label: 'ada@example.com' });
    await page.getByLabel('Title').fill(title);
    await page.getByLabel('Content').fill('A post for the menu tests.');
    await clickAndWaitForLoad(page, page.getByRole('button', { name: 'Save' }));

    return new URL(page.url()).pathname;
}

/** Selects an item of the open menu with a click, or with its first letters and Enter. */
async function select(page: Page, name: string, device: 'mouse' | 'keyboard'): Promise<void> {
    const loaded = page.waitForEvent('load', { timeout: 10_000 });
    const item = page.getByRole('menuitem', { name });

    await expect(item).toBeVisible();

    if (device === 'mouse') {
        await item.click();
    } else {
        await page.keyboard.type(name.slice(0, 4));
        await page.keyboard.press('Enter');
    }

    await loaded;
}

/** The path of the post that a test published. */
let published: string | null = null;

// The public home page shows the last five posts, and other tests read it. This
// also runs after a failed test, and it does not use the menu.
test.afterEach(async ({ page }) => {
    if (published === null) {
        return;
    }

    await page.goto(published);
    published = null;

    const unpublish = page.getByRole('button', { name: 'Unpublish' });

    if (await unpublish.isVisible()) {
        await clickAndWaitForLoad(page, unpublish);
    }
});

for (const device of ['mouse', 'keyboard'] as const) {
    /** Opens the menu that has this button. */
    const open = async (page: Page, button: string) => {
        const opener = page.getByRole('button', { name: button });

        await (device === 'mouse' ? opener.click() : opener.press('Enter'));
    };

    test(`the menu of a post changes the status with the ${device}`, async ({ page }) => {
        await logInAsOwner(page);
        const path = await createPost(page, `Status with the ${device}`);

        for (const [stage, badge] of [['In Progress', 'In Progress'], ['Complete', 'Completed']]) {
            await open(page, 'Open options');
            await select(page, stage, device);

            // A new load shows the saved status.
            await page.goto(path);
            await expect(page.getByText(badge, { exact: true }).and(page.locator(':visible'))).toBeVisible();
        }
    });

    test(`the menu of a post archives it with the ${device}`, async ({ page }) => {
        const title = `Archive with the ${device}`;

        await logInAsOwner(page);
        const path = await createPost(page, title);

        await open(page, 'Open options');
        await select(page, 'Archive', device);
        await page.goto('/posts');
        await expect(page.getByRole('heading', { name: title })).toHaveCount(0);

        await page.goto(path);
        await open(page, 'Open options');
        await select(page, 'Unarchive', device);
        await page.goto('/posts');
        await expect(page.getByRole('heading', { name: title })).toBeVisible();
    });

    test(`a guest shows the completed posts with the ${device}`, async ({ page }) => {
        const title = `Completed with the ${device}`;

        await logInAsOwner(page);
        const path = await createPost(page, title);
        published = path;
        await clickAndWaitForLoad(page, page.getByRole('button', { name: 'Publish' }));
        await page.goto(path);
        await open(page, 'Open options');
        await select(page, 'Complete', device);

        const post = page.getByRole('link', { name: title });

        await page.goto(publicSite('/posts'));
        await expect(page.getByRole('heading', { level: 1, name: 'Posts' })).toBeVisible();
        await expect(post).toHaveCount(0);

        await open(page, 'Newest');
        await select(page, 'Show completed', device);
        await expect(post).toBeVisible();

        // A sort keeps the completed posts in the list, and the filter keeps the sort.
        await open(page, 'Newest');
        await select(page, 'Oldest', device);
        await expect(post).toBeVisible();

        await open(page, 'Oldest');
        await select(page, 'Hide completed', device);
        await expect(post).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Oldest' })).toBeVisible();
    });
}
