"""Build or verify the editorial JobBoard translation manifest without network access."""
import argparse
import hashlib
import json
from pathlib import Path
import unicodedata

DATA = Path(__file__).resolve().parents[2] / 'database/data'
ROOT = DATA / 'occupations'
BRANCHES = ROOT / 'jobboard-branches.txt'
DIRECTORY = ROOT / 'translations/branches'


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def generate():
    lines = [row.split('|') for row in BRANCHES.read_text(encoding='utf-8').splitlines()]
    result = {'schema_version': 1, 'source': 'JobBoard', 'source_sha256': sha(BRANCHES), 'files': {}}
    expected = set(json.loads((DATA / 'system/locales.json').read_text(encoding='utf-8'))['locales']) - {'en'}
    for locale in sorted(expected):
        path = DIRECTORY / f'{locale}.txt'
        translations = path.read_text(encoding='utf-8').splitlines()
        if len(translations) != len(lines):
            raise ValueError(f'Incomplete branch file for {locale}')
        count = 0
        for (code, _, names), translation in zip(lines, translations):
            owner, values = translation.split('|')
            labels = values.split(';')
            if owner != code or len(labels) != len(names.split(';')):
                raise ValueError(f'Misaligned branch {code}/{locale}')
            if len({s.casefold() for s in labels}) != len(labels):
                raise ValueError(f'Duplicate labels within branch {code}/{locale}')
            for label in labels:
                if not label or label.strip() != label or not unicodedata.is_normalized('NFC', label):
                    raise ValueError(f'Missing or invalid label in {code}/{locale}')
            count += len(labels)
        result['files'][locale] = dict(rows=count, sha256=sha(path), source='JobBoard')
    return result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    manifest = DIRECTORY / 'manifest.json'
    result = generate()
    if args.check:
        if result != json.loads(manifest.read_text(encoding='utf-8')):
            parser.exit(1, 'Branch translation manifest is stale.\n')
    else:
        manifest.write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
    print('JobBoard branch translations:', sum(entry['rows'] for entry in result['files'].values()))
