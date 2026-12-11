#!/usr/bin/env python3
"""Reconcile editorial branches with preferred names and evidence in the versioned ESCO packs."""

import argparse
from collections import defaultdict
import gzip
import json
from pathlib import Path
import re
import subprocess


ROOT = Path(__file__).resolve().parents[2]
DATA = ROOT / 'database/data/occupations'
OUTPUT = DATA / 'jobboard-branch-links.json'
SUFFIXES = {
    'development': ('developer',), 'administration': ('administrator',), 'engineering': ('engineer',),
    'management': ('manager',), 'design': ('designer',), 'research': ('researcher',),
    'analysis': ('analyst',), 'consulting': ('consultant',), 'support': ('support technician', 'support specialist'),
    'instruction': ('instructor',), 'training': ('trainer',), 'planning': ('planner',),
    'maintenance': ('maintenance technician',), 'installation': ('installer',),
    'testing': ('tester', 'test engineer'), 'repair': ('repair technician', 'repairer'),
}


def normalize(text):
    return re.sub(r'[^a-z0-9]+', ' ', text.lower()).strip()


def branches():
    for line in (DATA / 'jobboard-branches.txt').read_text(encoding='utf-8').splitlines():
        root, title, labels = line.split('|')
        yield root, root, title
        for label in labels.split(';'):
            yield root, root + '--' + normalize(label).replace(' ', '-'), label


def records(name):
    with gzip.open(DATA / (name + '.jsonl.gz'), 'rt', encoding='utf-8') as stream:
        yield from map(json.loads, stream)


def occupation_uri(row):
    return row['uri'].split('/')[-1]


def reviewed_occupations(occupations):
    lookup = {row['labels']['en'].casefold(): occupation_uri(row) for row in occupations}
    for line in (DATA / 'jobboard-branch-review.txt').read_text(encoding='utf-8').splitlines():
        if not line or line.startswith('#'):
            continue
        root, labels, names = line.split('|')
        for label in labels.split(';'):
            code = root + '--' + normalize(label).replace(' ', '-')
            for name in names.split(';'):
                uri = lookup.get(name.casefold())
                if not uri:
                    raise ValueError(f'Unknown reviewed ESCO label {name!r} in {code}')
                yield code, uri


def build():
    occupations = [row for row in records('occupations') if '/occupation/' in row['uri']]
    code_map = json.loads(subprocess.check_output(
        ['php', '-r', 'echo json_encode(require $argv[1]);', str(DATA / 'isco-branches.php')]))
    topics = defaultdict(list)
    preferred = defaultdict(set)
    aliases = defaultdict(set)
    essential = defaultdict(list)
    primary = {}

    for row in occupations:
        uri = occupation_uri(row)
        code = row.get('code', '')
        primary[uri] = next((code_map[code[:length]] for length in range(4, 0, -1) if code[:length] in code_map), '')
        preferred[normalize(row['labels']['en'])].add(uri)
        for label in row.get('synonyms', {}).get('en', []):
            aliases[normalize(label)].add(uri)
        for skill in row.get('essential', []):
            essential[skill].append(uri)

    for row in records('skills'):
        # A preferred noun phrase names the activity, so its locale labels can be reused as a branch heading.
        topics[normalize(row['labels']['en'])].append(row)

    manual = defaultdict(set)
    for code, uri in reviewed_occupations(occupations):
        manual[code].add(uri)
    supplemental = defaultdict(set)
    official_units = {row['code'] for row in records('isco') if len(row.get('code', '')) == 4}
    supplemental_units = {}
    for line in (DATA / 'jobboard-isco-branches.txt').read_text(encoding='utf-8').splitlines():
        if not line or line.startswith('#'):
            continue
        isco, branch = line.split('|')
        if isco not in official_units or isco in supplemental_units:
            raise ValueError(f'Unknown or repeated ISCO-08 unit group: {isco}')
        supplemental_units[isco] = branch
    for row in occupations:
        uri = occupation_uri(row)
        branch = supplemental_units.get(row.get('code', '')[:4])
        if branch and not primary[uri]:
            supplemental[branch].add(uri)
    output = {}
    seen = set()
    for root, code, label in branches():
        if code in seen:
            raise ValueError(f'Duplicate editorial branch: {code}')
        seen.add(code)
        term = normalize(label)
        exact_topics = topics[term]
        labels = ({key: value for key, value in exact_topics[0]['labels'].items() if key != 'en'}
                  if len(exact_topics) == 1 else {})
        links = {}
        if code != root:
            variants = [term]
            for suffix, endings in SUFFIXES.items():
                if term.endswith(' ' + suffix):
                    variants.extend(term[:-len(suffix)] + ending for ending in endings)
            for index, variant in enumerate(variants):
                matches = preferred[variant]
                if len(matches) == 1:
                    links.update({uri: 'preferred' if index == 0 else 'equivalent-role' for uri in matches})
                elif not matches and len(aliases[variant]) == 1:
                    for uri in aliases[variant]:
                        if primary[uri].startswith(root + '--'):
                            links[uri] = 'alias-in-domain'
            if len(exact_topics) == 1:
                for uri in essential[exact_topics[0]['uri']]:
                    if primary[uri].startswith(root + '--'):
                        links.setdefault(uri, 'essential-in-domain')
            for uri in supplemental[code]:
                links.setdefault(uri, 'isco-unit')
            for uri in manual[code]:
                links[uri] = 'reviewed'
            links = {uri: source for uri, source in links.items() if primary[uri] != code}
        if labels or links:
            output[code] = {'labels': labels, 'links': links}

    unknown = (set(manual) | set(supplemental_units.values())) - seen
    if unknown:
        raise ValueError(f'Unknown editorial branch: {sorted(unknown)}')
    localized = set()
    for line in (DATA / 'jobboard-branch-labels.txt').read_text(encoding='utf-8').splitlines():
        branch, lt, ru = line.split('|')
        if branch not in seen or branch in localized or not lt.strip() or not ru.strip():
            raise ValueError(f'Invalid localized editorial branch: {branch}')
        localized.add(branch)
    return output


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--check', action='store_true')
    args = parser.parse_args()
    data = build()
    contents = json.dumps(data, ensure_ascii=False, sort_keys=True, indent=2) + '\n'
    if args.check:
        if not OUTPUT.is_file() or OUTPUT.read_text(encoding='utf-8') != contents:
            parser.exit(1, 'Editorial branch assignments differ from source evidence.\n')
    else:
        OUTPUT.write_text(contents, encoding='utf-8')
    print(f'Occupation branch links verified: {sum(bool(v["links"]) for v in data.values())} branches with secondary links, '
          f'{sum(len(v["links"]) for v in data.values())} assignments, '
          f'{sum(bool(v["labels"]) for v in data.values())} branches with source translations.')


if __name__ == '__main__':
    main()
