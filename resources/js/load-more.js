// Long lists arrive whole in the page (search engines and people without scripts get every row) and are shown a
// screenful at a time: a list marked data-load-more="24" keeps its first 24 rows, and a "Load more" control under it
// brings the next 24. Nothing is fetched. If the page filters the list itself (a search box, a tab, a sort), the
// first use of that control shows every row, so a filter never searches only the rows on screen.

const HELD = 'ix-more-held';

function setUp(list) {
    const step = Math.max(1, parseInt(list.dataset.loadMore, 10) || 24);
    const noun = list.dataset.loadMoreNoun || 'items';
    const rows = [...list.children];

    if (rows.length <= step) return;

    let shown = step;

    const foot = document.createElement('div');
    foot.className = 'ix-more';

    const status = document.createElement('p');
    status.className = 'ix-more__status';
    status.setAttribute('role', 'status');

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'ix-btn ix-more__btn';

    foot.append(status, button);
    list.after(foot);

    const paint = () => {
        rows.forEach((row, i) => row.classList.toggle(HELD, i >= shown));

        if (shown >= rows.length) {
            foot.remove();

            return;
        }

        const next = Math.min(step, rows.length - shown);
        status.textContent = `Showing ${shown} of ${rows.length} ${noun}`;
        button.textContent = `Load ${next} more`;
    };

    const showAll = () => {
        shown = rows.length;
        paint();
    };

    button.addEventListener('click', () => {
        const first = rows[shown];
        const from = shown;
        shown = Math.min(rows.length, shown + step);
        paint();

        // The new rows rise into place a little apart (the stylesheet leaves them still for reduced motion).
        rows.slice(from, shown).forEach((row, i) => {
            row.style.setProperty('--ix-more-i', i);
            row.classList.add('ix-more-new');
        });

        // Keyboard and screen reader users continue from the first new row, not from a button that has moved or gone.
        const target = first?.querySelector('a, button, [tabindex]') || first;
        if (target) {
            if (target === first) first.setAttribute('tabindex', '-1');
            target.focus({ preventScroll: true });
        }
    });

    // A link to a row further down (#row-id) must land on a row that is showing.
    const openHash = () => {
        const id = decodeURIComponent(window.location.hash.slice(1));
        if (!id) return;
        const at = rows.findIndex((row) => row.id === id || row.querySelector(`#${CSS.escape(id)}`));
        if (at >= shown) {
            shown = Math.min(rows.length, Math.ceil((at + 1) / step) * step);
            paint();
        }
    };

    // The page's own filters (Alpine x-show on each row) work on every row, so they end the paging.
    const scope = list.closest('[x-data]');
    if (scope) {
        const release = (event) => {
            if (foot.contains(event.target) || list.contains(event.target)) return;
            if (event.type === 'click' && !event.target.closest('button, [role="tab"]')) return;
            showAll();
            ['input', 'change', 'click'].forEach((type) => scope.removeEventListener(type, release));
        };
        ['input', 'change', 'click'].forEach((type) => scope.addEventListener(type, release));
    }

    window.addEventListener('hashchange', openHash);
    paint();
    openHash();
}

document.querySelectorAll('[data-load-more]').forEach(setUp);
