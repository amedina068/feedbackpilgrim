import AxeBuilder from '@axe-core/playwright';
import { expect, type Page } from './test';

/**
 * The rules of WCAG 2.0, 2.1 and 2.2, level A and AA, and the best practices
 * of axe. Do not switch off a rule. If a fault must stay, name it in
 * `KnownFault` with its reason.
 */
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];

/** A desktop and a phone. */
const WIDTHS = [1280, 390];

/** One fault that stays: the axe rule, the CSS selector of the element, and why. */
export type KnownFault = { rule: string; target: string; reason: string };

/**
 * Waits for the end of the animations. axe reads a wrong color during a
 * transition. An endless animation does not count.
 */
async function waitForAnimations(page: Page): Promise<void> {
    await page.waitForFunction(() =>
        document
            .getAnimations()
            .every(
                (animation) =>
                    animation.playState !== 'running' || animation.effect?.getComputedTiming().endTime === Infinity,
            ),
    );
}

/**
 * Fails when axe finds a fault, or when the page scrolls to the side, at
 * desktop width or at phone width. The app has one dark theme and ignores the
 * color scheme of the system, so one scan for each width is enough.
 */
export async function expectAccessible(page: Page, known: KnownFault[] = []): Promise<void> {
    for (const width of WIDTHS) {
        await page.setViewportSize({ width, height: 844 });
        await waitForAnimations(page);

        // The legacy mode is 4 times faster on the API reference. It does not
        // read the frames of another origin, and these pages have none.
        const { violations } = await new AxeBuilder({ page }).setLegacyMode(true).withTags(TAGS).analyze();

        const faults = violations.flatMap(({ id, help, nodes }) =>
            nodes.map((node) => ({ rule: id, help, target: node.target.join(' '), html: node.html })),
        );
        const unknown = faults.filter(
            (fault) => !known.some(({ rule, target }) => rule === fault.rule && target === fault.target),
        );

        expect.soft(unknown, `axe faults on ${page.url()} at ${width} px`).toEqual([]);

        const scrollWidth = await page.evaluate(() => document.documentElement.scrollWidth);
        expect.soft(scrollWidth, `side scroll on ${page.url()} at ${width} px`).toBeLessThanOrEqual(width);
    }
}
