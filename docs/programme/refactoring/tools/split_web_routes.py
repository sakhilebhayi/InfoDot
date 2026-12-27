"""Splits routes/web.php into topic files under routes/web/, keeping every route in its original order.

The signed-in group stays in routes/web.php and requires its topic files inside the group, so the group's middleware
still applies to them. Each new file gets only the imports it uses. Cut points are line numbers in the original file
(checked against the line's text so a moved file fails loudly instead of cutting in the wrong place).

Usage: python3 docs/programme/refactoring/tools/split_web_routes.py <app root>
"""
import re
import sys

root = sys.argv[1]
path = root + '/routes/web.php'
lines = open(path).read().split('\n')

def find(text, after=0):
    for n in range(after, len(lines)):
        if lines[n].startswith(text):
            return n
    raise SystemExit('not found: ' + text)

uses = [l for l in lines if re.match(r'^use [A-Za-z0-9\\]+( as [A-Za-z0-9]+)?;$', l)]
doc_start = find('/*')
doc_end = find('*/', doc_start)
public_start = find("Route::post('/csp-report'")
group_open = find("Route::middleware(['auth:sanctum', 'verified'])->group(function () {")
group_close = find('});', group_open)
pages_start = find('// -------------------------------------------------------', group_close)

# Topic files inside the group, each starting at a heading line (indented by 4 in the original).
inner = [
    ('account', '    // Dashboard Pages', 'The dashboard, the platform switcher and the platform catalogue, licences, and the people in the company.'),
    ('business', '    // Business identity (R-29)', "A company's own pages, booking set-up, profile, workspace, journey, processes, inbox and verification."),
    ('knowledge', '    // Composer lookups (R-16)', 'Questions, solutions, topics, the verified library, profiles, reputation and notifications.'),
    ('points-moderation', '    // Dot Points:', 'Dot Points, and moderation of reports, appeals and the audit trail.'),
    ('earn', '    // R-76 P1: the gig board, the signed-in side.', 'The gig board, Earn, business packs and their review queues.'),
]
starts = []
for _, head, _ in inner:
    n = find(head, group_open)
    # Take the dashes line above the heading too when there is one.
    if lines[n - 1].strip().startswith('// ---') or lines[n - 1].strip().startswith('// // ---'):
        n -= 1
    starts.append(n)
assert starts[0] > group_open and starts == sorted(starts)

def imports_for(body):
    text = '\n'.join(body)
    out = []
    for u in uses:
        name = u[:-1].split(' as ')[-1].split('\\')[-1]
        if re.search(r'(?<![A-Za-z0-9_\\])' + re.escape(name) + r'(?![A-Za-z0-9_])', text):
            out.append(u)
    return out

def write(name, purpose, body, dedent):
    if dedent:
        body = [l[4:] if l.startswith('    ') else l for l in body]
    while body and body[0].strip() == '':
        body = body[1:]
    while body and body[-1].strip() == '':
        body = body[:-1]
    head = ['<?php', '', '/*', ' * ' + purpose, ' * Loaded from routes/web.php' + (', inside the signed-in group.' if dedent else '.') + ' Order matters: keep routes where they are.', ' */', '']
    imp = imports_for(body)
    content = head[:1] + [''] + imp + ([''] if imp else []) + head[2:] + body + ['']
    open(f'{root}/routes/web/{name}.php', 'w').write('\n'.join(content))
    return name

import os
os.makedirs(root + '/routes/web', exist_ok=True)

assert lines[group_open + 1].strip() == '', 'expected a blank line after the group opens'
pre_inner = lines[group_open + 2:starts[0]]
assert all(l.strip() == '' for l in pre_inner), 'unexpected lines before the first topic'

write('public', 'Pages and endpoints anyone may reach without signing in.', lines[public_start:group_open], False)
bounds = starts + [group_close]
for i, (name, _, purpose) in enumerate(inner):
    write(name, purpose, lines[bounds[i]:bounds[i + 1]], True)
write('pages', 'The outside pages: home, about, contact, help, status and the legal pages.', lines[pages_start:], False)

new = lines[:doc_end + 1] + ['', "require __DIR__.'/web/public.php';", '', lines[group_open]]
new += ["    require __DIR__.'/web/%s.php';" % name for name, _, _ in inner]
new += ['});', '', "require __DIR__.'/web/pages.php';", '']
# routes/web.php keeps only the imports it still uses.
new = [l for l in new if l not in uses]
new = new[:1] + [''] + imports_for(new) + new[1:]
text = '\n'.join(new)
text = re.sub(r'<\?php\n\n+', '<?php\n\n', text)
open(path, 'w').write(text)
