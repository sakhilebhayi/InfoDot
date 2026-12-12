// The searchable select (single and multiple) over a native <select>. Registered by resources/js/controls.js.
import { filterOptions } from '../controls-lib.js';
import { place, uid } from './shared.js';

export function registerCombobox(Alpine) {
    Alpine.data('ixCombobox', (cfg = {}) => ({
        multiple: Boolean(cfg.multiple),
        ready: false,
        open: false,
        typed: false,
        query: '',
        options: [],
        chosen: [],
        active: -1,
        status: '',
        uid: uid('ixc'),
        watch: null,
        form: null,
        onReset: null,

        init() {
            const native = this.$refs.native;

            this.read();
            // The label now points at the search box, and the plain select steps out of the way.
            if (native.id) {
                this.$refs.input.id = native.id;
                native.id = `${native.id}-native`;
            }
            native.tabIndex = -1;
            native.removeAttribute('required'); // a hidden control cannot take the browser's "fill this in" prompt; the server still checks
            native.setAttribute('aria-hidden', 'true');
            this.ready = true;

            native.addEventListener('change', () => this.read());
            // A form reset puts the select back without a change event: read it again once the browser has done so.
            this.form = native.closest('form');
            this.onReset = () => setTimeout(() => this.read(), 0);
            this.form?.addEventListener('reset', this.onReset);
            this.watch = () => this.open && this.$nextTick(() => place(this.$refs.box, this.$refs.list));
        },

        destroy() {
            this.form?.removeEventListener('reset', this.onReset);
            window.removeEventListener('scroll', this.watch, true);
            window.removeEventListener('resize', this.watch);
        },

        read() {
            this.options = [...this.$refs.native.options].map((o, i) => ({ i, value: o.value, label: o.textContent.trim(), disabled: o.disabled, blank: o.value === '' }));
            this.chosen = this.options.filter((o) => this.$refs.native.options[o.i].selected && !o.blank).map((o) => o.value);
        },

        get listed() {
            return this.options.filter((o) => !o.blank);
        },

        get shown() {
            return this.typed ? filterOptions(this.listed, this.query) : this.listed;
        },

        get hasBlank() {
            return this.options.some((o) => o.blank);
        },

        get label() {
            const one = this.listed.find((o) => this.chosen.includes(o.value));

            return one ? one.label : '';
        },

        get chips() {
            return this.listed.filter((o) => this.chosen.includes(o.value));
        },

        get text() {
            return this.open && this.typed ? this.query : this.multiple ? this.query : this.label;
        },

        optionId(i) {
            return `${this.uid}-o${i}`;
        },

        isChosen(o) {
            return this.chosen.includes(o.value);
        },

        show() {
            if (this.open || this.$refs.native.disabled) return;
            this.open = true;
            this.typed = false;
            this.query = '';
            const at = this.shown.findIndex((o) => this.isChosen(o) && !o.disabled);
            this.active = at >= 0 ? at : this.shown.findIndex((o) => !o.disabled);
            this.$nextTick(() => {
                place(this.$refs.box, this.$refs.list);
                this.scrollActive();
            });
            window.addEventListener('scroll', this.watch, true);
            window.addEventListener('resize', this.watch);
            this.say();
        },

        hide() {
            if (!this.open) return;
            this.open = false;
            this.typed = false;
            this.query = '';
            window.removeEventListener('scroll', this.watch, true);
            window.removeEventListener('resize', this.watch);
        },

        toggle() {
            this.open ? this.hide() : this.show();
            this.$refs.input.focus();
        },

        typing(event) {
            this.query = event.target.value;
            this.typed = true;
            if (!this.open) this.show();
            this.active = this.shown.findIndex((o) => !o.disabled);
            this.say();
        },

        say() {
            const n = this.shown.length;
            this.status = n === 0 ? (cfg.empty ?? 'No matches') : `${n} ${n === 1 ? 'option' : 'options'} available`;
        },

        move(step) {
            if (!this.open) return this.show();
            const n = this.shown.length;
            if (n === 0) return;
            let i = this.active;
            for (let tries = 0; tries < n; tries += 1) {
                i = (i + step + n) % n;
                if (!this.shown[i].disabled) break;
            }
            this.active = i;
            this.scrollActive();
        },

        jump(end) {
            const list = this.shown;
            const i = end ? list.map((o) => o.disabled).lastIndexOf(false) : list.findIndex((o) => !o.disabled);
            if (i >= 0) {
                this.active = i;
                this.scrollActive();
            }
        },

        scrollActive() {
            this.$nextTick(() => document.getElementById(this.optionId(this.active))?.scrollIntoView({ block: 'nearest' }));
        },

        enter(event) {
            if (!this.open) return;
            event.preventDefault();
            const o = this.shown[this.active];
            if (o && !o.disabled) this.pick(o);
        },

        pick(o) {
            const native = this.$refs.native;

            if (this.multiple) {
                native.options[o.i].selected = !native.options[o.i].selected;
                this.query = '';
                this.typed = false;
            } else {
                native.value = o.value;
                this.hide();
            }
            native.dispatchEvent(new Event('input', { bubbles: true }));
            native.dispatchEvent(new Event('change', { bubbles: true }));
            this.read();
            this.$refs.input.focus();
        },

        drop(o) {
            this.$refs.native.options[o.i].selected = false;
            this.$refs.native.dispatchEvent(new Event('input', { bubbles: true }));
            this.$refs.native.dispatchEvent(new Event('change', { bubbles: true }));
            this.read();
            this.$refs.input.focus();
        },

        clear() {
            const native = this.$refs.native;
            [...native.options].forEach((o) => { o.selected = false; });
            const blank = this.options.find((o) => o.blank);
            if (blank && !this.multiple) native.value = '';
            native.dispatchEvent(new Event('input', { bubbles: true }));
            native.dispatchEvent(new Event('change', { bubbles: true }));
            this.read();
            this.$refs.input.focus();
        },

        backspace() {
            if (this.multiple && this.query === '' && this.chips.length) this.drop(this.chips[this.chips.length - 1]);
        },
    }));
}
