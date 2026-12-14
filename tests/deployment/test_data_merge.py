import hashlib
import base64
import json
from pathlib import Path
import subprocess
import tempfile
import unittest
from urllib.parse import quote
from unittest.mock import patch
from tools.deployment.deployment_data import collect_data, linked_files, render_release_handler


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
    def test_installation_overview_counts_owners_by_admin_level_and_never_lists_account_details(self):
        report = php_fixture(':memory:', r'''
            function config($key) { return 'array'; }
            function base_path() { return getcwd(); }
            function request() { return Illuminate\Http\Request::create('https://fixture.invalid'); }
            require dirname($argv[1]).'/installation-records.php';
            $schema->create('users', function (Blueprint $table): void {
                $table->id();
                $table->boolean('is_admin');
                $table->string('admin_level')->nullable();
                $table->timestamp('two_factor_confirmed_at')->nullable();
            });
            deploymentDataQuery($database, 'users')->insert([
                ['is_admin' => true, 'admin_level' => 'owner', 'two_factor_confirmed_at' => '2026-01-01'],
                ['is_admin' => true, 'admin_level' => 'moderator', 'two_factor_confirmed_at' => null],
                ['is_admin' => false, 'admin_level' => null, 'two_factor_confirmed_at' => null],
            ]);
            echo installationJson(installationOverview($database));
        ''')
        self.assertEqual(report['tables'], {'users': 3})
        self.assertEqual(report['administrators'], 2)
        self.assertEqual(report['owners'], 1)
        self.assertEqual(report['accounts_with_2fa'], 1)
        self.assertNotIn('moderator', json.dumps(report))

    def test_candidate_covers_require_a_supported_owner_and_matching_bytes(self):
        image = 'career-covers/0239b956-9017-4fe2-9c84-37746c470656.webp'
        path_to_avatar = 'career-avatars/a9235956-9017-4fe2-9c84-37746c470676.webp'
        self.assertEqual(linked_files('candidate_profiles', {'data': json.dumps({
            'avatar_path': path_to_avatar, 'cover_file': {'path': image}})}), [path_to_avatar, image])
        with tempfile.TemporaryDirectory() as name:
            path = Path(name) / 'fixture.sqlite'
            path.touch()
            result = php_fixture(path, r'''
                $cover = deploymentDataRow('media_attachments', [
                    'attachable_type' => 'App\\Models\\Candidate\\Profile', 'attachable_id' => 3,
                ], [], ['candidate_profiles' => ['3' => 94]]);
                $image = 'career-covers/0239b956-9017-4fe2-9c84-37746c470656.webp';
                $written = [];
                $issues = [];
                $file = ['path' => $image, 'mime' => 'image/webp', 'sha256' => hash('sha256', 'expected'), 'size_bytes' => 8];
                foreach ([$file, ['path' => 'career-covers/../x.webp']] as $asset) {
                    try {
                        deploymentDataWriteFiles('candidate_profiles', ['data' => json_encode(['cover_file' => $asset])],
                            [$image => base64_encode('not the expected bytes')], dirname($argv[2]), $written);
                    } catch (DeploymentDataConflict $conflict) {
                        $issues[] = $conflict->getMessage();
                    }
                }
                echo json_encode([$cover['attachable_id'], $issues, count($written)]);
            ''')
            self.assertEqual(result, [94, ['media-checksum', 'cover-path'], 0])

    def test_release_handler_compiles_with_the_injected_merge_engine(self):
        handler = render_release_handler(b'{}', 'fixture-token')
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

    def test_export_rebases_company_portal_links_without_changing_external_urls(self):
        with tempfile.TemporaryDirectory() as name:
            project = Path(name)
            path = project / 'fixture.sqlite'
            path.touch()
            origin, destination = 'https://fixture.test', 'https://board.example'
            (project / '.env').write_text('DB_DATABASE=fixture.sqlite\nAPP_URL=' + origin + '\n')
            php_fixture(path, r'''
                $schema->create('users', function (Blueprint $table): void {
                    $table->id(); $table->string('role');
                });
                $schema->create('companies', function (Blueprint $table): void {
                    $table->id(); $table->foreignId('user_id'); $table->string('slug'); $table->string('website');
                });
                $schema->create('company_profiles', function (Blueprint $table): void {
                    $table->unsignedBigInteger('company_id')->primary();
                    foreach (['careers_url','linkedin_url','facebook_url','public_email'] as $name) { $table->string($name); }
                });
                foreach ([1 => 'sample', 2 => 'edited', 3 => 'ordinary', 4 => 'linked', 5 => 'without-profile'] as $id => $slug) {
                    $local = 'https://fixture.test/companies/'.$slug;
                    $page = match ($id) {
                        2 => 'https://own.example/our-team',
                        4 => 'https://fixture.test/companies/another-company',
                        default => $local,
                    };
                    deploymentDataQuery($database, 'users')->forceCreate(['id' => $id, 'role' => 'employer']);
                    deploymentDataQuery($database, 'companies')->forceCreate(['id' => $id, 'user_id' => $id, 'slug' => $slug, 'website' => $page]);
                    if ($id === 5) continue;
                    deploymentDataQuery($database, 'company_profiles')->forceCreate(['company_id' => $id,
                        'careers_url' => $page.'?tab=jobs', 'linkedin_url' => 'https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode($page),
                        'facebook_url' => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($page), 'public_email' => 'author@company.example']);
                }
            ''')
            with patch.dict('os.environ', {'APP_URL': origin}):
                payload, excluded = collect_data(project, 'site', destination)
            self.assertEqual(excluded, [])
            companies, profiles = payload['tables']['companies'], payload['tables']['company_profiles']
            self.assertEqual(len(companies), 5)
            self.assertEqual(len(profiles), 4)
            self.assertEqual(companies[4]['website'], destination + '/companies/without-profile')
            for company, profile, expected in zip(companies[:4], profiles, [
                destination + '/companies/sample', 'https://own.example/our-team', destination + '/companies/ordinary',
                origin + '/companies/another-company',
            ]):
                self.assertEqual(company['website'], expected)
                self.assertEqual(profile['careers_url'], expected + '?tab=jobs')
                self.assertEqual(profile['facebook_url'], 'https://www.facebook.com/sharer/sharer.php?u=' + quote(expected, safe=''))
                self.assertEqual(profile['linkedin_url'], 'https://www.linkedin.com/sharing/share-offsite/?url=' + quote(expected, safe=''))
                self.assertEqual(profile['public_email'], 'author@company.example')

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
