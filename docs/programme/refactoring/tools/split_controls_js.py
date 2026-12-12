"""Split resources/js/controls.js into resources/js/controls/: the shared helpers (shared.js) and one module per
control (combobox.js, date-picker.js, dropzone.js), each exporting a function that registers it with Alpine.
controls.js keeps its header and registers the three on alpine:init in the same order. Code moves unchanged apart
from indentation. Stops if a cut is not found.
Usage: python3 split_controls_js.py <repo root>"""
import os
import re
import sys

root = sys.argv[1]
path = os.path.join(root, 'resources/js/controls.js')
lines = open(path).read().split('\n')
if any(l.startswith("import { registerCombobox }") for l in lines):
    sys.exit('controls.js is already split')

def at(text, after=0):
    hits = [n for n in range(after, len(lines)) if lines[n] == text]
    if len(hits) != 1:
        sys.exit('expected once: ' + text)
    return hits[0]

lib_import = at("import { acceptsFile, addDays, addMonths, filterOptions, humanBytes, isoOf, monthGrid, parseIso } from './controls-lib.js';")
lib_names = [n.strip() for n in re.search(r'\{(.*)\}', lines[lib_import]).group(1).split(',')]
init_open = at("document.addEventListener('alpine:init', () => {")
assert lines[init_open + 1] == '    const Alpine = window.Alpine;' and lines[init_open + 2] == ''
assert lines[-1] == '' and lines[-2] == '});'
init_close = len(lines) - 2

header = lines[:lib_import]
shared = lines[lib_import + 1:init_open]
while shared and shared[0] == '':
    shared = shared[1:]
while shared and shared[-1] == '':
    shared = shared[:-1]

heads = [
    ('combobox', 'registerCombobox', '    // ------------------------------------------------------------------------------------------------------------------ searchable select',
     'The searchable select (single and multiple) over a native <select>.'),
    ('date-picker', 'registerDatePicker', '    // ------------------------------------------------------------------------------------------------------------------ date picker',
     'The date picker over a native <input type="date">.'),
    ('dropzone', 'registerDropzone', '    // ------------------------------------------------------------------------------------------------------------------ file dropzone',
     'The file dropzone over a native <input type="file">.'),
]
starts = [at(h) for _, _, h, _ in heads]
assert starts[0] == init_open + 3 and starts == sorted(starts)
ends = starts[1:] + [init_close]

def used(body, names):
    text = '\n'.join(body)
    return [n for n in names if re.search(r'(?<![\w$.])' + re.escape(n) + r'(?![\w$])', text)]

os.makedirs(os.path.join(root, 'resources/js/controls'), exist_ok=True)

shared_names = ['uid', 'place']
shared_text = [l.replace('const uid = ', 'export const uid = ', 1) if l.startswith('const uid = ') else
               l.replace('function place(', 'export function place(', 1) if l.startswith('function place(') else l
               for l in shared]
assert sum(l.startswith('export ') for l in shared_text) == 2
open(os.path.join(root, 'resources/js/controls/shared.js'), 'w').write(
    '// What the form controls share: the id counter (one sequence for every control on the page) and placing a panel.\n\n'
    + '\n'.join(shared_text) + '\n')

for (name, fn, _, purpose), s, e in zip(heads, starts, ends):
    body = lines[s + 1:e]
    while body and body[-1] == '':
        body = body[:-1]
    imports = []
    lib = used(body, lib_names)
    if lib:
        imports.append("import { %s } from '../controls-lib.js';" % ', '.join(lib))
    sh = used(body, shared_names)
    if sh:
        imports.append("import { %s } from './shared.js';" % ', '.join(sorted(sh)))
    out = ['// ' + purpose + ' Registered by resources/js/controls.js.'] + imports + ['', 'export function %s(Alpine) {' % fn] + body + ['}', '']
    open(os.path.join(root, 'resources/js/controls', name + '.js'), 'w').write('\n'.join(out))

index = header + ["import { registerCombobox } from './controls/combobox.js';",
                  "import { registerDatePicker } from './controls/date-picker.js';",
                  "import { registerDropzone } from './controls/dropzone.js';",
                  '',
                  "document.addEventListener('alpine:init', () => {",
                  '    const Alpine = window.Alpine;',
                  '',
                  '    registerCombobox(Alpine);',
                  '    registerDatePicker(Alpine);',
                  '    registerDropzone(Alpine);',
                  '});', '']
open(path, 'w').write('\n'.join(index))
