"""Refactoring baseline (Phase 1): read-only. Finds blocks of 8 non-trivial lines repeated across files in app/,
resources/views and resources/js, ignoring spacing. Usage: python3 docs/programme/refactoring/tools/duplicates.py"""
import collections, hashlib, os, re

WINDOW = 8
TRIVIAL = {'}', '{', '];', '});', '@endif', '@endforeach', '</div>', '<?php'}
seen = collections.defaultdict(list)


def norm(line):
    return re.sub(r'\s+', ' ', line.strip())


for base in ['app', 'resources/views', 'resources/js']:
    for folder, _, files in os.walk(base):
        for name in files:
            if not name.endswith(('.php', '.js')):
                continue
            path = os.path.join(folder, name)
            lines = [norm(x) for x in open(path, errors='ignore')]
            keep = [i for i, x in enumerate(lines) if x and x not in TRIVIAL and not x.startswith(('use ', '//', '*', '/*', 'namespace '))]
            for k in range(len(keep) - WINDOW + 1):
                chunk = '\n'.join(lines[i] for i in keep[k:k + WINDOW])
                if len(chunk) >= 200:
                    seen[hashlib.md5(chunk.encode()).hexdigest()].append(path)

groups = [v for v in seen.values() if len(set(v)) > 1]
pairs = collections.Counter(tuple(sorted(set(v))) for v in groups)
print('repeated 8-line blocks across files:', len(groups))
for files, n in pairs.most_common(25):
    print(n, ' | '.join(files))
