#!/usr/bin/env python3
"""Build a versioned, compact catalogue from the European Commission ESCO bulk API."""

import argparse
import concurrent.futures
from datetime import datetime, timezone
import gzip
import hashlib
from itertools import chain
import json
from pathlib import Path
import tempfile
import time
from urllib.parse import urlencode
from urllib.request import urlopen

API = 'https://ec.europa.eu/esco/api/resource/'
VERSION = 'v1.2.1'
LANGUAGES = set(json.loads((Path(__file__).resolve().parents[2] / 'database/data/system/locales.json').read_text())['locales'])
SCHEMES = {
    'occupations': ('occupation', 'http://data.europa.eu/esco/concept-scheme/occupations'),
    'skills': ('skill', 'http://data.europa.eu/esco/concept-scheme/skills'),
    'isco': ('concept', 'http://data.europa.eu/esco/concept-scheme/isco'),
    'nace': ('concept', 'http://data.europa.eu/ux2/nace2.1/nace2.1'),
}
PAGE_SIZE = 100


def fetch(resource, scheme, offset, version):
    params = urlencode(dict(isInScheme=scheme, selectedVersion=version, language='en', limit=PAGE_SIZE, offset=offset))
    for delay in (1, 3, 10, None):
        try:
            with urlopen(f'{API}{resource}?{params}', timeout=70) as response:
                return json.load(response)
        except (OSError, ValueError):
            if delay is None:
                raise
            time.sleep(delay)


def links(record, name):
    linked = record.get('_links', {}).get(name, [])
    return linked if isinstance(linked, list) else [linked]


def compact(record):
    uri = record['uri']
    expected_status = 'released' if uri.startswith('http://data.europa.eu/ux2/nace2.1/') else None
    if not uri.startswith('http://data.europa.eu/') or record.get('status', expected_status) != 'released':
        raise ValueError(f'Unexpected ESCO record {uri}')
    result = {
        'uri': uri,
        'labels': {lang: label for lang, label in record['preferredLabel'].items() if lang in LANGUAGES},
    }
    descriptions = {
        lang: value['literal'] for lang, value in (record.get('description') or {}).items()
        if lang in LANGUAGES and value.get('literal')
    }
    synonyms = {lang: words for lang, words in (record.get('alternativeLabel') or {}).items() if lang in LANGUAGES and words}
    if descriptions:
        result['descriptions'] = descriptions
    if synonyms:
        result['synonyms'] = synonyms
    if record.get('code'):
        result['code'] = record['code']
    for key, name in {
        'parents': ('broaderOccupation', 'broaderConcept', 'broaderSkill'),
        'essential': ('hasEssentialSkill',),
        'optional': ('hasOptionalSkill',),
        'related': ('relatedOccupation', 'relatedConcept'),
        'nace': ('hasNACECode',),
        'types': ('hasSkillType',),
        'regulation': ('regulatedProfessionNote',),
    }.items():
        values = sorted({item['uri'] for relation in name for item in links(record, relation) if 'uri' in item})
        if values:
            result[key] = values
    return result


def sha256(path):
    digest = hashlib.sha256()
    with path.open('rb') as stream:
        for data in iter(lambda: stream.read(1024 * 1024), b''):
            digest.update(data)
    return digest.hexdigest()


def manifest_entry(name, schema, directory, total):
    digest = sha256(directory / f'{name}.jsonl.gz')
    print(f'{name}: {total} rows, {digest}', flush=True)
    with gzip.open(directory / f'{name}.jsonl.gz', 'rt', encoding='utf-8') as stream:
        locales = sorted({locale for line in stream for locale in json.loads(line)['labels']})
    return dict(rows=total, sha256=digest, scheme=schema[1], resource=API + schema[0], locales=locales,
                downloaded_at=datetime.now(timezone.utc).isoformat(timespec='seconds'))


def pack(name, schema, directory, version, previous=None):
    first = fetch(*schema, 0, version)
    total = first['total']
    if total < 1:
        raise ValueError(f'Empty scheme {name}')
    seen = set()
    destination = directory / f'{name}.jsonl.gz'
    if previous and previous.get('rows') == total and previous.get('scheme') == schema[1] and destination.is_file():
        if sha256(destination) == previous.get('sha256'):
            return previous
    with tempfile.TemporaryDirectory(dir=directory) as work:
        temporary = Path(work) / destination.name
        with concurrent.futures.ThreadPoolExecutor(max_workers=4) as executor:
            rest = executor.map(lambda page: fetch(*schema, page, version), range(1, (total + PAGE_SIZE - 1) // PAGE_SIZE))
            with temporary.open('wb') as stream, gzip.GzipFile(filename='', fileobj=stream, mode='wb', mtime=0) as archive:
                for offset, page in enumerate(chain([first], rest)):
                    records = page['_embedded']
                    if page['total'] != total or page['offset'] != offset or len(records) != page['count']:
                        raise ValueError(f'Inconsistent page for {name} at {offset}')
                    for uri, record in records.items():
                        if uri in seen or record['uri'] != uri:
                            raise ValueError(f'Duplicate or mismatched URI {uri}')
                        seen.add(uri)
                        archive.write((json.dumps(compact(record), ensure_ascii=False, sort_keys=True, separators=(',', ':')) + '\n').encode())
        if len(seen) != total:
            raise ValueError(f'Missing {name}: expected {total}, received {len(seen)}')
        temporary.replace(destination)
    return manifest_entry(name, schema, directory, total)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('destination', type=Path)
    parser.add_argument('--version', default=VERSION, help='Official ESCO release, such as v1.2.1')
    parser.add_argument('--resume', action='store_true', help='Reuse packs with matching checksums in an existing manifest')
    args = parser.parse_args()
    args.destination.mkdir(parents=True, exist_ok=True)
    manifest_path = args.destination / 'esco-manifest.json'
    previous = json.loads(manifest_path.read_text()) if args.resume and manifest_path.is_file() else {}
    existing = previous.get('files', {}) if (
        previous.get('version') == args.version and previous.get('source') == API and previous.get('requested_locales') == sorted(LANGUAGES)
    ) else {}
    files = {name: pack(name, schema, args.destination, args.version, existing.get(name)) for name, schema in SCHEMES.items()}
    manifest = dict(schema_version=2, dataset='ESCO / ISCO-08 / NACE Rev. 2.1', version=args.version,
                    source=API, license='European Commission Decision 2011/833/EU',
                    license_url='https://eur-lex.europa.eu/eli/dec/2011/833/oj',
                    attribution='European Commission, ESCO. Filtered to project languages and fields.',
                    requested_locales=sorted(LANGUAGES),
                    locales=sorted({code for entry in files.values() for code in entry['locales']}), files=files)
    manifest_path.write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + '\n')


if __name__ == '__main__':
    main()
