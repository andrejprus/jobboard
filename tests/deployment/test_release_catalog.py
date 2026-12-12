import hashlib
import json
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest

from tools.deployment.release_catalog import publish_data


class CatalogDistributionTest(unittest.TestCase):
    def test_only_reviewed_catalog_translations_enter_the_distribution(self):
        with TemporaryDirectory() as tmp:
            src = Path(tmp) / 'data'
            root = src / 'occupations/translations'
            reviewed = ['pl/desc-isco.tsv', 'ru/nace.tsv', 'branches/de.txt', 'notes/lt/directions-1.tsv']
            digest = hashlib.sha256(b'Published').hexdigest()
            for filename in reviewed:
                (root / filename).parent.mkdir(parents=True, exist_ok=True)
                (root / filename).write_bytes(b'Published')
            sources = {'manifest.json': 'pl/desc-isco.tsv', 'branches/manifest.json': 'de',
                       'notes/manifest.json': 'lt/directions-1.tsv'}
            for filename, key in sources.items():
                (root / filename).write_text(json.dumps({'files': {key: {'sha256': digest}}}))
            (src / 'company-management').mkdir()
            (src / 'company-management/nace-translations.json').write_text(json.dumps({'metadata': {
                'ru': {'file': 'occupations/translations/ru/nace.tsv', 'sha256': digest}}}))
            (root / 'corrections.jsonl').write_text('{}')
            (src / 'reference.tsv').write_text('Included')
            for unreviewed in ('notes/lt/directions-3.tsv', 'pl/desc-skills.tsv', 'branches/ex.txt'):
                (root / unreviewed).write_text('Not ready')
            target = Path(tmp) / 'dist'
            publish_data(src, target)
            installed = target / root.relative_to(src)
            self.assertEqual(sorted(reviewed), sorted(p.relative_to(installed).as_posix()
                             for p in installed.rglob('*') if p.suffix in ('.tsv', '.txt')))
            self.assertTrue((installed / 'corrections.jsonl').is_file())
            self.assertTrue((target / 'reference.tsv').is_file())
            self.assertEqual((root / 'pl/desc-skills.tsv').read_text(), 'Not ready')
            (root / 'pl/desc-isco.tsv').write_text('Corrupted')
            with self.assertRaises(ValueError):
                publish_data(src, Path(tmp) / 'corrupted')
