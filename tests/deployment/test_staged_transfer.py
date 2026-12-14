import base64
import json
import os
from pathlib import Path
import socket
import subprocess
import sys
import tempfile
import time
import unittest
from unittest.mock import Mock, patch

from tools.deployment import deployment_data
from test_data_merge import EXPORTER, php_fixture


PROJECT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(PROJECT / 'tools/deployment'))
import ftp_release  # noqa: E402
from ftp_release import export_revision  # noqa: E402
DOCUMENT = b'%PDF-1.4 fixture document'


def transfer_payload():
    """Local records whose identifiers are all taken on the server by other records."""
    path = 'company-documents/1/presentation.pdf'
    tables = {
        'categories': [{'id': 1, 'slug': 'fixture-category', 'name': 'Fixture category'}],
        'job_types': [{'id': 1, 'slug': 'fixture-type', 'name': 'Fixture type'}],
        'users': [{'id': 1, 'name': 'Local employer', 'email': 'local@example.org', 'role': 'employer'}],
        'companies': [{'id': 1, 'user_id': 1, 'name': 'Local company', 'slug': 'local-company'}],
        'company_offices': [{'id': 1, 'company_id': 1, 'name': 'Head office'}, {'id': 2, 'company_id': 1, 'name': 'Branch'}],
        'job_form_departments': [
            {'id': 1, 'company_id': 1, 'name': 'Parent', 'parent_id': None, 'location_id': 2},
            {'id': 2, 'company_id': 1, 'name': 'Child', 'parent_id': 1, 'location_id': 1},
        ],
        'company_profiles': [{'company_id': 1,
                              'media_metadata': json.dumps({'photo': {'location_id': 2, 'department_id': 2}})}],
        'company_documents': [{'id': 1, 'company_id': 1, 'type': 'presentation', 'visibility': 'private',
                               'title': 'Presentation', 'filename': 'presentation.pdf', 'path': path,
                               'mime': 'application/pdf', 'size_bytes': len(DOCUMENT)}],
        'job_listings': [{'id': 1, 'company_id': 1, 'category_id': 1, 'job_type_id': 1, 'company_office_id': 2,
                          'title': 'Local job', 'slug': 'local-job', 'description': 'Fixture', 'location': 'Fixture',
                          'status': 'active'}],
    }
    return {'source': 'staged-test', 'tables': tables, 'geography': {}, 'avatars': [], 'lookups': {},
            'files': {path: base64.b64encode(DOCUMENT).decode()}}


class ChunkPlanTest(unittest.TestCase):
    def test_occupation_and_skill_priorities_cannot_be_interrupted_between_job_and_details(self):
        payload = transfer_payload()
        payload['tables'].update({
            'job_form_details': [{'job_id': 1, 'data': json.dumps({'category_id': 1, 'required_skill_ids': [1]})}],
            'job_skill': [{'job_listing_id': 1, 'skill_id': 1}],
        })
        with patch.object(deployment_data, 'CHUNK_ROWS', 1):
            chunks = deployment_data.plan_chunks(payload)
        chunk, = [part['tables'] for part in chunks if 'job_listings' in part['tables']]
        for table in ('job_listings', 'job_form_details', 'job_skill'):
            self.assertEqual(chunk[table], payload['tables'][table])
            self.assertEqual(sum(len(part['tables'].get(table, [])) for part in chunks), 1)
        self.assertIn('saved_search_deliveries', deployment_data.EXCLUDED_TABLES)

    def test_every_record_travels_once_in_dependency_order_with_its_own_files(self):
        payload = transfer_payload()
        with patch.object(deployment_data, 'CHUNK_ROWS', 2):
            chunks = deployment_data.plan_chunks(payload)
        sent = [(table, row) for chunk in chunks for table, rows in chunk['tables'].items() for row in rows]
        order = list(deployment_data.load_registry())
        self.assertGreater(len(chunks), 3)
        self.assertEqual(sorted(json.dumps(item, sort_keys=True) for item in sent), sorted(
            json.dumps((table, row), sort_keys=True) for table, rows in payload['tables'].items() for row in rows))
        self.assertEqual([order.index(table) for table, _ in sent], sorted(order.index(table) for table, _ in sent))
        for chunk in chunks:
            expected = {path for table, rows in chunk['tables'].items() for row in rows
                        for path in deployment_data.linked_files(table, row) if path}
            self.assertEqual(set(chunk['files']), expected)

    def test_a_record_that_cannot_fit_one_request_stops_the_transfer_before_any_upload(self):
        with patch.object(deployment_data, 'MAX_PAYLOAD', deployment_data.CARRIED_IDS_RESERVE + 100):
            with self.assertRaisesRegex(ValueError, 'не помещается в одну передачу'):
                deployment_data.plan_chunks(transfer_payload())


