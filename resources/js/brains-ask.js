// "Ask about your business" (Dot.Brains). The question goes from this browser straight to Brains with a five-minute token that
// InfoDot gives for this person and company (POST …/ask/token), because an answer can take minutes. Nothing here can change the
// business by itself: an action Brains prepared runs only when the person presses Approve, and Brains checks that again.
// Registered on alpine:init, like the other widgets, so it works whether Livewire or app.js starts Alpine.

const CLAIM_KINDS = { fact: 'Fact', calculation: 'Calculation', estimate: 'Estimate', assumption: 'Assumption' };
const TRUST = {
    established: 'Adopted by the business',
    reported: 'Reported by the platform',
    discussed: 'Discussed, not policy',
    external: 'Outside source',
    derived: 'Worked out by Dot.Brains',
};
const PLATFORM = { infodot: 'InfoDot', tasks: 'Dot.Tasks', projects: 'Dot.Projects', forms: 'Dot.Forms', sheet: 'Dot.Sheet', docs: 'Dot.Docs', hr: 'Dot.HR', finance: 'Dot.Finance', kb: 'Business knowledge' };
const ACTION_STATE = { prepared: 'Waiting for you', approved: 'Approved', executed: 'Done', rejected: 'Rejected', failed: 'Did not go through', refused: 'Not allowed' };

document.addEventListener('alpine:init', () => {
    window.Alpine.data('brainsAsk', (cfg = {}) => ({
        question: '',
        turns: [],
        busy: false,
        error: '',
        conversationId: null,
        token: null,
        tokenUntil: 0,

        claimKind: (kind) => CLAIM_KINDS[kind] ?? kind,
        trust: (t) => TRUST[t] ?? t,
        platform: (p) => PLATFORM[p] ?? p,
        // A prepared action Brains may only prepare (not run) is the person's to do in the platform themselves.
        // A restricted action is never the person's to approve or do here, whatever status Brains gives it.
        actionState: (a) => {
            if (a.action_class === 'restricted') return 'Not allowed';
            if (a.status === 'prepared' && a.action_class !== 'confirm_and_execute') return 'For you to do';
            return ACTION_STATE[a.status] ?? a.status;
        },
        // A claim is confirmed only when Brains checked it and it names at least one source.
        confirmed: (c) => c.supported === true && Array.isArray(c.source_ids) && c.source_ids.length > 0,
        // Where the person does a prepared or restricted action themselves; null for a platform InfoDot has no address for.
        openUrl: (a) => cfg.platformUrls?.[a.platform] ?? null,
        date: (iso) => (iso ? new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : ''),

        async freshToken() {
            if (this.token && Date.now() < this.tokenUntil) return this.token;
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
            const res = await fetch(cfg.tokenUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' });
            if (res.status === 404) throw new Error('closed');
            if (!res.ok) throw new Error('token');
            const body = await res.json();
            this.token = body.token;
            this.tokenUntil = Date.now() + Math.max(30, (body.expires_in ?? 300) - 30) * 1000;
            return this.token;
        },

        async brains(path, body) {
            const token = await this.freshToken();
            const res = await fetch(cfg.brainsUrl + path, {
                method: 'POST',
                headers: { Authorization: 'Bearer ' + token, 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify(body ?? {}),
            });
            if (!res.ok) {
                const err = new Error('brains');
                err.status = res.status;
                throw err;
            }
            return res.json();
        },

        explain(e) {
            if (e.message === 'closed') return 'Asking is not open for this company at the moment.';
            if (e.status === 429) return 'Too many questions in a short time. Wait a minute and ask again.';
            if (e.status === 413) return 'That question is too long. Shorten it and ask again.';
            if (e.status === 401 || e.status === 403) return 'Dot.Brains did not accept this request. Reload the page and ask again.';
            return 'Dot.Brains could not be reached. Your question is still in the box: ask again in a moment.';
        },

        ask(text) {
            if (typeof text === 'string') this.question = text;
            const question = this.question.trim();
            if (!question || this.busy) return;
            this.busy = true;
            this.error = '';
            this.turns.unshift({ key: Date.now(), question, answer: null });
            const turn = this.turns[0]; // Alpine's reactive copy, so the answer shows when it arrives
            this.$nextTick(() => this.$refs.thread?.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }));

            this.brains('/v1/ask', { question, conversation_id: this.conversationId, surface: 'infodot.ask' })
                .then((answer) => {
                    answer.actions = (answer.actions ?? []).map((a) => ({ ...a, busy: false, problem: '' }));
                    turn.answer = answer;
                    this.conversationId = answer.conversation_id ?? this.conversationId;
                    this.question = '';
                })
                .catch((e) => {
                    this.turns = this.turns.filter((t) => t !== turn);
                    this.error = this.explain(e);
                })
                .finally(() => {
                    this.busy = false;
                    this.$nextTick(() => this.$refs.box?.focus());
                });
        },

        source(answer, id) {
            return answer.sources.find((s) => s.id === id);
        },

        canApprove: (action) => action.status === 'prepared' && action.action_class === 'confirm_and_execute',
        canReject: (action) => action.status === 'prepared' && action.action_class !== 'restricted',

        decide(action, approve) {
            if (action.busy) return;
            action.busy = true;
            action.problem = '';
            this.brains('/v1/actions/' + encodeURIComponent(action.id) + (approve ? '/approve' : '/reject'))
                .then((updated) => Object.assign(action, updated))
                .catch((e) => (action.problem = this.explain(e)))
                .finally(() => (action.busy = false));
        },
    }));
});
