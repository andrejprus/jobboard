import json
from hashlib import sha256
import os
from pathlib import Path
import socket
import subprocess
import sys
import tempfile
import time
import unittest
from unittest.mock import MagicMock, Mock, patch

from tools.deployment.deployment_data import migrate_release, release_migrations, seed_release, send_data, verify_integrity

PROJECT = Path(__file__).resolve().parents[2]
MIGRATIONS = PROJECT / 'database/migrations'
FIRST_COMPANY_EXTENSION = '2026_12_26_000140_extend_company_public_profiles.php'


class MigrationReleaseTest(unittest.TestCase):
    def test_signed_handler_upgrades_existing_company_data_and_preserves_it_on_retry_and_failure(self):
        with tempfile.TemporaryDirectory() as folder:
            release = Path(folder)
            app_root = release / 'jobboard'
            migrations = app_root / 'database/migrations'
            migrations.mkdir(parents=True)
            (app_root / 'database/data').symlink_to(PROJECT / 'database/data', target_is_directory=True)
            for path in MIGRATIONS.glob('*_*.php'):
                if path.name < FIRST_COMPANY_EXTENSION:
                    (migrations / path.name).symlink_to(path)
            (app_root / 'vendor').mkdir()
            (app_root / 'vendor/autoload.php').symlink_to(PROJECT / 'vendor/autoload.php')
            (app_root / 'bootstrap').mkdir()
            (app_root / 'bootstrap/app.php').write_text("""<?php
                $app = require getenv('RELEASE_PROJECT').'/bootstrap/app.php';
                $app->useDatabasePath(dirname(__DIR__).'/database');
                return $app;
            """)
            (release / 'database.sqlite').touch()
            storage = release / 'storage'
            for path in ['logs', 'app/private', 'framework/views', 'framework/cache', 'framework/sessions']:
                (storage / path).mkdir(parents=True)
            geography = release / 'geography'
            fixture = json.loads(subprocess.check_output(
                ['php', '-r', "echo json_encode(require 'tools/testing/browser-geography.php', JSON_THROW_ON_ERROR);"],
                cwd=PROJECT, text=True,
            ))
            files = {}
            for name, records in fixture.items():
                target = geography / name
                target.parent.mkdir(parents=True, exist_ok=True)
                payload = json.dumps(records, ensure_ascii=False).encode()
                target.write_bytes(payload)
                files[name] = {'sha256': sha256(payload).hexdigest(), 'records': len(records)}
            (geography / 'manifest.json').write_text(json.dumps({'version': 'release-fixture-v1', 'files': files}))
            env = dict(os.environ, APP_ENV='production', APP_KEY='base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=',
                       DB_CONNECTION='sqlite', DB_DATABASE=str(release / 'database.sqlite'), DB_URL='', LOG_CHANNEL='null',
                       CACHE_STORE='database', DB_CACHE_CONNECTION='sqlite', DB_CACHE_TABLE='cache',
                       RELEASE_PROJECT=str(PROJECT), LARAVEL_STORAGE_PATH=str(storage),
                       GEOGRAPHY_DATASET_PATH=str(geography),
                       APP_CONFIG_CACHE=str(release / 'config.cache'), APP_ROUTES_CACHE=str(release / 'routes.cache'),
                       APP_SERVICES_CACHE=str(release / 'services.php'), APP_PACKAGES_CACHE=str(release / 'packages.php'))
            bootstrap = """require 'vendor/autoload.php'; $app = require 'bootstrap/app.php';
                $kernel = $app->make(Illuminate\\Contracts\\Console\\Kernel::class); $kernel->bootstrap();"""

            def php(code):
                result = subprocess.run(['php', '-d', 'display_errors=stderr', '-r', bootstrap + code], cwd=app_root,
                                        env=env, text=True, capture_output=True)
                self.assertEqual(result.returncode, 0, result.stderr or result.stdout)
                return result.stdout

            php("""if ($kernel->call('migrate', ['--force' => true])) throw new RuntimeException($kernel->output());
                $user = App\\Models\\Users\\User::factory()->employer()->create();
                $company = App\\Models\\Companies\\Company::factory()->for($user, 'user')->create([
                    'slug' => 'migration-fixture', 'name' => 'Existing employer', 'description' => 'Manual text',
                ]);""")
            read_company = """$company = App\\Models\\Companies\\Company::query()->where('slug', 'migration-fixture')->sole();
                echo json_encode($company->only(['id','user_id','name','description','created_at','updated_at']));"""
            before = json.loads(php(read_company))
            for path in MIGRATIONS.glob('*_*.php'):
                if path.name >= FIRST_COMPANY_EXTENSION:
                    (migrations / path.name).symlink_to(path)
            remote = Mock()
            remote.put_bytes.side_effect = lambda name, data: (app_root / name).write_bytes(data)
            remote.delete.side_effect = lambda name: (app_root / name).unlink(missing_ok=True)
            with socket.socket() as available:
                available.bind(('127.0.0.1', 0))
                port = available.getsockname()[1]
            with subprocess.Popen(['php', '-S', f'127.0.0.1:{port}'], cwd=app_root, env=env,
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL) as server:
                try:
                    for _ in range(100):
                        try:
                            with socket.create_connection(('127.0.0.1', port), timeout=.2):
                                break
                        except OSError:
                            time.sleep(.025)
                    url = f'http://127.0.0.1:{port}'
                    rejected = send_data(remote, url, json.dumps({'migration_digest': sha256(b'mismatch').hexdigest()}).encode(),
                                         migrate_only=True)
                    self.assertEqual(rejected, {'complete': False, 'phase': 'migration', 'issue': 'migration-inventory'})
                    inventory = release_migrations(release)
                    pending = send_data(remote, url, json.dumps({'migration_digest': inventory[1]}).encode(), seed_system=True)
                    self.assertEqual(pending, {'complete': False, 'phase': 'migration', 'issue': 'migration-inventory'})
                    self.assertEqual(php("echo json_encode(Illuminate\\Support\\Facades\\Schema::hasColumn('companies','company_status'));"), 'false')
                    for _ in range(2):
                        migrate_release(remote, url, inventory)
                        self.assertEqual(json.loads(php(read_company)), before)
                    self.assertEqual(php("echo App\\Models\\Companies\\Company::query()->sole()->company_status->value;"), 'active')
                    unexpected = send_data(remote, url, json.dumps({
                        'migration_digest': inventory[1], 'class': 'DevelopmentSeeder',
                    }).encode(), seed_system=True)
                    self.assertEqual(unexpected, {'complete': False, 'phase': 'migration', 'issue': 'migration-inventory'})

                    receipt = seed_release(remote, url, inventory)
                    self.assertIs(receipt['integrity_valid'], True)
                    self.assertIs(receipt['foreign_keys_valid'], True)
                    self.assertEqual(receipt['driver'], 'sqlite')
                    self.assertEqual(set(receipt), {
                        'complete', 'driver', 'applied_release_migrations', 'migration_digest',
                        'system_seeded', 'integrity_valid', 'foreign_keys_valid', 'system_counts', 'lpk',
                    })
                    self.assertEqual(receipt['lpk']['coverage']['lt'], {'categories': 44, 'subcategories': 436, 'professions': 2608})
                    for count in receipt['system_counts'].values():
                        self.assertGreater(count, 0)
                    php("""App\\Models\\JobCategories\\ReferenceEntry::query()->where('kind','benefits')->firstOrFail()
                        ->forceFill(['name'=>'Administrator benefit'])->save();
                        App\\Models\\ContentManagement\\EditorialPublication::query()->where('slug','privacy')->where('locale','en')
                        ->firstOrFail()->forceFill(['title'=>'Administrator privacy policy'])->save();""")
                    self.assertEqual(seed_release(remote, url, inventory), receipt)
                    sample = json.loads(php("""echo json_encode([
                        App\\Models\\JobCategories\\ReferenceEntry::query()->where('kind','benefits')->where('name','Administrator benefit')->count(),
                        App\\Models\\ContentManagement\\EditorialPublication::query()->where('slug','privacy')->where('locale','en')->value('title'),
                        App\\Models\\Users\\User::query()->count(),
                        App\\Models\\Users\\User::query()->where('is_demo', true)->count(),
                    ]);"""))
                    self.assertEqual(sample, [1, 'Administrator privacy policy', 1, 0])
                    self.assertEqual(json.loads(php(read_company)), before)
                    failed = migrations / '9999_01_01_000000_fixture.php'
                    failed.write_text("""<?php return new class extends Illuminate\\Database\\Migrations\\Migration {
                        public function up(): void { throw new RuntimeException('fixture failure'); }
                    };""")
                    with self.assertRaisesRegex(ValueError, 'migration'):
                        migrate_release(remote, url, release_migrations(release))
                    self.assertEqual(json.loads(php(read_company)), before)
                    self.assertEqual(php("echo json_encode(in_array('9999_01_01_000000_fixture', $app->make('migrator')->getRepository()->getRan()));"), 'false')
                    self.assertFalse(any(app_root.glob('jobboard-stage-*.php')))
                    remote.get.assert_not_called()
                finally:
                    server.terminate()

    def test_system_preflight_rejects_an_incomplete_release_before_accessing_the_server(self):
        from tools.deployment.deployment_data import verify_system_release
        with tempfile.TemporaryDirectory() as folder:
            with self.assertRaisesRegex(ValueError, 'LPK'):
                verify_system_release(Path(folder))
        verify_system_release(PROJECT)

    def test_dry_run_validates_the_release_without_accessing_or_migrating_database_records(self):
        sys.path.insert(0, str(PROJECT / 'tools/deployment'))
        try:
            import ftp_release
        finally:
            sys.path.pop(0)
        with tempfile.TemporaryDirectory() as folder:
            release = Path(folder)
            migrations = release / 'jobboard/database/migrations'
            migrations.mkdir(parents=True)
            (migrations / '2026_01_01_fixture.php').touch()
            args = Mock(data_only=False, web_root='https://test.invalid', dry_run=True, merge_data=False, migrate=True, seed_system=True)
            with patch.object(ftp_release, 'release_files', side_effect=lambda *unused: {'public_html/.htaccess': None}), \
                    patch.object(ftp_release, 'verify_system_release') as verify, \
                    patch.object(ftp_release, 'public_router_status'), patch.object(ftp_release, 'make_plan', return_value=({}, set(), [], [])), \
                    patch.object(ftp_release, 'migrate_release') as migrate, patch.object(ftp_release, 'seed_release') as seed, \
                    patch.object(ftp_release, 'prepare_data') as collect, \
                    patch.object(ftp_release, 'report_lock'), patch.object(ftp_release, 'publish') as publish:
                ftp_release.run(Mock(), '/', release, args)
                verify.assert_called_once_with(release / 'jobboard')
                migrate.assert_not_called()
                seed.assert_not_called()
                collect.assert_not_called()
                publish.assert_not_called()

            args.dry_run = False
            args.initialize = False
            remote = MagicMock()
            with patch.object(ftp_release, 'release_files', side_effect=lambda *unused: {'public_html/.htaccess': None}), \
                    patch.object(ftp_release, 'verify_system_release') as verify, \
                    patch.object(ftp_release, 'public_router_status'), patch.object(ftp_release, 'Remote', return_value=remote), \
                    patch.object(ftp_release, 'make_plan', return_value=({}, {'pending'}, [], [])), \
                    patch.object(ftp_release, 'verify_web_root'), patch.object(ftp_release, 'publish') as publish, \
                    patch.object(ftp_release, 'migrate_release', side_effect=ValueError('fixture failure')) as migrate, \
                    patch.object(ftp_release, 'seed_release') as seed:
                with self.assertRaisesRegex(ValueError, 'fixture failure'):
                    ftp_release.run(Mock(), '/', release, args)
                publish.assert_called_once()
                seed.assert_not_called()
                remote.write_state.assert_not_called()

                migrate.side_effect = None
                seed.side_effect = ValueError('seed fixture failure')
                with self.assertRaisesRegex(ValueError, 'seed fixture failure'):
                    ftp_release.run(Mock(), '/', release, args)
                remote.write_state.assert_not_called()

                order = []
                publish.side_effect = lambda *unused, clean=False: self.assertFalse(clean) or order.append('publish')
                migrate.side_effect = lambda *unused: order.append('migrate')
                seed.side_effect = lambda *unused: order.append('seed')
                remote.write_state.side_effect = lambda *unused: order.append('state')
                ftp_release.run(Mock(), '/', release, args)
                self.assertEqual(order, ['publish', 'migrate', 'seed', 'state'])

    def test_unusable_local_data_stops_the_release_before_any_server_write(self):
        sys.path.insert(0, str(PROJECT / 'tools/deployment'))
        try:
            import deployment_data
            import ftp_release
        finally:
            sys.path.pop(0)
        for data_only in (False, True):
            with self.subTest(data_only=data_only):
                args = Mock(data_only=data_only, web_root='https://test.invalid', dry_run=False, merge_data=not data_only,
                            migrate=False, seed_system=False, initialize=False)
                remote = MagicMock()
                with patch.object(ftp_release, 'release_files', side_effect=lambda *unused: {'public_html/.htaccess': None}), \
                        patch.object(ftp_release, 'public_router_status'), patch.object(ftp_release, 'Remote', return_value=remote), \
                        patch.object(ftp_release, 'make_plan', return_value=({}, set(), [], [])), \
                        patch.object(deployment_data, 'collect_data', side_effect=ValueError('fixture export failure')), \
                        patch.object(ftp_release, 'verify_web_root') as verify, patch.object(ftp_release, 'publish') as publish:
                    with self.assertRaisesRegex(ValueError, 'fixture export failure'):
                        ftp_release.run(Mock(), '/', Path('unused'), args)
                remote.lock.assert_not_called()
                verify.assert_not_called()
                publish.assert_not_called()

    def test_missing_operator_translation_or_wrong_release_rejects_receipt(self):
        from tools.deployment.deployment_data import verify_occupations
        directory = PROJECT / 'database/data'
        digest = sha256((directory / 'occupations/lpk/catalog.json').read_bytes()).hexdigest()
        locales = json.loads((directory / 'system/locales.json').read_text(encoding='utf-8'))['locales']
        rows = {code: {'categories': 44, 'subcategories': 436, 'professions': 2608} for code in locales}
        verify_occupations({'sha256': digest, 'coverage': rows}, directory)
        with self.assertRaisesRegex(ValueError, 'версию'):
            verify_occupations({'sha256': 'wrong', 'coverage': rows}, directory)
        rows['lt']['professions'] -= 1
        with self.assertRaisesRegex(ValueError, 'переводов'):
            verify_occupations({'sha256': digest, 'coverage': rows}, directory)
        del rows['lt']
        with self.assertRaisesRegex(ValueError, 'переводов'):
            verify_occupations({'sha256': digest, 'coverage': rows}, directory)

    def test_seed_system_requires_verified_migrations(self):
        command = [sys.executable, str(PROJECT / 'tools/deployment/ftp_release.py'), '--seed-system', '--web-root', 'https://test.invalid']
        result = subprocess.run(command, cwd=PROJECT, text=True, capture_output=True)
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('Для --seed-system укажите --migrate', result.stderr)

    def test_rejects_conflicting_options_before_connecting(self):
        command = [sys.executable, str(PROJECT / 'tools/deployment/ftp_release.py'), '--migrate', '--web-root', 'https://test.invalid']
        for flag in ['--initialize', '--merge-data', '--data-only']:
            with self.subTest(flag=flag):
                result = subprocess.run([*command, flag], cwd=PROJECT, text=True, capture_output=True)
                self.assertNotEqual(result.returncode, 0)
                self.assertIn('Для --migrate нужен --web-root', result.stderr)

    def test_rejects_an_incomplete_server_receipt(self):
        with tempfile.TemporaryDirectory() as root:
            migrations = Path(root) / 'jobboard/database/migrations'
            migrations.mkdir(parents=True)
            (migrations / '2026_01_01_fixture.php').touch()
            with patch('tools.deployment.deployment_data.send_data', return_value={
                    'complete': True, 'applied_release_migrations': 1, 'migration_digest': 'different',
            }), self.assertRaisesRegex(ValueError, 'Журнал'):
                migrate_release(Mock(), 'https://test.invalid', release_migrations(Path(root)))

    def test_seed_receipt_requires_verified_integrity(self):
        digest = sha256(b'migrations').hexdigest()
        with patch('tools.deployment.deployment_data.send_data', return_value={
            'complete': True, 'applied_release_migrations': 1, 'migration_digest': digest,
            'driver': 'sqlite', 'system_seeded': True, 'foreign_keys_valid': True, 'integrity_valid': False,
        }), self.assertRaisesRegex(ValueError, 'целостность SQLite'):
            seed_release(Mock(), 'https://test.invalid', (1, digest))

    def test_mysql_receipt_requires_verified_constraints_and_schema(self):
        receipt = {'driver': 'mysql', 'foreign_keys_valid': True, 'integrity_valid': True,
                   'checked': {'tables': 2, 'foreign_keys': 1}}
        self.assertEqual(verify_integrity(receipt), 'MySQL')
        self.assertEqual(verify_integrity({**receipt, 'driver': 'mariadb'}), 'MariaDB')
        digest = sha256(b'migrations').hexdigest()
        migrated = {'complete': True, 'applied_release_migrations': 1, 'migration_digest': digest}
        with patch('tools.deployment.deployment_data.send_data', return_value={**migrated, **receipt}):
            migrate_release(Mock(), 'https://test.invalid', (1, digest))
        for invalid in [{'driver': None}, {'driver': 'invalid'}, {'integrity_valid': False},
                        {'foreign_keys_valid': False}, {'checked': None},
                        {'checked': {'tables': 1, 'foreign_keys': 0}},
                        {'checked': {'tables': True, 'foreign_keys': 1}}]:
            with self.subTest(invalid=invalid), self.assertRaises(ValueError):
                verify_integrity({**receipt, **invalid})
            with self.subTest(invalid=invalid), self.assertRaises(ValueError), patch(
                'tools.deployment.deployment_data.send_data', return_value={**migrated, **receipt, **invalid}
            ):
                migrate_release(Mock(), 'https://test.invalid', (1, digest))

    @unittest.skipUnless(os.getenv('JOBBOARD_TEST_MYSQL') == '1', 'Requires an isolated local MariaDB test schema')
    def test_mysql_integrity_rejects_orphaned_composite_and_self_references(self):
        code = r"""
        use Illuminate\Database\Capsule\Manager;
        use Illuminate\Database\Schema\Blueprint;
        require 'vendor/autoload.php';
        require 'tools/deployment/merge-release-data.php';
        $capsule = new Manager;
        $config = ['driver'=>'mysql', 'host'=>'127.0.0.1', 'port'=>3306, 'username'=>'root',
                   'password'=>'', 'database'=>'', 'charset'=>'utf8mb4', 'collation'=>'utf8mb4_bin'];
        $capsule->addConnection($config, 'control');
        $capsule->bootEloquent();
        $control = $capsule->getConnection('control')->getSchemaBuilder();
        $name = 'jobboard_test_'.bin2hex(random_bytes(12));
        $control->createDatabase($name);
        try {
            $config['database'] = $name;
            $capsule->addConnection($config);
            $db = $capsule->getConnection();
            $schema = $db->getSchemaBuilder();
            $schema->create('regions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('country');
                $table->foreignId('parent_id')->nullable()->constrained('regions');
                $table->unique(['id', 'country']);
            });
            $schema->create('cities', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('country');
                $table->unsignedBigInteger('region_id')->nullable();
                $table->foreign(['region_id', 'country'])->references(['id', 'country'])->on('regions');
            });
            deploymentDataQuery($db, 'regions')->insert(['id'=>1, 'country'=>1]);
            deploymentDataQuery($db, 'cities')->insert([['id'=>1,'region_id'=>1,'country'=>1],
                                                        ['id'=>2,'region_id'=>null,'country'=>2]]);
            $results = [deploymentMysqlIntegrity($db)];
            foreach ([['cities', 'country'], ['regions', 'parent_id']] as [$table, $column]) {
                $schema->withoutForeignKeyConstraints(fn () => deploymentDataQuery($db, $table)->whereKey(1)->update([$column=>2]));
                try {
                    $results[] = deploymentMysqlIntegrity($db);
                } catch (RuntimeException $error) {
                    $results[] = $error->getMessage();
                }
                deploymentDataQuery($db, $table)->whereKey(1)->update([$column=>$table === 'cities' ? 1 : null]);
            }
            $results[] = deploymentMysqlIntegrity($db);
            echo json_encode($results);
        } finally {
            $control->dropDatabaseIfExists($name);
        }
        """
        output = subprocess.check_output(['php', '-d', 'memory_limit=256M', '-r', code], cwd=PROJECT, text=True)
        expected = {'tables': 2, 'foreign_keys': 2}
        self.assertEqual(json.loads(output), [expected, 'Foreign key check failed', 'Foreign key check failed', expected])
