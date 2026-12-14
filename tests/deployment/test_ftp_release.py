from datetime import datetime, timezone
import json
import logging
import os
import re
from pathlib import Path
import subprocess
import sys
import tempfile
import threading
import unittest
from unittest.mock import Mock

from pyftpdlib.authorizers import DummyAuthorizer
from pyftpdlib.handlers import FTPHandler
from pyftpdlib.log import config_logging
from pyftpdlib.servers import FTPServer


PROJECT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(PROJECT / 'tools/deployment'))
from ftp_release import DIRECT_RULES, LEGACY_SITE_RULES, OFFLINE_DIRECT_RULES, PREVIOUS_STATIC_RULES, make_plan, public_router_status, publish


def write(root, path, content):
    file = root / path
    file.parent.mkdir(parents=True, exist_ok=True)
    file.write_text(content, encoding='utf-8')
    return file


class DeployCommandTest(unittest.TestCase):
    def setUp(self):
        config_logging(level=logging.CRITICAL)
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.domain = Path(folder.name) / 'server' / 'domains' / 'jobboard.test'
        self.release = Path(folder.name) / 'release'
        self.block_upload = False
        self.protected = {
            'jobboard/.env': 'APP_KEY=server-only',
            'jobboard/database/database.sqlite': 'existing database fixture',
            'jobboard/storage/app/private/resumes/id.pdf': 'existing user file',
            'jobboard/bootstrap/cache/config.php': 'existing cache',
            'jobboard/app/local-only.php': 'unknown server file',
            'public_html/.well-known/acme-challenge/test': 'server verification',
            'public_html/build/assets/operator-added.txt': 'unknown public file',
        }
        for path, content in self.protected.items():
            write(self.domain, path, content)
        for path in (
            'jobboard/app/Providers/AppServiceProvider.php', 'jobboard/bootstrap/app.php',
            'jobboard/composer.lock', 'jobboard/config/app.php', 'jobboard/routes/web.php', 'jobboard/vendor/autoload.php',
            'public_html/index.php', 'public_html/.htaccess', 'public_html/service-worker.js', 'public_html/pwa/recovery.css',
        ):
            write(self.release, path, 'synthetic release fixture')
        write(self.domain, 'public_html/build/assets/old-asset.js', 'legacy asset')
        self.vite(self.domain, 'old-asset.js')
        self.vite(self.release, 'first-asset.js')
        write(self.release, 'jobboard/app/retired.php', 'tracked source from first release')
        write(self.release, 'deploy.command', 'local launcher fixture')
        write(self.release, 'jobboard/.env', 'local settings fixture')

        case = self

        class Handler(FTPHandler):
            def ftp_RNTO(self, path):
                if case.block_upload and Path(path).name == 'new-entry.php':
                    self.respond('550 Synthetic write failure.')
                    return
                return super().ftp_RNTO(path)

        authorizer = DummyAuthorizer()
        authorizer.add_user('fixture', 'synthetic-password', str(Path(folder.name) / 'server'), perm='elradfmw')
        Handler.authorizer = authorizer
        self.server = FTPServer(('127.0.0.1', 0), Handler)
        self.port = self.server.socket.getsockname()[1]
        stop = threading.Event()

        def serve():
            while not stop.is_set():
                self.server.ioloop.loop(timeout=0.05, blocking=False)

        thread = threading.Thread(target=serve)
        thread.start()
        self.addCleanup(self.server.close_all)
        self.addCleanup(thread.join, 3)
        self.addCleanup(stop.set)

    def vite(self, root, filename):
        write(root, f'public_html/build/assets/{filename}', f'asset {filename}')
        write(root, 'public_html/build/manifest.json', json.dumps({'app.js': {'file': f'assets/{filename}'}}))

    def deploy(self, option, directory='/domains/jobboard.test', build=False, extra=()):
        release_args = [] if build else ['--release-dir', str(self.release)]
        return subprocess.run(
            [sys.executable, '-u', str(PROJECT / 'tools/deployment/ftp_release.py'), *release_args, option, *extra],
            cwd=self.release.parent,
            env={**os.environ, 'PYTHONUNBUFFERED': '1', 'DEPLOY_FTP_HOST': '127.0.0.1',
                 'DEPLOY_FTP_PORT': str(self.port), 'DEPLOY_FTP_MODE': 'ftp', 'DEPLOY_FTP_USER': 'fixture',
                 'DEPLOY_FTP_PASSWORD': 'synthetic-password', 'DEPLOY_FTP_DIRECTORY': directory},
            stdin=subprocess.DEVNULL, text=True, capture_output=True, timeout=180 if build else 30,
        )

    def assert_protected(self):
        for path, content in self.protected.items():
            self.assertEqual((self.domain / path).read_text(encoding='utf-8'), content, path)

    def test_preview_and_publish_then_clean_up_only_release_files(self):
        preview = self.deploy('--dry-run')
        self.assertEqual(preview.returncode, 0, preview.stderr)
        self.assertIn('public_html/build/assets/old-asset.js', preview.stdout)
        self.assertTrue((self.domain / 'public_html/build/assets/old-asset.js').is_file())
        self.assertFalse((self.domain / 'jobboard/app/retired.php').exists())
        self.assertFalse((self.domain / 'jobboard/.deploy-manifest.json').exists())

        first = self.deploy('--apply')
        self.assertEqual(first.returncode, 0, first.stderr)
        self.assertIn('Осталось файлов', first.stdout)
        self.assertIn('До конца загрузки', first.stdout)
        self.assertFalse((self.domain / 'public_html/build/assets/old-asset.js').exists())
        self.assertTrue((self.domain / 'jobboard/app/retired.php').is_file())
        self.assertFalse((self.domain / 'deploy.command').exists())
        self.assertFalse((self.domain / 'public_html/deploy.command').exists())

        (self.release / 'jobboard/app/retired.php').unlink()
        (self.release / 'public_html/build/assets/first-asset.js').unlink()
        self.vite(self.release, 'second-asset.js')
        update = self.deploy('--apply')
        self.assertEqual(update.returncode, 0, update.stderr)
        self.assertFalse((self.domain / 'jobboard/app/retired.php').exists())
        self.assertFalse((self.domain / 'public_html/build/assets/first-asset.js').exists())
        self.assertTrue((self.domain / 'public_html/build/assets/second-asset.js').is_file())
        self.assert_protected()

        repeat = self.deploy('--apply')
        self.assertEqual(repeat.returncode, 0, repeat.stderr)
        self.assertIn('К загрузке 0 файлов', repeat.stdout)
        self.assertIn('К удалению 0 файлов', repeat.stdout)
        self.assertNotIn('synthetic-password', first.stdout + first.stderr)

    def test_maps_fonts_contracts_and_retired_openapi_migrate_in_an_existing_release(self):
        old = 'jobboard/docs/api-contracts/openapi.json'
        previous = {'version': 1, 'files': {old: 'a' * 64}, 'pending': []}
        # Simulate the retired path in memory. New fixtures must never create that directory.
        legacy = Mock()
        legacy.stat.return_value = {'type': 'dir'}
        legacy.read_json.return_value = previous
        legacy.file.return_value = {'type': 'file'}
        plan = make_plan(legacy, {})
        self.assertEqual(plan[3], [old])
        publish(legacy, {}, plan)
        legacy.delete.assert_called_once_with(old)

        # Only previously published files from the manifest are eligible for removal.
        retired = ['public_html/pwa/offline.css', 'public_html/pwa/offline.js']
        for name in retired:
            previous['files'][name] = 'a' * 64
            write(self.domain, name, 'retired')
        # Also exercise a real FTP retry after the previous run already removed the file.
        write(self.domain, 'jobboard/.deploy-manifest.json', json.dumps(previous))
        files = ['jobboard/resources/contracts/core.json', 'jobboard/resources/contracts/openapi.json',
                 'jobboard/resources/fonts/seo/MedeoSans-Regular.ttf', 'public_html/service-worker.js', 'public_html/pwa/icon-192.png',
                 'public_html/pwa/icon-maskable-512.png', 'public_html/pwa/apple-touch-icon.png',
                 'public_html/pwa/medeo.css', 'public_html/pwa/recovery.css', 'public_html/pwa/wayfinder.svg', 'public_html/pwa/region-map.svg']
        for folder in ['pwa/fonts', 'maps']:
            files.extend('public_html/' + path.relative_to(PROJECT / 'public').as_posix()
                         for path in (PROJECT / 'public' / folder).iterdir() if path.is_file() and not path.name.startswith('.'))
        for path in files:
            write(self.release, path, path)
        write(self.release, 'public_html/maps/unregistered.php', 'outside the static file list')

        result = self.deploy('--apply')
        self.assertEqual(result.returncode, 0, result.stderr)
        state = json.loads((self.domain / 'jobboard/.deploy-manifest.json').read_text())
        self.assertNotIn(old, state['files'])
        for name in retired:
            self.assertNotIn(name, state['files'])
            self.assertFalse((self.domain / name).exists())
        self.assertEqual(state['pending'], [])
        self.assertFalse((self.domain / 'public_html/maps/unregistered.php').exists())
        for path in files:
            self.assertEqual((self.domain / path).read_text(), path)

        # The direct-layout Apache router must serve every registered public file.
        router = Mock()
        for rules in (PREVIOUS_STATIC_RULES, OFFLINE_DIRECT_RULES, LEGACY_SITE_RULES, DIRECT_RULES):
            router.read_file.return_value = rules
            self.assertEqual(public_router_status(router), rules)
        self.assertNotEqual(OFFLINE_DIRECT_RULES, DIRECT_RULES)
        self.assertIn(b'<Files "service-worker.js">', DIRECT_RULES)
        self.assertIn(b'Header set Cache-Control "no-cache"', DIRECT_RULES)
        router.read_file.return_value = OFFLINE_DIRECT_RULES + b'# custom rule'
        with self.assertRaises(ValueError):
            public_router_status(router)
        pattern = next(line.split()[1] for line in DIRECT_RULES.splitlines() if b'^(' in line and b'favicon' in line)
        for path in files:
            if path.startswith('public_html/'):
                self.assertIsNotNone(re.fullmatch(pattern, path[len('public_html/'):].encode()), path)
        self.assertIsNone(re.fullmatch(pattern, b'maps/unregistered.php'))

    def test_forced_upload_repairs_same_length_drift_without_touching_runtime_files(self):
        first = self.deploy('--apply')
        self.assertEqual(first.returncode, 0, first.stderr)
        name = 'jobboard/app/retired.php'
        target = self.domain / name
        original = (self.release / name).read_bytes()
        altered = b'x' * len(original)
        target.write_bytes(altered)
        normal = self.deploy('--dry-run')
        self.assertEqual(normal.returncode, 0, normal.stderr)
        self.assertIn('К загрузке 0 файлов', normal.stdout)
        count = len(json.loads((self.domain / 'jobboard/.deploy-manifest.json').read_text())['files'])
        self.assertGreater(count, 1)
        for mode in ('--dry-run', '--apply'):
            result = self.deploy(mode, extra=('--force-upload',))
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertIn(f'К загрузке {count} файлов', result.stdout)
            self.assertEqual(target.read_bytes(), altered if mode == '--dry-run' else original)
            self.assert_protected()
        self.assertIn('К загрузке 0 файлов', self.deploy('--dry-run').stdout)

    def test_forced_upload_requires_an_explicit_mode_and_never_merges_local_data(self):
        for args in [(), ('--apply', '--merge-data'), ('--apply', '--initialize'), ('--apply', '--data-only')]:
            result = self.deploy('--force-upload', extra=args)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn('--force-upload', result.stderr)
            self.assertFalse((self.domain / 'jobboard/.deploy-manifest.json').exists())
            self.assert_protected()

    def test_failed_transfer_preserves_old_files_and_retry_recovers(self):
        first = self.deploy('--apply')
        self.assertEqual(first.returncode, 0, first.stderr)
        (self.release / 'jobboard/app/retired.php').unlink()
        write(self.release, 'jobboard/app/new-entry.php', 'next release')
        self.block_upload = True
        failure = self.deploy('--apply')
        self.assertNotEqual(failure.returncode, 0)
        self.assertIn('new-entry.php', failure.stderr)
        self.assertTrue((self.domain / 'jobboard/app/retired.php').is_file())
        self.assertFalse((self.domain / 'jobboard/app/new-entry.php').exists())
        self.assertFalse((self.domain / 'jobboard/.jobboard-deploy.lock').exists())
        self.assert_protected()

        self.block_upload = False
        retry = self.deploy('--apply')
        self.assertEqual(retry.returncode, 0, retry.stderr)
        self.assertFalse((self.domain / 'jobboard/app/retired.php').exists())
        self.assertEqual((self.domain / 'jobboard/app/new-entry.php').read_text(), 'next release')
        self.assert_protected()

    def test_a_held_lock_is_reported_and_left_in_place(self):
        lock = self.domain / 'jobboard/.jobboard-deploy.lock'
        lock.mkdir(parents=True)
        preview = self.deploy('--dry-run')
        self.assertEqual(preview.returncode, 0, preview.stderr)
        self.assertIn('На сервере есть блокировка', preview.stdout)
        result = self.deploy('--apply')
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('На сервере есть блокировка', result.stderr)
        self.assertRegex(result.stderr, r'изменена \d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC')
        self.assertTrue(lock.is_dir())
        self.assertFalse((self.domain / 'jobboard/app/retired.php').exists())
        self.assert_protected()

    def test_recovery_requires_exact_timestamp_empty_directory_old_age_and_explicit_apply(self):
        lock = self.domain / 'jobboard/.jobboard-deploy.lock'
        lock.mkdir(parents=True)
        args = ('--recover-empty-lock', datetime.fromtimestamp(lock.stat().st_mtime, timezone.utc).strftime('%Y%m%d%H%M%S'))
        recent = self.deploy('--apply', extra=args)
        self.assertNotEqual(recent.returncode, 0)
        self.assertIn('меньше суток', recent.stderr)
        stamp = datetime(2020, 1, 1, tzinfo=timezone.utc).timestamp()
        os.utime(lock, (stamp, stamp))
        changed = self.deploy('--apply', extra=args)
        self.assertNotEqual(changed.returncode, 0)
        self.assertIn('изменилась', changed.stderr)
        args = ('--recover-empty-lock', '20200101000000')
        payload = write(lock, 'payload', 'in progress')
        os.utime(lock, (stamp, stamp))
        busy = self.deploy('--apply', extra=args)
        self.assertNotEqual(busy.returncode, 0)
        self.assertIn('есть файлы', busy.stderr)
        self.assertEqual(payload.read_text(), 'in progress')
        payload.unlink()
        os.utime(lock, (stamp, stamp))
        preview = self.deploy('--dry-run', extra=args)
        self.assertEqual(preview.returncode, 0, preview.stderr)
        self.assertTrue(lock.is_dir())
        guard = self.domain / 'jobboard/.jobboard-deploy-recovery.lock'
        guard.mkdir()
        concurrent = self.deploy('--apply', extra=args)
        self.assertNotEqual(concurrent.returncode, 0)
        self.assertTrue(lock.is_dir())
        self.assertTrue(guard.is_dir())
        guard.rmdir()
        result = self.deploy('--apply', extra=args)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn('Снята проверенная', result.stdout)
        self.assertFalse(guard.exists())
        self.assertFalse(lock.exists())
        self.assert_protected()

    def test_invalid_remote_manifest_prevents_changes(self):
        manifest = write(self.domain, 'jobboard/.deploy-manifest.json', json.dumps({
            'version': 1, 'files': {'jobboard/storage/app/private/resumes/id.pdf': '0' * 64}, 'pending': [],
        }))
        result = self.deploy('--apply')
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('манифест', result.stderr.lower())
        self.assertTrue(manifest.is_file())
        self.assertTrue((self.domain / 'public_html/build/assets/old-asset.js').is_file())
        self.assert_protected()

    def test_refuses_account_confined_to_the_web_root(self):
        result = self.deploy('--apply', directory='/domains/jobboard.test/public_html')
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('FTP-аккаунту нужен доступ', result.stderr)
        self.assertFalse((self.domain / 'public_html/jobboard').exists())
