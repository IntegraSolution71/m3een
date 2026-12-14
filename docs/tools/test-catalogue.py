"""Lists every automated test by area, for docs/functional-test-cases.md.

Usage: python3 docs/tools/test-catalogue.py > /tmp/catalogue.md
"""
import pathlib
import re
import sys

root = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else '.')
areas = {}
for path in sorted((root / 'tests').rglob('*Test.php')):
    rel = path.relative_to(root).as_posix()
    parts = rel.split('/')
    if parts[1] == 'Feature':
        area = parts[2] if len(parts) > 3 else 'General'
    else:
        area = parts[1]
    names = re.findall(r'public function (test_\w+)', path.read_text(encoding='utf-8'))
    areas.setdefault(area, []).append((rel, names))

total = sum(len(n) for files in areas.values() for _, n in files)
print(f'{total} test methods in {sum(len(f) for f in areas.values())} files.\n')
for area, files in areas.items():
    print(f'### {area}\n')
    for rel, names in files:
        print(f'**`{rel}`** ({len(names)})\n')
        for name in names:
            print(f'- {name[5:].replace("_", " ")}')
        print()
