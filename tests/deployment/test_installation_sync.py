"""Fresh site fixtures only. No live database is read or copied by these tests."""
from pathlib import Path
import gzip
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
TOOLS = ROOT / 'tools' / 'deployment'
sys.path.insert(0, str(TOOLS))
from installation_sync import Source, preview_environment, request_source
from installation_media import plan_media

ORIGIN = 'https://jobboard.prus.dev'
RECEIVER = r'''
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
require "tools/deployment/merge-release-data.php";
require "tools/deployment/installation-records.php";
require "tools/deployment/installation-apply.php";
$db = app('db')->connection();
$fixture = realpath(dirname($db->getDatabaseName()));
if (! $app->environment('testing') || !str_starts_with(basename($fixture),'jobboard-e2e-')
    || !is_file($fixture.'/.jobboard-preview-source') || realpath($db->getDatabaseName()) !== $fixture.'/database.sqlite') exit(2);
$stream = fopen('php://stdin','rb');
stream_filter_append($stream, 'zlib.inflate', STREAM_FILTER_READ, ['window'=>31]);
$preview = $argv[1] === "preview";
$before = installationManifest($db, $preview);
try {
    $result = installationApply($db, $stream, $preview);
    if ($preview) {
        installationEnablePreview($fixture, json_decode(file_get_contents(getenv('FIXTURE_ACCOUNTS')), true));
    }
    echo installationJson($result);
} catch (Throwable $failure) {
    $matches = $before === installationManifest($db,$preview);
    echo installationJson(['unchanged'=>$matches, 'error'=>get_class($failure),
        'diagnostic'=>substr($failure->getPrevious()?->getMessage() ?? '',0,116),
        'reason'=>$failure instanceof InstallationMismatch ? $failure->getMessage() : basename($failure->getFile()).' '.$failure->getLine()]);
}
'''


class ReplacementTest(unittest.TestCase):
    @classmethod
    def fixture(cls):
        root = Path(subprocess.check_output(['node', 'tools/deployment/prepare-preview.mjs'], cwd=ROOT, text=True).strip())
        if (root.parent != Path(tempfile.gettempdir()).resolve() or not root.name.startswith('jobboard-e2e-')
                or root != root.resolve() or (root / '.jobboard-test-fixture').read_text() != 'browser\n'):
            raise RuntimeError('Invalid newly created fixture')
        cls.addClassCleanup(shutil.rmtree, root)
        return root

    @classmethod
    def setUpClass(cls):
        cls.first = cls.fixture()
        cls.target = cls.fixture()
        cls.source = Source(cls.first, ORIGIN, True, preview_environment(cls.first, ORIGIN), plan_media(cls.first / 'storage/app'))
        cls.source.inspect()
        cls.body = cls.source.transfer()

    def apply(self, body, preview=True):
        env = dict(os.environ, **preview_environment(self.target, ORIGIN))
        env['FIXTURE_ACCOUNTS'] = str(self.first / '.jobboard-preview-source')
        env['LOG_CHANNEL'] = 'null'
        cmd = ['php', '-d', 'memory_limit=128M', '-r', RECEIVER, 'preview' if preview else 'site']
        process = subprocess.run(cmd, input=body, stdout=subprocess.PIPE, stderr=subprocess.PIPE, cwd=ROOT, env=env)
        self.assertEqual(process.returncode, 0)
        self.assertFalse(process.stderr)
        return json.loads(process.stdout)

    def test_handler_binds_host_body_token_and_destination(self):
        handler = request_source('test.invalid', 'secret-test-token', self.body, True, True)
        self.assertNotIn('secret-test-token', handler)
        self.assertNotIn('__BULK__', handler)
        self.assertNotIn('__PREVIEW__', handler)
        self.assertIn('test.invalid', handler)
        result = subprocess.run(['php', '-l'], cwd=ROOT, input=handler.encode(), capture_output=True)
        self.assertEqual(result.returncode, 0)

    def test_bad_digest_and_truncation_roll_back_all_records(self):
        records = gzip.decompress(self.body).splitlines(keepends=True)
        head = json.loads(records[0])
        head[1]['tables']['users']['hash'] = '0' * 64
        corrupt = json.dumps(head).encode() + b'\n' + b''.join(records[1:])
        for data in (corrupt, b''.join(records[:-1])):
            failure = self.apply(gzip.compress(data))
            self.assertEqual(failure.get('error'), 'InstallationMismatch', failure)
            self.assertTrue(failure['unchanged'])

    def test_new_fixture_replaces_unrelated_records_and_activates_separate_demo(self):
        result = self.apply(self.body)
        self.assertTrue(result.get('verified'), result)
        self.assertEqual(result['tables'], len(self.source.manifest['tables']))
        self.assertEqual((self.target / 'ready.json').stat().st_mode & 0o777, 0o600)

    def test_primary_clears_the_public_demo_password_and_restores_geography(self):
        primary = Source(self.first, ORIGIN, False, self.source.environment, self.source.media)
        primary.inspect()
        result = self.apply(primary.transfer(), preview=False)
        self.assertTrue(result.get('verified'), result)
        self.assertIn('users', primary.manifest['tables'])
        self.assertNotIn('sessions', primary.manifest['tables'])
        self.assertNotIn('personal_access_tokens', primary.manifest['tables'])

    def test_replace_requires_explicit_mode_and_target_before_network_access(self):
        for args in [['--replace-site'], ['--preview-fixture', str(self.first)], ['--resume-site'],
                     ['--apply', '--replace-site', '--release-dir', '.', '--force-upload', '--seed-system']]:
            result = subprocess.run([sys.executable, str(TOOLS / 'ftp_release.py'), *args], cwd=ROOT, capture_output=True)
            self.assertEqual(result.returncode, 1)
            self.assertIn(b'--replace-site', result.stderr)
