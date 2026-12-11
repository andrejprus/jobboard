import hashlib
import base64
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from tools.deployment.deployment_data import render_merge_handler


ROOT = Path(__file__).resolve().parents[2]
ENGINE = ROOT / 'tools/deployment/merge-release-data.php'
EXPORTER = ROOT / 'tools/deployment/export-release-data.php'
BOOT_ELOQUENT = r'''
    use App\Models\Geography\Country;
    use Illuminate\Database\Capsule\Manager;
    use Illuminate\Database\Schema\Blueprint;

    require dirname($argv[1], 3).'/vendor/autoload.php';
    require $argv[1];
    $capsule = new Manager;
    $capsule->addConnection(['driver' => 'sqlite', 'database' => $argv[2],
        'foreign_key_constraints' => true, 'transaction_mode' => 'IMMEDIATE']);
    $capsule->bootEloquent();
    $database = $capsule->getConnection();
    $schema = $database->getSchemaBuilder();
'''


def php_fixture(path, code, payload=None):
    result = subprocess.run(['php', '-d', 'display_errors=stderr', '-r', BOOT_ELOQUENT + code, str(ENGINE), str(path)],
                            input=json.dumps(payload), text=True, capture_output=True)
    if result.returncode:
        raise AssertionError(result.stderr)
    return json.loads(result.stdout) if result.stdout else None


