import { clickAndWaitForLoad, expect, logInAsOwner, publicSite, test, type Locator, type Page } from './support/test';

const width = 360;

test.use({ viewport: { width, height: 740 }, hasTouch: true });

test.beforeEach(async ({ page }) => {
    await logInAsOwner(page);
});

/** Fails when the page is wider than the screen. */
async function expectNoSideScroll(page: Page): Promise<void> {
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
}

/** Fails when the text goes out of the box of its element. */
async function expectTextFits(element: Locator): Promise<void> {
    const overflow = await element.evaluate((node) => node.scrollWidth - node.clientWidth);

    expect(overflow).toBeLessThanOrEqual(0);
}

test('a tap on a tag name checks that tag', async ({ page }) => {
    for (const name of ['UI', 'Documentation']) {
        await page.goto('/tags/create');
        await page.locator('input[name="title"]').fill(name);
        await clickAndWaitForLoad(page, page.getByRole('button', { name: 'Save' }));
    }

    for (const form of ['/posts/create', '/posts/1/edit']) {
        await page.goto(form);

        for (const name of ['Integrations', 'UI', 'Documentation']) {
            const checkbox = page.getByRole('checkbox', { name, exact: true });
            const label = page.locator('label').filter({ hasText: new RegExp(`^${name}$`) });
            const wasChecked = await checkbox.isChecked();
            const box = await label.boundingBox();

            // The end of the name. The next checkbox must not cover it.
            await label.tap({ position: { x: box!.width - 2, y: box!.height / 2 } });
            await expect(checkbox).toBeChecked({ checked: !wasChecked });
        }
    }
});

test('a long title and a long URL wrap', async ({ page }) => {
    const title = 'abcdefghij'.repeat(14);

    await page.goto('/posts/create');
    await page.getByLabel('Contact').selectOption({ label: 'ada@example.com' });
    await page.getByLabel('Title').fill(title);
    await page.getByLabel('Content').fill(`https://example.com/${'path'.repeat(50)}`);
    await clickAndWaitForLoad(page, page.getByRole('button', { name: 'Save' }));

    const path = new URL(page.url()).pathname;

    await expectTextFits(page.getByRole('heading', { level: 1, name: title }));
    await expect(page.getByRole('link', { name: 'Edit', exact: true })).toBeInViewport({ ratio: 1 });
    await expectNoSideScroll(page);

    await clickAndWaitForLoad(page, page.getByRole('button', { name: 'Publish' }));

    await page.goto('/posts');
    await expectTextFits(page.getByRole('heading', { name: title }));

    for (const publicPath of ['/posts', path]) {
        await page.goto(publicSite(publicPath));
        await expect(page.getByRole('heading', { name: title })).toBeVisible();
        await expectNoSideScroll(page);
    }
});
