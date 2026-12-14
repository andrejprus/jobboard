import hashlib
import io
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import Mock, patch


sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'tools/deployment'))
import ftp_release as release


class CleanCodeTest(unittest.TestCase):
    protected = (
        '.env', '.htaccess', '.user.ini', '.well-known/acme-challenge/test',
        'storage/app/private/resume.txt', 'storage/app/public/logo.png',
        'storage/framework/sessions/example', 'storage/logs/app.log',
        'app/.user.ini', 'build/.htaccess', 'resources/legacy.db', 'vendor/.htpasswd', 'config/php.ini',
    )
    retired = (
        'app/Legacy.php', 'build/assets/old.js', 'vendor/removed/library.php',
        'lang/old.json', 'routes/unused.php', 'resources/views/retired.blade.php',
        'database/seeders/OldSeeder.php', 'config/legacy.php',
    )
    replaced = ('index.php', 'bootstrap/app.php', 'build/manifest.json', 'resources/android/jobboard.apk')

    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        base = Path(folder.name).resolve()
        self.site = base / 'site'
        self.lock = self.site / '.jobboard-deploy.lock'
        self.lock.mkdir(parents=True)
        for path in self.protected + self.retired + self.replaced:
            target = self.site / path
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(f'original {path}'.encode())

        # Generate the entire input locally, including Android and Vite metadata.
        source = base / 'release'
        apk = b'synthetic apk'
        entries = {
            'jobboard/resources/android/jobboard.apk': apk,
            'jobboard/resources/android/release.json': json.dumps({
                'sha256': hashlib.sha256(apk).hexdigest(), 'bytes': len(apk),
            }).encode(),
            'public_html/build/manifest.json': b'{"app":{"file":"assets/new.js"}}',
            'public_html/build/assets/new.js': b'new bundle',
            'public_html/pwa/recovery.css': b'new recovery styles',
            'jobboard/lang/en.json': b'{}',
            'jobboard/database/data/catalog.json': b'[]',
            'jobboard/database/migrations/Example.php': b'migration',
            'jobboard/database/seeders/Example.php': b'seeder',
            'jobboard/database/factories/Example.php': b'factory',
        }
        for path in release.REQUIRED_FILES | entries.keys() | {'jobboard/' + name for name in release.APP_FILES}:
            target = source / path
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(entries.get(path, f'new {path}'.encode()))
        self.files = release.release_files(source)
        del self.files['public_html/.htaccess']  # Direct web root keeps hosting rules.

    def publish(self, corrupt=False):
        # Only transport is simulated. Execute the actual authenticated, one-use PHP handler.
        remote = Mock(spec=release.Remote)
        path = release.Remote(None, direct=True).path

        def upload(name, stream, size, callback):
            self.assertEqual(name, release.LOCK + '/release.zip')
            data = stream.read()
            self.assertEqual(len(data), size)
            (self.site / path(name)).write_bytes(data[:-1] if corrupt else data)
            callback(data)

        def post(request, timeout):
            self.assertEqual(request.host, 'fixture.invalid')
            script = self.site / request.selector.lstrip('/')
            headers = {key.lower(): value for key, value in request.header_items()}
            output = subprocess.check_output(
                ['php', str(script)], cwd=self.site, timeout=timeout,
                env={'PATH': os.environ['PATH'], 'REQUEST_METHOD': request.get_method(),
                     'HTTP_X_JOBBOARD_RELEASE_KEY': headers['x-jobboard-release-key']},
            )
            self.assertFalse(script.exists())
            response = io.BytesIO(output)
            response.geturl = lambda: request.full_url
            return response

        remote.put.side_effect = upload
        remote.put_bytes.side_effect = lambda name, data: (self.site / path(name)).write_bytes(data)
        remote.delete.side_effect = lambda name: (self.site / path(name)).unlink(missing_ok=True)
        with patch.object(release, 'urlopen', side_effect=post):
            uploads = sorted(self.files, key=release.upload_order)
            release.publish_bundle(remote, self.files, uploads, 'https://fixture.invalid', clean=True)

    def assert_preserved(self, names):
        for path in names:
            self.assertEqual((self.site / path).read_bytes(), f'original {path}'.encode(), path)
        self.assertEqual(list(self.lock.iterdir()), [])
        self.assertEqual(list(self.site.glob('jobboard-stage-*.php')), [])

    def assert_rejected(self, reason, **options):
        with self.assertRaisesRegex(ValueError, reason):
            self.publish(**options)
        self.assert_preserved(self.protected + self.retired + self.replaced)
        self.assertFalse((self.site / 'build/assets/new.js').exists())

    def test_removes_untracked_old_code_and_replaces_build_preserving_hosting_and_data(self):
        self.publish()
        self.assert_preserved(self.protected)
        for path in self.retired:
            self.assertFalse((self.site / path).exists(), path)
        for name, entry in self.files.items():
            target = self.site / name.partition('/')[2]
            self.assertEqual(target.read_bytes(), entry.source.read_bytes(), name)

    def test_damaged_upload_never_starts_cleanup(self):
        self.assert_rejected('Архив выпуска', corrupt=True)

    def test_changed_content_in_valid_archive_never_starts_cleanup(self):
        self.files['public_html/build/assets/new.js'].source.write_bytes(b'bad bundle')
        self.assert_rejected('Контрольная сумма')

    def test_incomplete_release_never_starts_cleanup(self):
        del self.files['jobboard/resources/android/jobboard.apk']
        self.assert_rejected('Неполный выпуск')

    def test_link_from_retired_code_to_storage_stops_cleanup(self):
        link = self.site / 'app/old-link'
        link.symlink_to(self.site / 'storage/app/private')
        self.assert_rejected('Небезопасный путь')
        self.assertTrue(link.is_symlink())

    def test_incoming_host_settings_cannot_replace_existing_rules(self):
        for path in ('public_html/build/.htaccess', 'jobboard/app/.user.ini', 'jobboard/vendor/.htpasswd',
                     'jobboard/config/php.ini', 'jobboard/.env'):
            with self.subTest(path=path):
                with patch.dict(self.files, {path: self.files['public_html/build/assets/new.js']}):
                    self.assert_rejected('В архиве недопустимый путь')
                self.assertFalse(release.managed(path))

    def test_incoming_private_file_stops_before_replacing_user_content(self):
        self.files['jobboard/storage/app/private/resume.txt'] = self.files['public_html/build/assets/new.js']
        self.assert_rejected('путь|путей')
