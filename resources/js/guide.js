// Business Guide (G2): the panel behind the button at the bottom right of signed-in pages. A question goes to POST /guide/answer,
// which answers only from InfoDot's own pages, help articles, platforms and processes. The page the person is on goes with it,
// so that page can be marked rather than offered. Nothing is kept in the browser after the page closes.
// Registered on alpine:init, like the other widgets, so it works whether Livewire or app.js starts Alpine.

const CODES = { page: 'PAGE', platform: 'PLTF', process: 'PROC', help: 'HELP' };
const NAMES = { page: 'InfoDot page', platform: 'Dot platform', process: 'Business process', help: 'Help article' };

document.addEventListener('alpine:init', () => {
    window.Alpine.data('businessGuide', (cfg = {}) => ({
        open: false,
        question: '',
        last: '',
        busy: false,
        asked: false,
        found: true,
        results: [],
        error: '',
        status: '',

        kindCode: (kind) => CODES[kind] ?? '',
        kindName: (kind) => NAMES[kind] ?? '',

        show() {
            this.open = true;
            this.$nextTick(() => this.$refs.box?.focus());
        },

        close() {
            this.open = false;
            this.$nextTick(() => this.$refs.opener?.focus());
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
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
                const res = await fetch(cfg.url, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', Accept: 'application/json' },
                    credentials: 'same-origin',
                    body: JSON.stringify({ q: question, here: location.origin + location.pathname }),
                });
                if (!res.ok) {
                    const err = new Error('guide');
                    err.status = res.status;
                    throw err;
                }
                const body = await res.json();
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
