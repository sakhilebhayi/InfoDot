"""Split resources/css/shell.css into resources/css/shell/NN-name.css, cut only at top-level comment lines, order kept.
shell.css keeps its header and imports the parts in order. Stops if a cut is not found or the parts do not rejoin to the
original exactly. Usage: python3 split_shell_css.py <repo root>"""
import os
import sys

root = sys.argv[1]
src_path = os.path.join(root, 'resources/css/shell.css')
src = open(src_path).read()
if "@import './shell/" in src:
    sys.exit('shell.css is already split')

CUTS = [
    ('tokens', '/* ------------------------------------------------------------- tokens: dot-ui reads'),
    ('logo-search', '/* the logo is a link of its own'),
    ('dot-apps', '/* ------------------------------------------------------------- Dot Apps (InfoDot'),
    ('bar', '/* ------------------------------------------------------------- content under a sticky bar'),
    ('touch-sizes', '/* ------------------------------------------------------------- touch sizes and the narrow phone'),
    ('small-screens', '/* The legal pages\' contents list opens or folds'),
]

starts = []
for name, text in CUTS:
    at = src.find('\n' + text)
    if at < 0 or src.count('\n' + text) != 1:
        sys.exit('cut not found once: ' + text)
    starts.append(at + 1)
assert starts == sorted(starts)

header = src[:starts[0]]
parts = [src[s:e] for s, e in zip(starts, starts[1:] + [len(src)])]
assert header + ''.join(parts) == src

os.makedirs(os.path.join(root, 'resources/css/shell'), exist_ok=True)
names = []
for n, ((name, _), body) in enumerate(zip(CUTS, parts)):
    file = '%02d-%s.css' % (n, name)
    open(os.path.join(root, 'resources/css/shell', file), 'w').write(body)
    names.append(file)

note = (' * Split by section into resources/css/shell/ (refactoring 4k), imported in the order the rules always had:\n'
        ' * later rules still win over earlier ones, so a new rule goes at the end of its section\'s file.\n')
header = header.rstrip('\n')
assert header.endswith(' */')
index = header[:-3] + note + ' */\n\n' + ''.join("@import './shell/%s';\n" % f for f in names)
open(src_path, 'w').write(index)

rejoined = ''.join(open(os.path.join(root, 'resources/css/shell', f)).read() for f in names)
assert rejoined == src[starts[0]:]
print('\n'.join(names))
