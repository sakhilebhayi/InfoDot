import './bootstrap';
import './attachments';
import './mentions';
import './business-media';
import './controls';
import './notices';
import './reveal';
import './feedback';
import './cookie-banner';
import './load-more';
import './brains-ask';
import './guide';
import Alpine from 'alpinejs';

// The site logo, platform logos and landing photographs are emitted into the build (public/build is the one folder every host serves from),
// so Blade can reach them with Vite::asset().
// Exported so the bundler keeps the glob: vite 8 drops a glob whose result nothing uses, and with it the images.
export const emittedImages = import.meta.glob(['../img/platforms/*.png', '../img/apps/*.png', '../img/landing/*.jpg', '../img/pages/*.jpg', '../img/pages/*.webp', '../img/auth/*.jpg', '../img/landing/platforms/*.png', '../img/arrow-mask.png', '../img/brand/logo_white.png', '../img/brand/logo_dark.png']);

// The Analytics trend chart. The charting library is large, so it is fetched only on a page that has a chart to draw.
const trendChart = document.getElementById('activityChart');
if (trendChart) {
    // A quiet placeholder while the charting code arrives; it is removed whether the chart drew or not, so it can never be left pulsing.
    trendChart.classList.add('is-loading');
    import('./analytics-chart')
        .then(({ draw }) => draw(trendChart))
        .finally(() => trendChart.classList.remove('is-loading'));
}

// Livewire 3 bundles and starts its own Alpine on every page that loads it. Starting a second one
// makes them fight, so this bundle starts Alpine only on pages that do not have Livewire
// (the public home page and the error pages).
if (!window.Livewire) {
    window.Alpine = Alpine;
    Alpine.start();
}

// Livewire switches a form's submit button off while the request runs, and the browser then drops focus to the page.
// A keyboard user who pressed Enter on "Send report" would land back at the top of the page. Once the answer has
// been drawn, put focus back on the same button, or on the status message when the form went away.
document.addEventListener('livewire:init', () => {
    let sent = null;

    document.addEventListener('submit', (event) => {
        const form = event.target;
        const root = form instanceof HTMLFormElement ? form.closest('[wire\\:id]') : null;

        if (!root || ![...form.attributes].some((attribute) => attribute.name.startsWith('wire:submit'))) {
            return;
        }

        const buttons = [...form.querySelectorAll('button')].filter((button) => button.type === 'submit');

        sent = {
            id: root.getAttribute('wire:id'),
            form: [...root.querySelectorAll('form')].indexOf(form),
            button: Math.max(buttons.indexOf(event.submitter), 0),
            at: Date.now(),
        };
    }, true);

    window.Livewire.hook('morphed', ({ component }) => {
        if (!sent || sent.id !== component.id) {
            return;
        }

        const pending = sent;
        sent = null;

        if (Date.now() - pending.at > 15000 || (document.activeElement && document.activeElement !== document.body)) {
            return;
        }

        const form = component.el.querySelectorAll('form')[pending.form];
        const button = form ? [...form.querySelectorAll('button')].filter((candidate) => candidate.type === 'submit')[pending.button] : null;

        button?.focus();

        // The form may be gone (a row that left the list) or closed, so the button cannot take focus: use the status line.
        if (document.activeElement === button) {
            return;
        }

        const status = component.el.querySelector('[role="status"]');

        if (status) {
            status.setAttribute('tabindex', '-1');
            status.focus();
        }
    });
});

// The directory's filters (R-33) fold away on a phone unless one is in use. They are open in the
// markup, so without scripting every filter stays reachable.
document.querySelectorAll('details[data-fold-on-phone]:not([data-active])').forEach((d) => {
    if (window.matchMedia('(max-width: 640px)').matches) d.open = false;
});

// Contact actions on a business page (R-33 §9) report themselves so the business can see how often
// people call, email, visit its website or look for it on a map. A count only: nothing about the
// visitor goes with it, and the link works the same whether or not the report arrives.
document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-track]');
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!link || !token || !navigator.sendBeacon) return;
    const body = new FormData();
    body.append('_token', token);
    navigator.sendBeacon(link.dataset.track, body);
});

// A business pack's route (ticks and the rail) is only needed on the pack page.
if (document.querySelector('[data-route]')) import('./pack');
// The idea finder's running count is only needed on its own page.
if (document.querySelector('[data-finder]')) import('./finder');
// A link to pass on (the partner link) gets a copy button.
if (document.querySelector('[data-copy-link]')) import('./copy-link');
// A website or social profile field says what it will be saved as when the person leaves it.
if (document.querySelector('[data-capture]')) import('./capture');
