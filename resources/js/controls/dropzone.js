// The file dropzone over a native <input type="file">. Registered by resources/js/controls.js.
import { acceptsFile, humanBytes } from '../controls-lib.js';

export function registerDropzone(Alpine) {
    Alpine.data('ixDropzone', (cfg = {}) => ({
        ready: false,
        over: false,
        files: [],
        quiet: false,
        form: null,
        onReset: null,
        error: '',
        multiple: Boolean(cfg.multiple),
        accept: cfg.accept ?? '',
        maxBytes: cfg.maxBytes ?? 0,
        max: cfg.max ?? 0,

        init() {
            this.ready = true;
            this.sync();
            this.form = this.$refs.input.closest('form');
            this.onReset = () => setTimeout(() => this.sync(), 0);
            this.form?.addEventListener('reset', this.onReset);
        },

        destroy() {
            this.form?.removeEventListener('reset', this.onReset);
            this.files.forEach((f) => f.url && URL.revokeObjectURL(f.url));
        },

        human: humanBytes,

        sync() {
            this.files.forEach((f) => f.url && URL.revokeObjectURL(f.url));
            this.files = [...(this.$refs.input.files ?? [])].map((file) => ({
                file, name: file.name, size: file.size, url: file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
            }));
        },

        // Chosen with the browser's own picker (which has already replaced what the input held): check them the same way as dropped ones.
        picked() {
            if (this.quiet) return;
            this.take([...this.$refs.input.files]);
        },

        drop(event) {
            this.over = false;
            this.take([...(event.dataTransfer?.files ?? [])]);
        },

        take(incoming) {
            const problems = [];
            const good = [];

            const seen = new Set(this.files.map((f) => `${f.name}:${f.size}:${f.file.lastModified}`));

            for (const file of incoming) {
                const key = `${file.name}:${file.size}:${file.lastModified}`;
                if (this.multiple && seen.has(key)) continue; // the same file twice is the same file
                seen.add(key);
                if (!acceptsFile(file, this.accept)) problems.push(`${file.name} is not an allowed kind of file.`);
                else if (this.maxBytes > 0 && file.size > this.maxBytes) problems.push(`${file.name} is larger than ${humanBytes(this.maxBytes)}.`);
                else good.push(file);
            }

            const kept = this.files.map((f) => f.file);
            let next = this.multiple ? [...kept, ...good] : (good.length > 0 ? good.slice(0, 1) : kept);

            if (this.multiple && this.max > 0 && next.length > this.max) {
                problems.push(`Only ${this.max} files can be added.`);
                next = next.slice(0, this.max);
            }

            this.apply(next);
            this.error = problems.join(' ');
        },

        apply(list) {
            try {
                const transfer = new DataTransfer();
                list.forEach((f) => transfer.items.add(f));
                this.$refs.input.files = transfer.files;
            } catch {
                // An old browser cannot set the files itself: the input keeps what the picker gave it, and the list shows that.
            }
            this.sync();
            // The form (or Livewire) hears about the change once; our own event must not be taken for a new choice.
            this.quiet = true;
            this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
            this.quiet = false;
        },

        remove(index) {
            this.apply(this.files.map((f) => f.file).filter((_, i) => i !== index));
            this.error = '';
        },
    }));
}
