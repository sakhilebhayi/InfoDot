// Business Guide (G2): the panel behind the button at the bottom right of signed-in pages. On first opening it asks POST
// /guide/suggestions for questions that suit this page and this person. A question goes to POST /guide/answer, which answers only from
// InfoDot's own pages, help articles, platforms and processes. The page the person is on goes with it, so that page can be marked
// rather than offered. On a phone the panel is the whole screen, so the page behind it is made inert while it is open.
// Registered on alpine:init, like the other widgets, so it works whether Livewire or app.js starts Alpine.

const CODES = { page: 'PAGE', platform: 'PLTF', process: 'PROC', help: 'HELP', answer: 'ANSW', guide: 'GUID', ask: 'ASK' };
const NAMES = { page: 'InfoDot page', platform: 'Dot platform', process: 'Business process', help: 'Help article', answer: 'Written answer', guide: 'Guide', ask: 'Ask other businesses' };
const FULL_SCREEN = '(max-width: 640px)';

const post = async (url, body) => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', Accept: 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    if (!res.ok) {
        const err = new Error('guide');
        err.status = res.status;
        throw err;
    }
    return res.json();
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('businessGuide', (cfg = {}) => ({
        open: false,
        question: '',
        last: '',
        busy: false,
        asked: false,
        found: true,
        results: [],
        suggestions: [],
        loaded: false,
        error: '',
        status: '',
        inerted: [],

        kindCode: (kind) => CODES[kind] ?? '',
        kindName: (kind) => NAMES[kind] ?? '',

        show() {
            this.open = true;
            this.background(true);
            this.$nextTick(() => this.$refs.box?.focus());
            if (!this.loaded) this.loadSuggestions();
        },

        close() {
            this.open = false;
            this.background(false);
            // One frame after Alpine shows the button again, so it can take focus.
            this.$nextTick(() => requestAnimationFrame(() => this.$refs.opener?.focus()));
        },

        // Full screen on a phone: everything outside the guide is made inert, so Tab and a screen reader stay in the panel.
        background(on) {
            this.inerted.forEach((el) => (el.inert = false));
            this.inerted = [];
            if (!on || !window.matchMedia(FULL_SCREEN).matches) return;
            for (let node = this.$root; node && node !== document.body; node = node.parentElement) {
                for (const sibling of node.parentElement?.children ?? []) {
                    if (sibling !== node && !sibling.inert && sibling.tagName !== 'SCRIPT') {
                        sibling.inert = true;
                        this.inerted.push(sibling);
                    }
                }
            }
        },

        async loadSuggestions() {
            this.loaded = true;
            try {
                const body = await post(cfg.suggestionsUrl, { page: cfg.page ?? null, team: cfg.team ?? null });
                this.suggestions = Array.isArray(body.suggestions) ? body.suggestions : [];
            } catch {
                this.loaded = false; // Asked again on the next opening; the question box works without them.
            }
        },

        reset() {
            this.asked = false;
            this.results = [];
            this.error = '';
            this.status = '';
            this.question = '';
            this.$refs.box?.focus();
        },

        async ask(text) {
            if (typeof text === 'string') this.question = text;
            const question = this.question.trim();
            if (!question || this.busy) return;
            this.busy = true;
            this.error = '';
            this.last = question;
            this.status = 'Looking in InfoDot…';
            try {
                const body = await post(cfg.url, { q: question, here: location.origin + location.pathname, team: cfg.team ?? null });
                this.results = Array.isArray(body.results) ? body.results : [];
                this.found = body.found === true && this.results.length > 0;
                this.asked = true;
                const n = this.results.length;
                this.status = this.found ? `${n} ${n === 1 ? 'answer' : 'answers'} for “${question}”.` : `Nothing in InfoDot matches “${question}”.`;
            } catch (e) {
                this.error =
                    e.status === 429
                        ? 'Too many questions in a minute. Wait a moment and try again.'
                        : e.status === 419
                          ? 'Your session has ended. Reload the page and ask again.'
                          : 'The guide could not answer just now. Your question is still in the box.';
                this.status = this.error;
            } finally {
                this.busy = false;
                // A suggestion that was pressed is hidden now: keep focus in the panel, in the question box.
                if (this.open && !this.$refs.box?.contains(document.activeElement)) this.$nextTick(() => this.$refs.box?.focus());
            }
        },
    }));
});
