// Prints what resources/js/controls.js registers with Alpine, in order: each component's name and the code of its
// factory and of every method on the object the factory returns, each line trimmed (so moving code to another file or
// indent does not change it), plus the code of the helpers the components share. Used to show a refactor of the
// controls changes no behaviour: run it before and after and compare the two outputs.
//
// Usage: node docs/programme/refactoring/tools/alpine_controls_dump.mjs <app root>
import { pathToFileURL } from 'node:url';

const root = process.argv[2] ?? process.cwd();
const norm = (fn) => String(fn).split('\n').map((l) => l.trim()).filter(Boolean).join('\n');

let init = null;
const registered = [];
globalThis.window = { Alpine: { data: (name, factory) => registered.push([name, factory]) } };
globalThis.document = { addEventListener: (event, fn) => { if (event === 'alpine:init') init = fn; } };

await import(pathToFileURL(`${root}/resources/js/controls.js`).href);
init();

for (const [name, factory] of registered) {
    console.log(`== ${name}`);
    console.log(norm(factory));
    for (const cfg of [{}, { multiple: true }]) {
        const data = factory(cfg);
        for (const key of Object.keys(data)) {
            const value = data[key];
            console.log(`-- ${key}: ${typeof value === 'function' ? norm(value) : JSON.stringify(value)}`);
        }
    }
}
