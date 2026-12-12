"""Split resources/css/infodot.css into resources/css/infodot/NN-name.css, cut only at depth-0 headings, order kept.
Re-runnable: cut points are found by the text a heading line starts with, not by line number.
Usage: python3 split.py <repo root>"""
import os, sys, re
root = sys.argv[1]
src_path = os.path.join(root, 'resources/css/infodot.css')
src = open(src_path).read()
if src.lstrip().startswith('/* InfoDot design system, split') or '@import' in src.split('\n', 3)[0]:
    sys.exit('infodot.css is already split')
CUTS = [
    ('tokens', None),
    ('base', '/* ---------------------------------------------------------------- base */'),
    ('shell', '/* ---------------------------------------------------------------- shell */'),
    ('controls', '/* ---------------------------------------------------------------- controls */'),
    ('complex-controls', '/* ---------------------------------------------------------------- complex controls'),
    ('progress', '/* ---------------------------------------------------------------- progress'),
    ('notifications', '/* ---------------------------------------------------------------- notification centre'),
    ('motion', '/* ---------------------------------------------------------------- motion and interaction'),
    ('feedback', '/* ---------------------------------------------------------------- feedback'),
    ('menus', '/* ---------------------------------------------------------------- menus */'),
    ('page-parts', '/* ---------------------------------------------------------------- page parts */'),
    ('yard', '/* ---------------------------------------------------------------- the yard */'),
    ('knowledge', '/* ---------------------------------------------------------------- Knowledge'),
    ('detail-pages', '/* ---------------------------------------------------------------- Detail pages'),
    ('public-pages', '/* ---------------------------------------------------------------- public pages'),
    ('landing', '/* ---------------------------------------------------------------- landing'),
    ('r15-r16-attachments-answers', '/* ------------------------------------------------------------------ attachments (R-15) */'),
    ('library-ledger', '/* --------------------------------------------------------------------------\n   Landing: the researched library ledger'),
    ('r29-business-identity', '/* ------------------------------------------------------------------ */\n/* R-29 Business identity'),
    ('r29-verification', '/* ------------------------------------------------------------------------------------------------\n   R-29 Phase 2'),
    ('r33-directory-admin', '/* ------------------------------------------------------------------ */\n/* R-33 Business directory'),
    ('r33-profile-showcase', '/* ------------------------------------------------------------------ */\n/* R-33 Phase 2'),
    ('r33-inbox-reports', '/* ------------------------------------------------------------------ */\n/* R-33 Phase 3'),
    ('r49-way-in-desk', '/* ---------------------------------------------------------------- R-49:'),
    ('r54-platform-way-in', '/* ---------------------------------------------------------------- R-54:'),
    ('r55-homepage-messaging', '/* ---------------------------------------------------------------- homepage messaging (R-55)'),
    ('r56-business-tools', '/* ---------------------------------------------------------------- Business Tools page (R-56)'),
    ('r57-inner-pages-home-hero', '/* ===== R-57: the public inner pages'),
    ('r67-homepage-story', '/* ===== R-67: the homepage story'),
    ('r69-way-in', '/* ===== R-69:'),
    ('r70-aim', '/* ===== R-70:'),
    ('r71-cookie-banner', '/* ===== R-71:'),
    ('r73-support', r're:/\* -+\n   R-73: the support'),
    ('r73-opportunity', r're:/\* -+\n   R-73: the opportunity'),
    ('r74-r75-homepage-additions', '/* R-74: the fifth journey'),
    ('r76-gig-board', r're:/\* =+\n   R-76 P1, the gig board'),
    ('r76-earn-packs', '/* R-76 P2, Earn:'),
    ('contact-help-conversations', '/* ===== The contact page and its thank-you page'),
    ('r78-journey-home', '/* R-78 phase 1:'),
    ('r80-question-homepage', '/* ===== R-80: the question-led homepage'),
    ('processes', r're:/\* =+\n   Knowledge to execution, Phase 1'),
    ('process-library-journey', r're:/\* =+\n   Knowledge to execution, Phase 2'),
    ('workspace-office', '/* Business workspace, W1:'),
]
# depth of every offset at a line start, skipping comments and strings
starts = {}; depth = 0; i = 0; n = len(src); incom = False; q = None; starts[0] = (0, False)
while i < n:
    c = src[i]
    if incom:
        if src.startswith('*/', i): incom = False; i += 2; continue
    elif q:
        if c == '\\': i += 2; continue
        if c == q: q = None
    else:
        if src.startswith('/*', i): incom = True; i += 2; continue
        if c in '"\'': q = c
        elif c == '{': depth += 1
        elif c == '}': depth -= 1
    if c == '\n': starts[i + 1] = (depth, incom)
    i += 1
assert depth == 0
offs = [0]
for name, head in CUTS[1:]:
    hits = [m.start() for m in re.finditer(head[3:] if head.startswith('re:') else re.escape(head), src) if m.start() in starts and starts[m.start()] == (0, False)]
    if len(hits) != 1: sys.exit(f'{name}: {len(hits)} depth-0 matches for its heading')
    offs.append(hits[0])
assert offs == sorted(offs), 'headings out of order'
offs.append(n)
d = os.path.join(root, 'resources/css/infodot'); os.makedirs(d, exist_ok=True)
parts = []
for k, (name, _) in enumerate(CUTS):
    fn = f'{k:02d}-{name}.css'
    open(os.path.join(d, fn), 'w').write(src[offs[k]:offs[k + 1]])
    parts.append(fn)
assert ''.join(open(os.path.join(d, p)).read() for p in parts) == src, 'parts do not join back to the original'
head = ('/*\n * InfoDot design system ("ix-"): The Yard. Split by section into resources/css/infodot/ (refactoring 2k).\n'
        ' * The files are imported in the order the rules always had: later rules still win over earlier ones,\n'
        ' * so a new rule goes at the end of the file for its section, or in a new file added in order.\n */\n')
open(src_path, 'w').write(head + ''.join(f"@import './infodot/{p}';\n" for p in parts))
for k, p in enumerate(parts): print(p, src[offs[k]:offs[k + 1]].count('\n'), 'lines')
