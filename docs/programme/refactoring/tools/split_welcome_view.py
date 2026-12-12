"""Move each homepage section from resources/views/welcome.blade.php into resources/views/partials/home/<name>.blade.php,
included in the same place. The comment above each section stays in welcome.blade.php, so the page still reads as an
outline. A section starts at its opening <section> line (found by its text) and ends at the first </section> after it.
Usage: python3 split_welcome_view.py <repo root>"""
import os
import sys

root = sys.argv[1]
path = os.path.join(root, 'resources/views/welcome.blade.php')
lines = open(path).read().split('\n')
if any("@include('partials.home." in l for l in lines):
    sys.exit('welcome.blade.php is already split')

SECTIONS = [
    ('how', '<section class="hs-how" id="how"'),
    ('day', '<section class="hs-day" id="reality"'),
    ('try', '<section class="hs-who hs-try"'),
    ('who', '<section class="hs-who" id="for"'),
    ('steps', '<section class="hs-steps" id="how-it-works"'),
    ('trust', '<section class="ix-pubsec ix-pubsec--tint hp-trust"'),
    ('close', '<section class="ix-pubcta hp-cta hs-close" id="join"'),
]

blocks = []
for name, text in SECTIONS:
    hits = [n for n, l in enumerate(lines) if l.lstrip().startswith(text)]
    if len(hits) != 1:
        sys.exit('expected once: ' + text)
    start = hits[0]
    indent = lines[start][:len(lines[start]) - len(lines[start].lstrip())]
    end = next(n for n in range(start, len(lines)) if lines[n] == indent + '</section>')
    blocks.append((name, start, end, indent))
assert [b[1] for b in blocks] == sorted(b[1] for b in blocks)

os.makedirs(os.path.join(root, 'resources/views/partials/home'), exist_ok=True)
for name, start, end, indent in blocks:
    body = [l[len(indent):] if l.startswith(indent) else l for l in lines[start:end + 1]]
    open(os.path.join(root, 'resources/views/partials/home', name + '.blade.php'), 'w').write('\n'.join(body) + '\n')

out = []
cursor = 0
for name, start, end, indent in blocks:
    out += lines[cursor:start]
    out.append("%s@include('partials.home.%s')" % (indent, name))
    cursor = end + 1
out += lines[cursor:]
open(path, 'w').write('\n'.join(out))
print(len(lines), '->', len(out))
