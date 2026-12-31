/**
 * Puts the code blocks that scroll to the side in the tab order. Without a
 * tab stop, a keyboard user of Safari cannot read the end of a long line.
 *
 * highlight.js makes the <code> element scroll, and Tailwind makes the <pre>
 * element scroll, so the function reads both. A block can start or stop to
 * scroll when the window changes its width or a tab shows it.
 */
export function watchScrollableCode(root = document) {
    const observer = new ResizeObserver((entries) => {
        entries.forEach(({ target }) => {
            if (target.scrollWidth > target.clientWidth) {
                target.tabIndex = 0
            } else {
                target.removeAttribute('tabindex')
            }
        })
    })

    root.querySelectorAll('pre, pre code').forEach((element) => observer.observe(element))
}
