from contextlib import closing
import json
from pathlib import Path
import sqlite3
import subprocess
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[2]
ENGINE = ROOT / 'tools/deployment/merge-release-data.php'


class MergeTest(unittest.TestCase):
    def test_import_remaps_ids_and_preserves_simultaneous_remote_field_changes(self):
        with tempfile.TemporaryDirectory() as name:
            path = Path(name) / 'fixture.sqlite'
            with closing(sqlite3.connect(path)) as database, database:
                database.executescript('''
                    CREATE TABLE categories(id INTEGER PRIMARY KEY, slug TEXT UNIQUE, name TEXT);
                    CREATE TABLE companies(id INTEGER PRIMARY KEY, slug TEXT UNIQUE, name TEXT, website TEXT);
                    CREATE TABLE job_listings(id INTEGER PRIMARY KEY, slug TEXT UNIQUE, title TEXT,
                        category_id INTEGER REFERENCES categories(id), company_id INTEGER REFERENCES companies(id));
                    CREATE TABLE deployment_data_links(source TEXT, table_name TEXT, source_key TEXT,
                        target_key TEXT, field_hashes TEXT, UNIQUE(source, table_name, source_key));
                    INSERT INTO categories VALUES(1, 'server-only', 'Server category');
                    INSERT INTO companies VALUES(1, 'server-only', 'Server company', 'https://server.example');
                    INSERT INTO job_listings VALUES(1, 'server-only', 'Server job', 1, 1);
                ''')
            rows = {
                'categories': [{'id': 1, 'slug': 'engineering', 'name': 'Engineering'}],
                'companies': [{'id': 1, 'slug': 'fixture-company', 'name': 'Fixture company', 'website': 'https://one.example'}],
                'job_listings': [{'id': 1, 'slug': 'fixture-job', 'title': 'Fixture job', 'category_id': 1, 'company_id': 1}],
            }

            def merge():
                return subprocess.run(['php', '-r', '''
                    require $argv[1];
                    $db = new PDO('sqlite:'.$argv[2]);
                    echo json_encode(mergeDeploymentData($db, json_decode(stream_get_contents(STDIN), true), dirname($argv[2])));
                ''', str(ENGINE), str(path)], input=json.dumps({'source': 'automated-test', 'tables': rows}),
                    text=True, capture_output=True, check=True)

            first = json.loads(merge().stdout)
            self.assertEqual(first['inserted'], 3)
            self.assertEqual(json.loads(merge().stdout)['inserted'], 0)
            with closing(sqlite3.connect(path)) as database, database:
                cur = database.execute('SELECT j.id, j.company_id, j.category_id FROM job_listings j WHERE slug=?', ('fixture-job',))
                self.assertEqual(cur.fetchone(), (2, 2, 2))
                database.execute("UPDATE companies SET name='Tester edit' WHERE slug='fixture-company'")
            rows['companies'][0].update(name='Local edit', website='https://two.example')
            second = json.loads(merge().stdout)
            self.assertEqual(second['conflicts'], 1)
            with closing(sqlite3.connect(path)) as database:
                self.assertEqual(database.execute('SELECT name,website FROM companies WHERE id=2').fetchone(),
                                 ('Tester edit', 'https://two.example'))
                self.assertEqual(database.execute('SELECT title FROM job_listings WHERE id=1').fetchone(), ('Server job',))
                self.assertEqual(list(database.execute('PRAGMA foreign_key_check')), [])
