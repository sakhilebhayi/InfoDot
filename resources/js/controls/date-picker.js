// The date picker over a native <input type="date">. Registered by resources/js/controls.js.
import { addDays, addMonths, isoOf, monthGrid, parseIso } from '../controls-lib.js';
import { place, uid } from './shared.js';

export function registerDatePicker(Alpine) {
    Alpine.data('ixDatePicker', (cfg = {}) => {
    // Intl formatters live outside the reactive data: a proxy around one cannot be called.
    let fmtHeading;
    let fmtFull;

    return {
        open: false,
        ready: false,
        form: null,
        onReset: null,
        value: '',
        text: '',
        year: 0,
        month: 0,
        focused: '',
        uid: uid('ixd'),
        weekStart: cfg.weekStart ?? 1,
        min: cfg.min ?? '',
        max: cfg.max ?? '',
        disabledDays: cfg.disabled ?? [],
        names: [],
        today: '',
        watch: null,
        title: '',

        init() {
            const input = this.$refs.input;
            const lang = document.documentElement.lang || 'en';

            this.today = this.localToday();
            this.names = Array.from({ length: 7 }, (_, i) => {
                const iso = addDays('2026-11-23', (this.weekStart - 1 + i)); // 23 Nov 2026 is a Monday
                return new Intl.DateTimeFormat(lang, { weekday: 'short', timeZone: 'UTC' }).format(new Date(`${iso}T00:00:00Z`));
            });
            fmtHeading = new Intl.DateTimeFormat(lang, { month: 'long', year: 'numeric', timeZone: 'UTC' });
            fmtFull = new Intl.DateTimeFormat(lang, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });

            // The native date control becomes a text box that takes an ISO date; the value it already holds is kept.
            input.type = 'text';
            input.setAttribute('inputmode', 'numeric');
            input.setAttribute('autocomplete', 'off');
            input.setAttribute('placeholder', 'yyyy-mm-dd');
            input.setAttribute('maxlength', '10');
            this.text = input.value;
            this.value = parseIso(this.text) ? this.text : '';
            this.ready = true;
            this.form = input.closest('form');
            this.onReset = () => setTimeout(() => this.reread(), 0);
            this.form?.addEventListener('reset', this.onReset);
            this.watch = () => this.open && this.$nextTick(() => place(this.$refs.input, this.$refs.panel, { matchWidth: false }));
        },

        destroy() {
            this.form?.removeEventListener('reset', this.onReset);
            window.removeEventListener('scroll', this.watch, true);
            window.removeEventListener('resize', this.watch);
        },

        reread() {
            const raw = this.$refs.input.value.trim();
            this.value = parseIso(raw) ? raw : '';
            this.$refs.input.setCustomValidity('');
            this.$refs.input.removeAttribute('aria-invalid');
        },

        localToday() {
            const n = new Date();

            return isoOf(n.getFullYear(), n.getMonth() + 1, n.getDate());
        },

        get days() {
            if (!this.year) return []; // the calendar is built when it opens
            return monthGrid({ year: this.year, month: this.month, weekStart: this.weekStart, value: this.value, today: this.today, min: this.min, max: this.max, disabled: this.disabledDays });
        },

        get monthLabel() {
            return this.year ? fmtHeading.format(new Date(Date.UTC(this.year, this.month - 1, 1))) : '';
        },

        label(d) {
            return fmtFull.format(new Date(`${d.iso}T00:00:00Z`));
        },

        allowed(iso) {
            return !((this.min !== '' && iso < this.min) || (this.max !== '' && iso > this.max) || this.disabledDays.includes(iso));
        },

        show() {
            if (this.open || this.$refs.input.disabled || this.$refs.input.readOnly) return;
            this.today = this.localToday();
            const start = this.value || (this.allowed(this.today) ? this.today : this.min || this.today);
            const p = parseIso(start);
            this.year = p.y;
            this.month = p.m;
            this.focused = start;
            this.open = true;
            this.$nextTick(() => {
                place(this.$refs.input, this.$refs.panel, { matchWidth: false });
                this.focusCell();
            });
            window.addEventListener('scroll', this.watch, true);
            window.addEventListener('resize', this.watch);
        },

        hide(returnFocus = true) {
            if (!this.open) return;
            this.open = false;
            window.removeEventListener('scroll', this.watch, true);
            window.removeEventListener('resize', this.watch);
            if (returnFocus) this.$refs.input.focus();
        },

        focusCell() {
            this.$nextTick(() => this.$refs.panel.querySelector(`[data-iso="${this.focused}"]`)?.focus());
        },

        go(iso) {
            const p = parseIso(iso);
            if (!p) return;
            this.focused = iso;
            this.year = p.y;
            this.month = p.m;
            this.focusCell();
        },

        key(event) {
            const steps = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
            const k = event.key;

            if (k in steps) {
                event.preventDefault();
                this.go(addDays(this.focused, steps[k]));
            } else if (k === 'PageUp' || k === 'PageDown') {
                event.preventDefault();
                const dir = k === 'PageUp' ? -1 : 1;
                const p = parseIso(this.focused);
                const target = addMonths(this.focused, event.shiftKey ? dir * 12 : dir);
                const last = parseIso(addDays(addMonths(target, 1), -1)).d;
                this.go(`${target.slice(0, 8)}${String(Math.min(p.d, last)).padStart(2, '0')}`);
            } else if (k === 'Home' || k === 'End') {
                event.preventDefault();
                const offset = (new Date(`${this.focused}T00:00:00Z`).getUTCDay() + 6 + (1 - this.weekStart) + 7) % 7;
                this.go(addDays(this.focused, k === 'Home' ? -offset : 6 - offset));
            } else if (k === 'Escape') {
                event.preventDefault();
                event.stopPropagation(); // closes the calendar, not the dialog around it
                this.hide();
            } else if (k === 'Tab') {
                this.hide(false);
            }
        },

        step(by) {
            const first = addMonths(isoOf(this.year, this.month, 1), by);
            const p = parseIso(first);
            this.year = p.y;
            this.month = p.m;
            this.focused = first;
        },

        choose(d) {
            if (d.disabled) return;
            this.set(d.iso);
            this.hide();
        },

        set(iso) {
            this.value = iso;
            this.text = iso;
            this.$refs.input.value = iso;
            this.$refs.input.removeAttribute('aria-invalid');
            this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }));
            this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
        },

        clear() {
            this.value = '';
            this.text = '';
            this.$refs.input.value = '';
            this.$refs.input.dispatchEvent(new Event('input', { bubbles: true }));
            this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
            this.hide();
        },

        now() {
            if (this.allowed(this.today)) this.set(this.today);
            this.hide();
        },

        // While typing, a real allowed date is taken as the value; nothing is flagged until the person leaves the field.
        typed() {
            const raw = this.$refs.input.value.trim();

            this.value = parseIso(raw) && this.allowed(raw) ? raw : this.value;
            if (raw === '') this.value = '';
        },

        // On leaving the field: accept 2026/11/25 or 2026.11.25 as 2026-11-25, and say plainly when what is there is not a date that can be chosen.
        // The browser's own validation message blocks the submit, which a text box does not do by itself.
        check() {
            const input = this.$refs.input;
            const raw = input.value.trim().replace(/[/.]/g, '-');

            if (raw === '') {
                this.value = '';
                input.setCustomValidity('');
                input.removeAttribute('aria-invalid');
                return;
            }

            if (parseIso(raw) && this.allowed(raw)) {
                this.value = raw;
                input.value = raw;
                input.setCustomValidity('');
                input.removeAttribute('aria-invalid');
                return;
            }

            const range = [this.min && `from ${this.min}`, this.max && `up to ${this.max}`].filter(Boolean).join(' ');
            input.setCustomValidity(parseIso(raw) ? `That date cannot be chosen${range ? ` (${range})` : ''}.` : 'Enter a real date as yyyy-mm-dd, for example 2026-11-25.');
            input.setAttribute('aria-invalid', 'true');
        },
    };
    });
}
