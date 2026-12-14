from hashlib import sha256
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import Mock, patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'tools/deployment'))
import auto_release as publisher
import ftp_release


class AutomaticReleaseTest(unittest.TestCase):
    def test_rollover_and_retry_keep_one_entry_per_archive(self):
        web = []
        mobile = []
        for _ in range(2):
            publisher.update_notes(web, mobile, set(), 20, '2026-12-14')
        self.assertEqual(len(list(publisher.entries(web))), 1)
        self.assertEqual(len(list(publisher.entries(mobile))), 1)
        self.assertIn('2.0', mobile[0]['sections']['mobile'][0]['text'])
        self.assertEqual(set(web[0]['sections']), {'maintenance'})

    def test_manual_entries_are_preserved(self):
        web, mobile = [], []
        publisher.add_note(web, 'website', '2026-12-14', {'id': 'search', 'text': 'Atnaujinome paiešką.'})
        publisher.add_note(mobile, 'mobile', '2026-12-14', {'id': 'app', 'text': 'Įdiekite 1.9 versiją.'})
        publisher.update_notes(web, mobile, {'older'}, 19, '2026-12-14')
        self.assertEqual([item['id'] for item in publisher.entries(web)], ['search'])
        self.assertEqual([item['id'] for item in publisher.entries(mobile)], ['app'])

    def test_corrupt_or_unexpected_package_stops_publication(self):
        with tempfile.TemporaryDirectory() as folder, patch.object(publisher, 'APK', Path(folder) / 'jobboard.apk'):
            info = {'code': 19, 'version': '1.9', 'bytes': 3, 'sha256': sha256(b'apk').hexdigest()}
            publisher.APK.write_bytes(b'apk')
            publisher.check_apk(info)
            with self.assertRaises(ValueError):
                publisher.check_apk({**info, 'version': '1.9.0'})
            publisher.APK.write_bytes(b'bad')
            with self.assertRaises(ValueError):
                publisher.check_apk(info)

    def test_a_failed_publish_keeps_the_release_pending_until_retry(self):
        with tempfile.TemporaryDirectory() as folder, patch.object(publisher, 'git') as git, \
                patch.object(publisher, 'publish', side_effect=[OSError('offline'), None]) as publish, \
                patch.object(publisher, 'prepare') as prepare:
            git.side_effect = lambda *args: 'main' if args[0] == 'branch' else (
                'commit' if args[-1] == 'HEAD' else str(Path(folder) / 'jobboard-release'))
            with self.assertRaises(OSError):
                publisher.execute('publish')
            with self.assertRaisesRegex(ValueError, 'прошлый выпуск'):
                publisher.execute('prepare')
            prepare.assert_not_called()
            publisher.execute('publish')
            self.assertEqual(publish.call_count, 2)
            publisher.execute('prepare')
            prepare.assert_called_once()

    def test_repair_is_bound_to_the_failed_revision_and_cannot_include_application_changes(self):
        with patch.dict(publisher.os.environ, JOBBOARD_REPAIR_PUBLISHER='previous'), patch.object(publisher, 'git') as git:
            self.assertFalse(publisher.publisher_correction('unrelated', staged=True))
            git.side_effect = ['previous', 'tools/deployment/installation-compare.php', 'previous',
                               'tools/deployment/installation-compare.php\napp/Models/User.php', 'different']
            self.assertTrue(publisher.publisher_correction('previous', staged=True))
            self.assertFalse(publisher.publisher_correction('previous', staged=False))
            self.assertFalse(publisher.publisher_correction('previous', staged=False))

    def test_only_old_packages_in_the_publisher_directory_are_removed(self):
        remote = Mock(spec=ftp_release.Remote)
        remote.entries.return_value = {
            'jobboard.apk': {'type': 'file'}, 'JobBoard-1.3.apk': {'type': 'file'},
            'old.APK': {'type': 'file'}, 'private': {'type': 'dir'}, 'release.json': {'type': 'file'},
            '../private.apk': {'type': 'file'}, 'link.apk': {'type': 'OS.unix=slink'},
        }
        remote.file.return_value = {'type': 'file', 'size': '3'}
        folder = 'jobboard/resources/android/'
        files = {folder + 'jobboard.apk': ftp_release.File(Path('fixture'), 3, 'new')}
        with patch.object(ftp_release, 'previous_state', return_value=({}, set())):
            _, _, uploads, obsolete = ftp_release.make_plan(remote, files, web_root=True)
        self.assertEqual(uploads, [folder + 'jobboard.apk'])
        self.assertEqual(obsolete, [folder + 'JobBoard-1.3.apk', folder + 'old.APK'])
        remote.entries.assert_called_once_with(folder.rstrip('/'))
        remote.delete.assert_not_called()