class CatalogExportTest(unittest.TestCase):
    def test_only_catalog_rows_that_differ_from_a_fresh_installation_travel(self):
        schema = r'''
            $schema->create('skills', function (Blueprint $table): void { $table->id(); $table->string('name'); });
            $schema->create('reference_entries', function (Blueprint $table): void {
                $table->id(); $table->string('kind'); $table->string('code'); $table->string('name');
                $table->unsignedBigInteger('parent_id')->nullable();
            });
            $schema->create('companies', function (Blueprint $table): void { $table->id(); $table->string('slug'); });
            $schema->create('company_catalog_selections', function (Blueprint $table): void {
                $table->id(); $table->foreignId('company_id')->constrained();
                $table->foreignId('reference_id')->constrained('reference_entries');
            });
            $schema->create('job_form_departments', function (Blueprint $table): void {
                $table->id(); $table->foreignId('company_id')->constrained(); $table->unsignedBigInteger('manager_id')->nullable();
            });
            $add = fn (string $name, array $row) => deploymentDataQuery($database, $name)->forceCreate($row);
        '''
        with tempfile.TemporaryDirectory() as folder:
            local, baseline = Path(folder) / 'local.sqlite', Path(folder) / 'baseline.sqlite'
            local.touch()
            baseline.touch()
            php_fixture(local, schema + r'''
                foreach (['Shared', 'Added here'] as $name) { $add('skills', ['name' => $name]); }
                $add('reference_entries', ['kind' => 'benefits', 'code' => 'kept', 'name' => 'Kept']);
                $add('reference_entries', ['kind' => 'benefits', 'code' => 'edited', 'name' => 'Edited here']);
                $add('companies', ['slug' => 'fixture']);
                foreach ([1, 2] as $reference) { $add('company_catalog_selections', ['company_id' => 1, 'reference_id' => $reference]); }
                $add('job_form_departments', ['company_id' => 1, 'manager_id' => 9]);
            ''')
            php_fixture(baseline, schema + r'''
                $add('skills', ['id' => 7, 'name' => 'Shared']);
                $add('reference_entries', ['id' => 40, 'kind' => 'benefits', 'code' => 'kept', 'name' => 'Kept']);
                $add('reference_entries', ['id' => 41, 'kind' => 'benefits', 'code' => 'edited', 'name' => 'Installed']);
            ''')
            result = subprocess.run(['php', str(EXPORTER), str(local), str(baseline)], input='[]', text=True,
                                    capture_output=True, check=True)
        report = json.loads(result.stdout)
        self.assertEqual([row['name'] for row in report['tables']['skills']], ['Added here'])
        self.assertEqual([row['code'] for row in report['tables']['reference_entries']], ['edited'])
        self.assertEqual(report['lookups'], {'reference_entries': [{'id': 1, 'kind': 'benefits', 'code': 'kept'}]})
        self.assertEqual(report['catalog']['reference_entries'], {'total': 2, 'sent': 1})
        self.assertIsNone(report['tables']['job_form_departments'][0]['manager_id'])
        self.assertEqual(report['excluded'], ['job_form_departments.manager_id'])


