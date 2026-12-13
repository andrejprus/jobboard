#!/usr/bin/env python3
"""Verify the bundled Lithuanian LPK 2023 names and codes against both official releases."""

import csv
import hashlib
import io
import json
import re
import unicodedata
import zipfile
from pathlib import Path
from urllib.request import Request, urlopen
from xml.etree import ElementTree


CATALOG = Path(__file__).resolve().parents[2] / 'database/data/occupations/lpk/catalog.json'
LPK = 'https://www.profesijuklasifikatorius.lt/lt/'
OSP = ('https://osp.stat.gov.lt/documents/10180/11799020/'
       'LPK%2B2023_2024-07-02.xlsx/e3a8f789-dd98-4ed8-9af0-745e0f276156')
OSP_SHA256 = '9d161837a002942e5b4c712e916fac5e655ce88e98bf2c8ee2f86050b3a750b2'


def fetch(url):
    with urlopen(Request(url, headers={'User-Agent': 'JobBoard LPK verifier'}), timeout=45) as response:
        return response.read()


def archive():
    # This dated workbook predates corrections on the LPK website.
    raw = fetch(OSP)
    if hashlib.sha256(raw).hexdigest() != OSP_SHA256:
        raise ValueError('The 2024-07-02 OSP workbook has changed. Inspect the new release.')
    with zipfile.ZipFile(io.BytesIO(raw)) as workbook:
        strings = ElementTree.fromstring(workbook.read('xl/sharedStrings.xml'))
        names = [''.join(t.text or '' for t in s.iterfind('.//{*}t')) for s in strings]
        rows = ElementTree.fromstring(workbook.read('xl/worksheets/sheet1.xml')).find('{*}sheetData')
        # Both columns are strings. Codes such as 011001 must never pass through an integer.
        return [[names[int(c.findtext('{*}v'))] for c in row[:2]] for row in rows]


def normalize(name):
    return ' '.join(unicodedata.normalize('NFC', name).split())


def index(rows, lengths):
    result = {}
    for code, name, *_ in rows:
        if not re.fullmatch('[0-9]+', code) or len(code) not in lengths or code in result or not normalize(name):
            raise ValueError(f'Invalid or duplicate LPK entry: {code!r}')
        result[code] = normalize(name)
    return result


def download(path):
    content = fetch(LPK + path).decode('utf-8-sig')
    return list(csv.reader(io.StringIO(content), strict=True))


def compare(local, official):
    return {
        'missing_in_catalog': sorted(official.keys() - local.keys()),
        'extra_in_catalog': sorted(local.keys() - official.keys()),
        'different_names': sorted(k for k in local.keys() & official.keys() if local[k] != official[k]),
    }


def digest(entries):
    # Reproduce the offline verification in LpkSourceTest without saving another copy.
    pairs = ''.join(f'{code}\t{entries[code]}\n' for code in sorted(entries))
    return hashlib.sha256(pairs.encode('utf-8')).hexdigest()


def main():
    catalog = json.loads(CATALOG.read_text(encoding='utf-8'))
    workbook = archive()
    groups = download('data-export/profesiju-grupes/csv')
    professions = download('export-data/profesijos')
    if any(rows[0][:2] != ['Kodas', 'Pavadinimas'] for rows in [workbook, groups, professions]):
        raise ValueError('Unexpected LPK column names')
    if professions[0][5] != 'Pogrupis':
        raise ValueError('Missing LPK subgroup column')

    historical = index(workbook[1:], {1, 2, 3, 4, 6})
    current = index(groups[1:], {1, 2, 3, 4})
    current.update(index(professions[1:], {6}))
    invalid_paths = [
        row[0] for row in professions[1:] if current.get(row[0][:4]) != normalize(row[5])
    ]
    invalid_parents = [row['code'] for row in catalog['occupations'] if row['code'][:4] != row['subcategory_code']]
    report = {'invalid_source_paths': invalid_paths, 'invalid_catalog_parents': invalid_parents}
    valid = not (invalid_paths or invalid_parents)
    # The website's navigation categories are editorial. Only these two levels are official LPK data.
    for kind, width in [('subcategories', 4), ('occupations', 6)]:
        local = index(((row['code'], row['labels']['lt']) for row in catalog[kind]), {width})
        live = {k: v for k, v in current.items() if len(k) == width}
        old = {k: v for k, v in historical.items() if len(k) == width}
        active = compare(local, live)
        archived = compare(local, old)
        report[kind] = {
            'count': len(local), 'lpk_sha256': digest(live),
            'current_lpk': active, 'osp_2024_07_02': archived,
        }
        # Archived label changes are reported, never applied over the current classification.
        if not local or any(active.values()) or archived['missing_in_catalog'] or archived['extra_in_catalog']:
            valid = False

    print(json.dumps(report, indent=2))
    if not valid:
        raise SystemExit('LPK source verification failed')


if __name__ == '__main__':
    main()