class ReleaseDataTest(unittest.TestCase):
    def test_release_handler_compiles_with_the_injected_merge_engine(self):
        handler = render_merge_handler(b'{}', 'fixture-token')
        subprocess.run(['php', '-l'], input=handler, text=True, capture_output=True, check=True)

    def test_media_references_use_target_ids_and_reject_corrupt_images(self):
        with tempfile.TemporaryDirectory() as name:
            path = Path(name) / 'fixture.sqlite'
            path.touch()
            result = php_fixture(path, r'''
                $ids = ['avatar_assets' => ['1' => 80], 'job_listings' => ['2' => 90]];
                $user = deploymentDataRow('users', ['role' => 'seeker', 'avatar_asset_id' => 1], [], $ids);
                $cover = deploymentDataRow('media_attachments', [
                    'attachable_type' => 'App\\Models\\JobListing', 'attachable_id' => 2,
                ], [], $ids);
                $sha = hash('sha256', 'fixture image');
                $target = 'studio-media/'.$sha.'.webp';
                $asset = ['path' => $target, 'sha256' => $sha];
                $written = [];
                try {
                    deploymentDataWriteFiles('media_assets', $asset, [$target => base64_encode('incorrect')],
                        dirname($argv[2]), $written);
                    throw new RuntimeException('Corrupt file accepted');
                } catch (DeploymentDataConflict $conflict) {
                    $issue = $conflict->getMessage();
                }
                deploymentDataWriteFiles('media_assets', $asset, [$target => base64_encode('fixture image')],
                    dirname($argv[2]), $written);
                echo json_encode([$user['avatar_asset_id'], $cover['attachable_id'], $issue, count($written)]);
            ''')
            self.assertEqual(result, [80, 90, 'media-checksum', 1])

    def test_import_remaps_ids_and_preserves_simultaneous_remote_field_changes(self):
        with tempfile.TemporaryDirectory() as name:
            path = Path(name) / 'fixture.sqlite'
            path.touch()
            php_fixture(path, r'''
                $schema->create('categories', function (Blueprint $table): void {
                    $table->id();
                    $table->string('slug')->unique();
                    $table->string('name');
                });
                $schema->create('companies', function (Blueprint $table): void {
                    $table->id();
                    $table->string('slug')->unique();
                    $table->string('name');
                    $table->string('website');
                    $table->string('logo')->nullable();
                });
                $schema->create('company_profiles', function (Blueprint $table): void {
                    $table->foreignId('company_id')->primary()->constrained();
                    $table->text('media');
                    $table->string('cover_url');
                });
                $schema->create('job_listings', function (Blueprint $table): void {
                    $table->id();
                    $table->string('slug')->unique();
                    $table->string('title');
                    $table->string('title_echo')->virtualAs('title');
                    $table->unsignedInteger('views_count')->default(0);
                    $table->foreignId('category_id')->constrained();
                    $table->foreignId('company_id')->constrained();
                });
                $schema->create('deployment_data_links', function (Blueprint $table): void {
                    $table->string('source');
                    $table->string('table_name');
                    $table->string('source_key');
                    $table->string('target_key');
                    $table->text('field_hashes');
                    $table->unique(['source', 'table_name', 'source_key']);
                });
                $category = deploymentDataQuery($database, 'categories')->forceCreate(['slug' => 'server-only', 'name' => 'Server category']);
                $company = deploymentDataQuery($database, 'companies')->forceCreate([
                    'slug' => 'server-only', 'name' => 'Server company', 'website' => 'https://server.example',
                ]);
                deploymentDataQuery($database, 'job_listings')->forceCreate([
                    'slug' => 'server-only', 'title' => 'Server job', 'category_id' => $category->getKey(), 'company_id' => $company->getKey(),
                ]);
            ''')
            filename = '11111111-2222-3333-4444-555555555555.webp'
            company_photo = f'/api/v1/public/company-media/1/{filename}'
            rows = {
                'categories': [{'id': 1, 'slug': 'engineering', 'name': 'Engineering'}],
                'companies': [{'id': 1, 'slug': 'fixture-company', 'name': 'Fixture company',
                               'website': 'https://one.example', 'logo': company_photo}],
                'company_profiles': [{'company_id': 1, 'cover_url': company_photo, 'media': json.dumps({filename: 'cover'})}],
                'job_listings': [{'id': 1, 'slug': 'fixture-job', 'title': 'Fixture job', 'category_id': 1, 'company_id': 1,
                                  'title_echo': 'incorrect generated value', 'views_count': 3}],
            }

            def merge():
                return php_fixture(path, r'''
                    echo json_encode(mergeDeploymentData($database, json_decode(stream_get_contents(STDIN), true), dirname($argv[2])));
                ''', {'source': 'automated-test', 'tables': rows, 'files': {
                    f'company-media/1/{filename}': base64.b64encode(b'fixture image').decode(),
                }})

            self.assertEqual(merge()['inserted'], 4)
            self.assertEqual(merge()['inserted'], 0)
            self.assertEqual((path.parent / 'company-media' / '2' / filename).read_bytes(), b'fixture image')
            self.assertFalse((path.parent / 'company-media' / '1' / filename).exists())
            urls = php_fixture(path, r'''
                echo json_encode([deploymentDataQuery($database, 'companies')->whereKey(2)->value('logo'),
                    deploymentDataQuery($database, 'company_profiles')->where('company_id', 2)->value('cover_url')]);
                deploymentDataQuery($database, 'job_listings')->whereKey(2)->update(['views_count' => 17]);
            ''')
            self.assertEqual(urls, [company_photo.replace('/1/', '/2/')] * 2)
            rows['job_listings'][0]['views_count'] = 5
            self.assertEqual(merge()['conflicts'], 0)
            imported = php_fixture(path, r'''
                $imported = deploymentDataQuery($database, 'job_listings')->where('slug', 'fixture-job')->firstOrFail();
                echo json_encode($imported->getAttributes());
                deploymentDataQuery($database, 'companies')->where('slug', 'fixture-company')->update(['name' => 'Tester edit']);
            ''')
            self.assertEqual((imported['id'], imported['company_id'], imported['category_id']), (2, 2, 2))
            self.assertEqual(imported['title_echo'], 'Fixture job')
            self.assertEqual(imported['views_count'], 17)
            rows['companies'][0].update(name='Local edit', website='https://two.example')
            self.assertEqual(merge()['conflicts'], 1)
            saved = php_fixture(path, r'''
                $company = deploymentDataQuery($database, 'companies')->whereKey(2)->firstOrFail();
                echo json_encode([$company->name, $company->website,
                    deploymentDataQuery($database, 'job_listings')->whereKey(1)->value('title')]);
            ''')
            self.assertEqual(saved, ['Tester edit', 'https://two.example', 'Server job'])

    def test_export_uses_read_only_database_and_preserves_location_identity(self):
        with tempfile.TemporaryDirectory() as name:
            path = Path(name) / 'fixture.sqlite'
            path.touch()
            php_fixture(path, r'''
                $schema->create((new Country)->getTable(), function (Blueprint $table): void {
                    $table->id();
                    $table->string('code')->unique();
                });
                $schema->create('companies', function (Blueprint $table): void {
                    $table->id();
                    $table->string('name');
                    $table->string('name_echo')->virtualAs('name');
                    $table->foreignId('country_id')->constrained();
                });
                $schema->create('users', function (Blueprint $table): void {
                    $table->id();
                    $table->string('name');
                    $table->string('password');
                });
                $schema->create('unclaimed_rows', function (Blueprint $table): void {
                    $table->id();
                });
                $country = deploymentDataQuery($database, (new Country)->getTable())->forceCreate(['code' => 'LT']);
                deploymentDataQuery($database, 'companies')->forceCreate(['name' => 'Fixture company', 'country_id' => $country->getKey()]);
                deploymentDataQuery($database, 'users')->forceCreate(['name' => 'Fixture user', 'password' => 'fixture-secret']);
                deploymentDataQuery($database, 'unclaimed_rows')->forceCreate(['id' => 1]);
            ''')
            with path.open('rb') as fixture:
                digest = hashlib.sha256(fixture.read()).hexdigest()
            result = subprocess.run(['php', str(EXPORTER), str(path)], input='[]', text=True, capture_output=True, check=True)
            report = json.loads(result.stdout)
            self.assertNotIn('fixture-secret', result.stdout)
            self.assertEqual(report['tables']['users'], [{'id': 1, 'name': 'Fixture user'}])
            self.assertEqual(report['tables']['companies'], [{'id': 1, 'name': 'Fixture company', 'country_id': 1}])
            self.assertEqual(report['geography']['countries'], [{'id': 1, 'code': 'LT'}])
            self.assertEqual(report['excluded'], ['unclaimed_rows'])
            with path.open('rb') as fixture:
                self.assertEqual(hashlib.sha256(fixture.read()).hexdigest(), digest)
