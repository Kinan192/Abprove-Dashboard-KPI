import { $, $$ } from './ui';

/**
 * Guide page: the search box filters sections and questions by their text, and the table of contents marks the
 * section being read.
 */
export function initGuide() {
    const root = $('[data-guide]');
    if (!root) return;
    const sections = $$('[data-guide-section]', root),
        search = $('[data-guide-search]', root),
        normalize = (value) => value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    const toc = (id) => $(`[data-guide-toc="${id}"]`, root);
    search?.addEventListener('input', () => {
        const words = normalize(search.value).split(/\s+/).filter(Boolean);
        const matches = (el) => words.every((w) => normalize(el.textContent).includes(w));
        let shown = 0;
        for (const section of sections) {
            const faqs = $$('[data-guide-faq]', section);
            let visible;
            if (faqs.length) {
                // Questions are filtered one by one; the block stays while one of them matches.
                faqs.forEach((faq) => {
                    faq.hidden = words.length > 0 && !matches(faq);
                    faq.open = words.length > 0 && !faq.hidden;
                });
                visible = !words.length || faqs.some((faq) => !faq.hidden);
            } else visible = !words.length || matches(section);
            section.hidden = !visible;
            const item = toc(section.id);
            if (item) item.hidden = !visible;
            if (visible) shown++;
        }
        $('[data-guide-flow]', root).hidden = words.length > 0;
        $('[data-guide-empty]', root).hidden = shown > 0;
    });
    const links = $$('[data-guide-toc] a', root),
        mark = (id) => links.forEach((a) => a.setAttribute('aria-current', String(a.getAttribute('href') === `#${id}`)));
    // The section being read is the last one whose heading has passed the top bar (the page scrolls inside the
    // main area, so scroll events are caught on the way down).
    // A click marks its own section: the last sections cannot scroll up to the top bar.
    let timer = 0,
        chosen = null;
    const spy = () => {
        timer = 0;
        if (chosen) return;
        const visible = sections.filter((s) => !s.hidden);
        const current = visible.filter((s) => s.getBoundingClientRect().top <= 160).at(-1) || visible[0];
        if (current) mark(current.id);
    };
    document.addEventListener('scroll', () => (timer ||= setTimeout(spy, 80)), { capture: true, passive: true });
    // Scrolling by hand releases the section chosen from the table of contents.
    document.addEventListener('wheel', () => (chosen = null), { passive: true });
    document.addEventListener('touchmove', () => (chosen = null), { passive: true });
    document.addEventListener('keydown', (e) => {
        if (['PageDown', 'PageUp', 'ArrowDown', 'ArrowUp', 'Home', 'End', ' '].includes(e.key) && !e.target.closest('input, textarea, select'))
            chosen = null;
    });
    links.forEach((a) =>
        a.addEventListener('click', () => {
            chosen = a.getAttribute('href').slice(1);
            mark(chosen);
        }),
    );
    if (location.hash && links.some((a) => a.getAttribute('href') === location.hash)) {
        chosen = location.hash.slice(1);
        mark(chosen);
    } else spy();
}
