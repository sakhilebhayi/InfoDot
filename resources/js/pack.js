// A business pack's route: tick a step when it is done and the page keeps count. The ticks live in this browser only (nothing is sent),
// and the page reads fine without this file: every step shows, the rail's counter stays hidden.
const route = document.querySelector('[data-route]');

if (route) {
    const key = `ix-pack-${route.dataset.route}`;
    const boxes = [...route.querySelectorAll('[data-step-done]')];
    const total = boxes.length;
    const read = () => {
        try { return new Set(JSON.parse(window.localStorage.getItem(key) || '[]')); } catch { return new Set(); }
    };
    const write = (set) => {
        try { window.localStorage.setItem(key, JSON.stringify([...set])); } catch { /* private window: the ticks last for this visit */ }
    };
    const done = read();

    const paint = () => {
        const n = boxes.filter((b) => b.checked).length;
        route.querySelectorAll('[data-count]').forEach((el) => { el.textContent = String(n); });
        route.querySelectorAll('[data-bar]').forEach((el) => {
            el.style.setProperty('--p', total ? `${Math.round((n / total) * 100)}%` : '0%');
            el.setAttribute('aria-valuenow', String(n));
        });
        route.classList.toggle('is-complete', total > 0 && n === total);
        // a line under the bar says where the person stands
        const left = total - n;
        route.querySelectorAll('[data-cheer]').forEach((el) => {
            el.textContent = n === 0 ? 'Start with step 1.' : left === 0 ? 'Every step is ticked.' : `${left} ${left === 1 ? 'step' : 'steps'} to go.`;
        });
        // the next step to do is the one the rail's button points at
        const next = boxes.find((b) => !b.checked);
        // the button at the top of the page carries on where the person stopped
        document.querySelectorAll('[data-head-next]').forEach((a) => {
            const label = a.querySelector('[data-head-next-label]');
            if (!next) { a.setAttribute('href', '#plan'); label.textContent = 'Route done: see your first R1 000'; return; }
            const step = next.closest('[data-step]');
            a.setAttribute('href', `#${step.id}`);
            label.textContent = n === 0 ? 'Start at step 1' : `Carry on at step ${step.dataset.step}`;
        });
        route.querySelectorAll('[data-next]').forEach((a) => {
            if (!next) { a.hidden = true; return; }
            a.hidden = false;
            a.setAttribute('href', `#${next.closest('[data-step]').id}`);
            a.querySelector('[data-next-n]').textContent = next.closest('[data-step]').dataset.step;
        });
    };

    boxes.forEach((box) => {
        const step = box.closest('[data-step]');
        box.checked = done.has(Number(step.dataset.step));
        step.classList.toggle('is-done', box.checked);
        box.addEventListener('change', () => {
            step.classList.toggle('is-done', box.checked);
            step.classList.toggle('is-fresh', box.checked);
            box.checked ? done.add(Number(step.dataset.step)) : done.delete(Number(step.dataset.step));
            write(done);
            paint();
        });
    });
    route.classList.add('has-js');
    paint();

    // the rail follows the part of the pack on screen
    const links = new Map([...route.querySelectorAll('[data-rail-to]')].map((a) => [a.dataset.railTo, a]));
    if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver((entries) => {
            entries.forEach((e) => {
                if (!e.isIntersecting) return;
                links.forEach((a) => a.removeAttribute('aria-current'));
                links.get(e.target.id)?.setAttribute('aria-current', 'true');
            });
        }, { rootMargin: '-35% 0px -55% 0px' });
        links.forEach((_, id) => { const el = document.getElementById(id); if (el) io.observe(el); });
    }

    // copy the message to send
    route.querySelectorAll('[data-copy-text]').forEach((btn) => {
        btn.hidden = false;
        btn.addEventListener('click', async () => {
            const label = btn.querySelector('[data-copy-label]');
            try {
                await navigator.clipboard.writeText(document.getElementById(btn.dataset.copyText).innerText.trim());
                label.textContent = 'Copied';
            } catch {
                label.textContent = 'Press and hold the text to copy';
            }
            window.setTimeout(() => { label.textContent = 'Copy message'; }, 2200);
        });
    });
}
