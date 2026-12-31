import { expectAccessible } from './support/accessibility';
import { expect, logInAsOwner, openPublicSiteAsAda, publicSite, setupSite, test, type Page } from './support/test';

const publicPages = {
    'landing page': '/',
    login: '/login',
    'forgot password': '/forgot-password',
    'reset password': '/reset-password/token?email=owner@example.com',
    guides: '/documentation',
    guide: '/documentation/guides/quick-start',
    'API reference': '/documentation/reference',
};

const projectPages = {
    home: '/',
    posts: '/posts',
    post: '/posts/1',
    roadmap: '/roadmap',
    'release notes': '/release-notes',
    testimonials: '/testimonials',
    testimonial: '/testimonials/1',
    'embedded roadmap': '/iframe/roadmap',
};

const dashboardPages = {
    dashboard: '/dashboard',
    posts: '/posts',
    'new post': '/posts/create',
    post: '/posts/1',
    'post form': '/posts/1/edit',
    'post notes': '/posts/1/notes',
    'post comments': '/posts/1/comments',
    'post votes': '/posts/1/votes',
    'kanban board': '/board',
    boards: '/boards',
    tags: '/tags',
    'new tag': '/tags/create',
    tag: '/tags/1',
    'release notes': '/release-notes',
    'new release note': '/release-notes/create',
    'release note': '/release-notes/1',
    'release note form': '/release-notes/1/edit',
    contacts: '/contacts',
    contact: '/contacts/2',
    'contact form': '/contacts/2/edit',
    'contact notes': '/contacts/2/notes',
    testimonials: '/testimonials',
    'new testimonial': '/testimonials/create',
    testimonial: '/testimonials/1',
    'pending testimonial': '/testimonials/2',
    'testimonial form': '/testimonials/1/edit',
    'project settings': '/settings/project',
    'API token settings': '/settings/api-tokens',
    'testimonial settings': '/settings/testimonials',
    'integration settings': '/settings/integrations',
    'email settings': '/settings/email',
    'widget settings': '/settings/widget',
    'webhook settings': '/settings/webhooks',
    profile: '/profile',
    'instance users': '/admin/users',
    'instance settings': '/admin/settings',
    'new project': '/onboarding/project',
};

/** Opens a page and makes sure that it is the page, not an error or a redirect. */
async function open(page: Page, url: string): Promise<void> {
    const response = await page.goto(url);

    expect(response?.status()).toBe(200);
    expect(new URL(page.url()).pathname).toBe(new URL(url, page.url()).pathname);
}

/** The dialogs of the widget open when the host page sends this message. */
async function openWidget(page: Page, path: string): Promise<void> {
    await open(page, publicSite(path));
    await page.evaluate(() => window.postMessage({ action: 'open' }, '*'));
    await expect(page.getByRole('dialog')).toBeVisible();
}

test.describe('accessibility of the public pages', () => {
    for (const [name, path] of Object.entries(publicPages)) {
        test(name, async ({ page }) => {
            await open(page, path);
            await expectAccessible(page);
        });
    }
});

test.describe('accessibility of the setup', () => {
    test('the page that asks for the token', async ({ page }) => {
        await open(page, setupSite('/setup'));
        await expect(page.getByRole('heading', { level: 1, name: 'Find the setup URL' })).toBeVisible();
        await expectAccessible(page);
    });

    test('the form for the owner account', async ({ page }) => {
        await open(page, setupSite(`/setup?token=${process.env.E2E_SETUP_TOKEN}`));
        await expect(page.getByRole('heading', { level: 1, name: 'Set up this instance' })).toBeVisible();
        await expectAccessible(page);
    });
});

test.describe('accessibility of the public site of a project', () => {
    for (const [name, path] of Object.entries(projectPages)) {
        test(name, async ({ page }) => {
            await open(page, publicSite(path));
            await expectAccessible(page);
        });
    }

    test('release note', async ({ page }) => {
        await page.goto(publicSite('/release-notes'));
        await page.getByRole('link', { name: 'Version 2.0 is out' }).click();
        await expect(page.getByRole('heading', { level: 1, name: 'Version 2.0 is out' })).toBeVisible();
        await expectAccessible(page);
    });

    test('the menu on a phone', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });
        await open(page, publicSite('/'));
        await page.getByRole('button', { name: 'Menu' }).click();
        await expect(page.getByRole('dialog', { name: 'Menu' })).toBeVisible();
        await expectAccessible(page);
    });

    test('the release notes widget', async ({ page }) => {
        await openWidget(page, '/iframe/release-notes');
        await expectAccessible(page);
    });

    test('the testimonial widget', async ({ page }) => {
        await openWidget(page, '/iframe/testimonials');
        await expectAccessible(page);
    });

    test('the forms of a contact', async ({ page }) => {
        const site = await openPublicSiteAsAda(page);

        for (const path of ['/posts', '/posts/1', '/posts/create', '/testimonials/create']) {
            await open(site, publicSite(path));
            await expectAccessible(site);
        }
    });
});

test.describe('accessibility of the dashboard', () => {
    let cookies: Awaited<ReturnType<ReturnType<Page['context']>['cookies']>>;

    // One login for all the pages. The login form has a rate limit.
    test.beforeEach(async ({ page }) => {
        if (cookies) {
            await page.context().addCookies(cookies);
        } else {
            await logInAsOwner(page);
            cookies = await page.context().cookies();
        }
    });

    for (const [name, path] of Object.entries(dashboardPages)) {
        test(name, async ({ page }) => {
            await open(page, path);
            await expectAccessible(page);
        });
    }
});
