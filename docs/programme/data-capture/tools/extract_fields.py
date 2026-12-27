"""Extract every form control from the Blade views: one JSON row per control."""
import json
import re
import sys
from pathlib import Path

root = Path(sys.argv[1])
views = root / 'resources' / 'views'
TAG = re.compile(r'<(input|select|textarea|x-form\.[a-z-]+|x-jet-input|x-jet-checkbox|x-input|x-checkbox)\b((?:->|=>|[^>])*)>', re.S)
ATTR = re.compile(r'([:@\w.\-]+)\s*=\s*"((?:[^"\\]|\\.)*)"', re.S)
FORM = re.compile(r'<form\b((?:->|=>|[^>])*)>', re.S)
rows = []
for f in sorted(views.rglob('*.blade.php')):
    rel = str(f.relative_to(views))
    if rel.startswith('vendor/'):
        continue
    src = f.read_text(errors='replace')
    forms = [(m.start(), m.group(1)) for m in FORM.finditer(src)]
    ends = [m.start() for m in re.finditer(r'</form>', src)]
    for m in TAG.finditer(src):
        tag, raw = m.group(1), m.group(2)
        a = {k.lower(): re.sub(r'\s+', ' ', v).strip() for k, v in ATTR.findall(raw)}
        bare = set(re.findall(r'(?<![="\w.-])(required|multiple|disabled|readonly|autofocus)(?![="\w-])', ATTR.sub('', raw)))
        typ = a.get('type', '')
        if tag == 'input' and typ in ('hidden', 'submit', 'button') or a.get('name') in ('_token', '_method'):
            continue
        action = ''
        for pos, fraw in reversed(forms):
            if pos < m.start() and not any(pos < e < m.start() for e in ends):
                fa = dict((k.lower(), v) for k, v in ATTR.findall(fraw))
                action = fa.get('action', '') or fa.get('wire:submit', '') or fa.get('wire:submit.prevent', '')
                break
        ident = a.get('id', '')
        label = ''
        if ident:
            lm = re.search(r'<label\b[^>]*for="' + re.escape(ident) + r'"[^>]*>(.*?)</label>', src, re.S)
            if lm:
                label = re.sub(r'\s+', ' ', re.sub(r'<[^>]+>', '', lm.group(1))).strip()
        if not label:
            label = a.get('label', '') or a.get('aria-label', '')
        model = next((v for k, v in a.items() if k.startswith('wire:model')), '')
        rows.append({
            'view': rel, 'line': src.count('\n', 0, m.start()) + 1, 'tag': tag, 'type': typ,
            'name': a.get('name', '') or a.get(':name', ''), 'model': model, 'label': label[:90], 'action': re.sub(r'\s+', ' ', action)[:110],
            'required': 'required' in bare or 'required' in a or ':required' in a,
            'maxlength': a.get('maxlength', ''), 'pattern': a.get('pattern', ''), 'inputmode': a.get('inputmode', ''),
            'autocomplete': a.get('autocomplete', ''), 'placeholder': a.get('placeholder', '')[:60],
            'min': a.get('min', ''), 'max': a.get('max', ''), 'step': a.get('step', ''), 'accept': a.get('accept', ''),
            'multiple': 'multiple' in bare or 'multiple' in a, 'hint': bool(a.get('aria-describedby') or a.get('hint')),
        })
json.dump(rows, sys.stdout, indent=1)