class AccountMergeTest(unittest.TestCase):
    def test_linked_account_updates_preserve_identity_credentials_and_subsequent_server_edits(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / 'fixture.sqlite'
            path.touch()
            result = php_fixture(path, r'''
                $schema->create('users', function (Blueprint $table): void {
                    $table->id(); $table->string('name'); $table->string('email'); $table->string('role');
                    $table->string('password')->default('private'); $table->boolean('is_admin')->default(false);
                });
                $schema->create('deployment_data_links', function (Blueprint $table): void {
                    $table->string('source'); $table->string('table_name'); $table->string('source_key');
                    $table->string('target_key'); $table->text('field_hashes');
                    $table->unique(['source', 'table_name', 'source_key']);
                });
                $hash = fn (mixed $value) => hash('sha256', deploymentDataJson($value));
                foreach ([1, 2] as $id) {
                    deploymentDataQuery($database, 'users')->forceCreate(['id' => $id,
                        'name' => $id === 1 ? 'Initial' : 'Edited', 'email' => $id.'@example.org', 'role' => 'employer']);
                    deploymentDataQuery($database, 'deployment_data_links')->insert(['source' => 'site', 'table_name' => 'users',
                        'source_key' => deploymentDataJson(['id' => $id]), 'target_key' => deploymentDataJson(['id' => $id]),
                        'field_hashes' => deploymentDataJson(['name' => [$hash('Initial'), $hash('Initial')]])]);
                }
                $payload = ['source' => 'site', 'tables' => ['users' => [
                    ['id' => 1, 'name' => 'Updated', 'email' => 'new@example.org', 'role' => 'seeker', 'password' => 'ignored'],
                    ['id' => 2, 'name' => 'Initial', 'email' => '2@example.org', 'role' => 'employer'],
                ]]];
                $read = fn () => deploymentDataQuery($database, 'users')->orderBy('id')->pluck('name')->all();
                mergeDeploymentData($database, $payload, dirname($argv[2]));
                $first = $read();
                deploymentDataQuery($database, 'users')->whereKey(1)->update(['name' => 'Server']);
                mergeDeploymentData($database, $payload, dirname($argv[2]));
                $account = deploymentDataQuery($database, 'users')->whereKey(1)->firstOrFail();
                echo json_encode([$first, $read(), $account->role, $account->email, $account->password === 'private']);
            ''')
            self.assertEqual(result, [['Updated', 'Edited'], ['Server', 'Edited'], 'employer', '1@example.org', True])


class SchemaGuardTest(unittest.TestCase):
    def test_a_local_schema_that_differs_from_the_release_stops_before_any_server_write(self):
        with tempfile.TemporaryDirectory() as folder:
            application = Path(folder)
            (application / 'database/migrations').mkdir(parents=True)
            (application / 'database/migrations/2026_01_01_000000_released.php').write_text('')
            exported = json.dumps({'excluded': [], 'tables': {}, 'geography': {}, 'avatars': [], 'lookups': {},
                                   'catalog': {}, 'migrations': ['2026_01_02_000000_local_only']})
            with patch.object(deployment_data, 'local_data_source', return_value=(Path('local'), 'https://fixture.test')), \
                    patch.object(deployment_data, 'export_data', return_value=Mock(returncode=0, stdout=exported)), \
                    self.assertRaisesRegex(ValueError, '000000_released.*000000_local_only'):
                deployment_data.collect_data(application, 'site', 'https://board.example', application)


class RevisionExportTest(unittest.TestCase):
    def test_only_committed_files_reach_the_release_source(self):
        with tempfile.TemporaryDirectory() as folder:
            project = Path(folder) / 'project'
            project.mkdir()
            (project / 'vendor').mkdir()
            (project / 'node_modules').mkdir()

            def git(*arguments):
                subprocess.run(['git', '-C', str(project), '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.org',
                                '-c', 'core.hooksPath=/dev/null', *arguments], check=True, capture_output=True)

            git('init', '--quiet')
            (project / 'code.php').write_text('committed')
            git('add', 'code.php')
            git('commit', '--quiet', '-m', 'Fixture')
            (project / 'code.php').write_text('unfinished edit')
            (project / 'new-migration.php').write_text('unfinished file')
            target = Path(folder) / 'source'
            commit = export_revision('HEAD', target, project)
            self.assertEqual(len(commit), 40)
            self.assertEqual((target / 'code.php').read_text(), 'committed')
            self.assertFalse((target / 'new-migration.php').exists())
            self.assertTrue((target / 'vendor').is_symlink())
            self.assertFalse((target / 'node_modules').exists())
            with self.assertRaisesRegex(ValueError, 'не найдена'):
                export_revision('missing-revision', Path(folder) / 'other', project)

    def test_the_publisher_itself_runs_from_the_commit_against_the_project(self):
        with tempfile.TemporaryDirectory() as folder:
            project = Path(folder).resolve() / 'project'
            (project / 'tools/deployment').mkdir(parents=True)
            publisher = project / 'tools/deployment/ftp_release.py'
            publisher.write_text('''import json, os, pathlib, sys
modules = pathlib.Path(__file__).parents[2] / 'node_modules'
assert not modules.is_symlink()
assert (modules / 'release-icon/package.json').is_file()
assert not (modules / 'worktree-icon').exists()
pathlib.Path(os.environ['JOBBOARD_PUBLISHER_PROJECT'], 'seen.json').write_text(json.dumps(
    ['committed', __file__, sys.argv[1:], len(os.environ['JOBBOARD_PUBLISHER_COMMIT'])]))
''')
            icon = project / 'release-icon'
            icon.mkdir()
            (icon / 'package.json').write_text('{"name":"release-icon","version":"1.0.0"}')
            manifest = project / 'package.json'
            manifest.write_text('{"devDependencies":{"release-icon":"file:./release-icon"}}')
            npm_options = {'NODE_ENV': 'production', 'npm_config_offline': 'true', 'npm_config_loglevel': 'silent'}
            subprocess.run(['npm', 'install', '--package-lock-only', '--include=dev', '--no-audit', '--no-fund'],
                           cwd=project, env=dict(os.environ, **npm_options), check=True, capture_output=True)

            def git(*arguments):
                subprocess.run(['git', '-C', str(project), '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.org',
                                '-c', 'core.hooksPath=/dev/null', *arguments], check=True, capture_output=True)

            git('init', '--quiet')
            git('add', '.')
            git('commit', '--quiet', '-m', 'Fixture')
            revision = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=project, text=True).strip()
            publisher.write_text('raise SystemExit("an unfinished edit ran")')
            worktree_icon = project / 'node_modules/worktree-icon'
            worktree_icon.mkdir(parents=True)
            manifest.write_text('{"dependencies":{"worktree-icon":"file:./worktree-icon"}}')
            marker = project / 'seen.json'
            with patch.object(ftp_release, 'PROJECT', project), patch.object(ftp_release, 'PINNED_COMMIT', None), \
                    patch.dict(os.environ, npm_options), \
                    patch('sys.argv', ['ftp_release.py', '--dry-run']):
                self.assertEqual(ftp_release.main(), 0)
            kind, script, received, length = json.loads(marker.read_text())
            self.assertEqual((kind, received, length), ('committed', ['--dry-run'], 40))
            self.assertNotIn(str(project), script)
            self.assertTrue(worktree_icon.is_dir())
            self.assertFalse((project / 'node_modules/release-icon').exists())

            marker.unlink()
            git('add', 'package.json')
            git('commit', '--quiet', '-m', 'Mismatched lock fixture')
            with patch.object(ftp_release, 'PROJECT', project), patch.object(ftp_release, 'PINNED_COMMIT', None), \
                    patch.dict(os.environ, npm_options), patch.object(ftp_release, 'connection_settings') as settings:
                with patch('sys.argv', ['ftp_release.py', '--dry-run']):
                    self.assertEqual(ftp_release.main(), 1)
                    self.assertFalse(marker.exists())
                arguments = ['--revision', revision, '--dry-run']
                with patch('sys.argv', ['ftp_release.py', *arguments]):
                    self.assertEqual(ftp_release.main(), 0)
                    self.assertEqual(json.loads(marker.read_text())[2], arguments)
                settings.assert_not_called()


class StagedTransferTest(unittest.TestCase):
    def test_interrupted_transfer_is_repeated_and_every_reference_follows_the_new_identifiers(self):
        with tempfile.TemporaryDirectory() as folder:
            release = Path(folder)
            application = release / 'jobboard'
            (application / 'database').mkdir(parents=True)
            (application / 'database/migrations').symlink_to(PROJECT / 'database/migrations', target_is_directory=True)
            (application / 'database/data').symlink_to(PROJECT / 'database/data', target_is_directory=True)
            (application / 'vendor').mkdir()
            (application / 'vendor/autoload.php').symlink_to(PROJECT / 'vendor/autoload.php')
            (application / 'bootstrap').mkdir()
            (application / 'bootstrap/app.php').write_text("""<?php
                $app = require getenv('RELEASE_PROJECT').'/bootstrap/app.php';
                $app->useDatabasePath(dirname(__DIR__).'/database');
                return $app;
            """)
            database = release / 'database.sqlite'
            database.touch()
            storage = release / 'storage'
            for name in ('logs', 'app/private', 'framework/views', 'framework/cache', 'framework/sessions'):
                (storage / name).mkdir(parents=True)
            environment = dict(
                os.environ, APP_ENV='production', APP_KEY='base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=',
                DB_CONNECTION='sqlite', DB_DATABASE=str(database), DB_URL='', LOG_CHANNEL='null', CACHE_STORE='array',
                SESSION_DRIVER='array', QUEUE_CONNECTION='sync', RELEASE_PROJECT=str(PROJECT),
                LARAVEL_STORAGE_PATH=str(storage),
                **{f'APP_{name}_CACHE': str(release / f'{name.lower()}.php')
                   for name in ('CONFIG', 'ROUTES', 'SERVICES', 'PACKAGES', 'EVENTS')})
            bootstrap = """require 'vendor/autoload.php'; $app = require 'bootstrap/app.php';
                $kernel = $app->make(Illuminate\\Contracts\\Console\\Kernel::class); $kernel->bootstrap();"""
            completed = subprocess.run(
                ['php', '-d', 'display_errors=stderr', '-r', bootstrap + """
                    if ($kernel->call('migrate', ['--force' => true])) throw new RuntimeException($kernel->output());
                    $user = App\\Models\\Users\\User::query()->forceCreate(['name' => 'Server user',
                        'email' => 'server@example.org', 'password' => 'fixture-only', 'role' => 'employer']);
                    $company = App\\Models\\Companies\\Company::query()->forceCreate(['user_id' => $user->getKey(),
                        'name' => 'Server company', 'slug' => 'server-company', 'description' => 'Server', 'website' => 'https://server.example']);
                    App\\Models\\Companies\\CompanyOffice::query()->forceCreate(['company_id' => $company->getKey(),
                        'name' => 'Server office', 'location_type' => 'regional_office']);
                    App\\Models\\Jobs\\JobFormDepartment::query()->create(['company_id' => $company->getKey(), 'name' => 'Server department']);
                """], cwd=application, env=environment, text=True, capture_output=True, check=False)
            self.assertEqual(completed.returncode, 0, completed.stderr or completed.stdout)

            def inspect_fixture():
                check = Path(__file__).with_name('read-transfer-fixture.php').resolve()
                reply = subprocess.run(
                    ['php', '-d', 'display_errors=stderr', '-r', bootstrap + 'require $argv[1];', str(check)],
                    cwd=application, env=environment, text=True, capture_output=True, check=False)
                self.assertEqual(reply.returncode, 0, reply.stderr or reply.stdout)
                inspected = json.loads(reply.stdout)
                self.assertEqual(inspected['foreign_key_violations'], 0)
                self.assertTrue(inspected['integrity'])
                return inspected

            before = inspect_fixture()['server_offices']
            self.assertEqual(len(before), 1)
            remote = Mock()
            remote.put_bytes.side_effect = lambda name, data: (application / name).write_bytes(data)
            remote.delete.side_effect = lambda name: (application / name).unlink(missing_ok=True)
            payload = transfer_payload()
            with patch.object(deployment_data, 'CHUNK_ROWS', 2):
                chunks = deployment_data.plan_chunks(payload)
            data = (payload, [], chunks)
            with socket.socket() as available:
                available.bind(('127.0.0.1', 0))
                port = available.getsockname()[1]
            url = f'http://127.0.0.1:{port}'
            with subprocess.Popen(['php', '-S', f'127.0.0.1:{port}'], cwd=application, env=environment,
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL) as server:
                try:
                    for _ in range(100):
                        try:
                            with socket.create_connection(('127.0.0.1', port), timeout=.2):
                                break
                        except OSError:
                            time.sleep(.025)
                    original, sent = deployment_data.send_data, []

                    def lose_connection(remote, url, body):
                        if json.loads(body)['stage'] == 'rows':
                            sent.append(body)
                            if len(sent) == 3:
                                raise RuntimeError('connection lost')
                        return original(remote, url, body)

                    project = release / 'project'
                    with patch.object(deployment_data, 'send_data', lose_connection), \
                            self.assertRaisesRegex(RuntimeError, 'connection lost'):
                        deployment_data.sync_data(remote, project, url, data, application)
                    report = json.loads((project / '.unlazy/deploy-data/last-result.json').read_text())
                    self.assertIs(report['complete'], False)

                    total = sum(map(len, payload['tables'].values()))
                    summary = deployment_data.sync_data(remote, project, url, data, application)
                    self.assertEqual((summary['conflicts'], summary['details']), (0, []))
                    self.assertEqual(sum(summary[key] for key in ('inserted', 'updated', 'unchanged')), total)
                    self.assertGreater(summary['unchanged'], 0)
                    repeated = deployment_data.sync_data(remote, project, url, data, application)
                    self.assertEqual((repeated['inserted'], repeated['updated'], repeated['unchanged']), (0, 0, total))
                finally:
                    server.terminate()

            transferred = inspect_fixture()
            company = transferred['company']
            offices = transferred['offices']
            departments = {name: tuple(item) for name, item in transferred['departments'].items()}
            self.assertNotIn(before[0]['id'], offices.values())
            self.assertEqual(departments['Parent'][1:], (None, offices['Branch']))
            self.assertEqual(departments['Child'][1:], (departments['Parent'][0], offices['Head office']))
            self.assertEqual(transferred['job_offices'], [offices['Branch']])
            metadata = transferred['metadata']
            self.assertEqual(metadata['photo'], {'location_id': offices['Branch'], 'department_id': departments['Child'][0]})
            self.assertEqual(transferred['documents'], [f'company-documents/{company}/presentation.pdf'])
            self.assertEqual((storage / f'app/private/company-documents/{company}/presentation.pdf').read_bytes(), DOCUMENT)
            self.assertEqual(transferred['server_offices'], before)
            self.assertEqual(list(application.glob('jobboard-stage-*')), [])


if __name__ == '__main__':
    unittest.main()
