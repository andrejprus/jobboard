import base64
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest


TOOLS = Path(__file__).resolve().parents[2] / 'tools' / 'deployment'
sys.path.insert(0, str(TOOLS))
from installation_media import finish_media, plan_media, upload_media


PHP_RUNNER = r'''
require $argv[1];
require dirname($argv[1]).'/installation-records.php';
try {
    $payload = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(installationMedia($argv[2], $payload, $argv[3] === 'create'), JSON_THROW_ON_ERROR);
} catch (Throwable $failure) {
    fwrite(STDERR, get_class($failure).':'.$failure->getMessage());
    exit(1);
}
'''


def fixture(root, name, data=b'file'):
    path = root / name
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(data)
    return path


def upload(name, data=b'file', offset=0, total=None, digest=None):
    row = [name, digest or hashlib.sha256(data).hexdigest(),
           len(data) if total is None else total, offset, base64.b64encode(data).decode('ascii')]
    return {'op': 'media-write', 'files': [row]}


class InstallationMediaTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name).resolve()
        self.source = self.root / 'source/storage/app'
        self.target = self.root / 'target/storage/app'
        self.source.mkdir(parents=True)
        self.target.mkdir(parents=True)
        self.ops = []

    def rpc(self, payload, mode="replace"):
        self.ops.append(payload['op'])
        body = json.dumps(payload, separators=(',', ':')).encode()
        self.assertLessEqual(len(body), 5 * 1024 * 1024)
        result = subprocess.run(
            ['php', '-r', PHP_RUNNER, str(TOOLS / 'installation-media.php'), str(self.target), mode],
            input=body, capture_output=True,
        )
        if result.returncode:
            raise RuntimeError(result.stderr.decode())
        response = json.loads(result.stdout)
        self.assertFalse(any(value in result.stdout for value in (b'private/', b'public/', b'file body')))
        return response

    def test_paired_transfer_moves_only_live_files_and_never_replaces_server_files(self):
        path = 'private/recruitment-documents/4/job/6/12345678-9abc-4def-b012-345678901234.json'
        fixture(self.source, path, b'{}')
        fixture(self.source, 'private/resumes/old.pdf')
        extra = fixture(self.target, 'private/resumes/site.pdf')
        plan = plan_media(self.source, paths=[path])
        result = upload_media(plan, lambda data: self.rpc(data, 'create'), resume=True)
        self.assertEqual((result['count'], result['extra']), (1, 1))
        self.assertEqual((self.target / path).read_bytes(), b'{}')
        self.assertTrue(extra.exists())
        self.assertFalse((self.target / 'private/resumes/old.pdf').exists())
        with self.assertRaisesRegex(RuntimeError, 'file conflict'):
            self.rpc(upload(path, b'new'), 'create')
        self.assertEqual((self.target / path).read_bytes(), b'{}')
        with self.assertRaises(ValueError):
            plan_media(self.source, paths=['private/resumes/missing.pdf'])
        with self.assertRaises(ValueError):
            plan_media(self.source, paths=['private/resumes/other.json'])
        with self.assertRaises(RuntimeError):
            self.rpc(upload('public/other.json'), 'create')

    def test_rewrites_all_then_removes_only_verified_stale_attachments(self):
        same = 'private/avatars/photos/a.webp'
        changed = 'private/resumes/report.pdf'
        for root in (self.source, self.target):
            fixture(root, same)
        initial = (self.target / same).stat().st_ino
        fixture(self.source, changed, b'new')
        fixture(self.target, changed, b'old')
        fixture(self.source, 'private/resumes/report.html', b'file body')
        fixture(self.source, 'public/uploads/zero.jpg', b'')
        fixture(self.source, 'private/.DS_Store')
        fixture(self.source, 'private/.gitignore')
        fixture(self.source, 'outside.txt')
        stale = [fixture(self.target, path) for path in ('private/chat-attachments/old.txt', 'public/old.jpg')]
        preserved = [fixture(self.target, path) for path in ('outside.txt', 'private/.gitignore', 'public/.DS_Store')]

        plan = plan_media(self.source)
        self.assertEqual(plan.count, 4)
        self.assertEqual(plan.size, 16)
        with self.assertRaises(ValueError):
            finish_media(plan, self.rpc)
        self.assertEqual(self.ops, [])
        verified = upload_media(plan, self.rpc)
        self.assertEqual(verified['extra'], 2)
        self.assertNotEqual(initial, (self.target / same).stat().st_ino)
        self.assertTrue(all(path.exists() for path in stale))
        for name in plan.files:
            self.assertEqual((self.target / name).read_bytes(), (self.source / name).read_bytes())
        self.assertEqual((self.target / changed).stat().st_mode & 0o777, 0o600)
        self.assertEqual(finish_media(plan, self.rpc)['removed'], 2)
        self.assertTrue(all(not path.exists() for path in stale))
        self.assertTrue(all(path.is_file() for path in preserved))
        self.assertEqual(self.ops, ['media-write', 'media-verify', 'media-finish'])
        with self.assertRaises(ValueError):
            finish_media(plan, self.rpc)

    def test_empty_storage_can_be_verified_and_applied(self):
        stale = fixture(self.target, 'private/company-documents/42/item.pdf')
        plan = plan_media(self.source)
        self.assertEqual(upload_media(plan, self.rpc)['count'], 0)
        self.assertTrue(stale.is_file())
        self.assertEqual(finish_media(plan, self.rpc)['removed'], 1)
        self.assertFalse(stale.exists())

    def test_chunk_failure_preserves_destination_and_resume_rechecks_sha(self):
        name = 'private/chat-attachments/report.xlsx'
        fixture(self.source, name, b'new' * (2 * 1024 * 1024 + 1))
        old = fixture(self.target, name, b'old')
        same = 'private/avatars/match.jpg'
        fixture(self.source, same)
        untouched = fixture(self.target, same)
        plan = plan_media(self.source)

        def disconnected(payload):
            if self.ops.count('media-write') == 1:
                raise ConnectionError
            return self.rpc(payload)

        with self.assertRaises(ConnectionError):
            upload_media(plan, disconnected)
        self.assertEqual(old.read_bytes(), b'old')
        with self.assertRaises(ValueError):
            finish_media(plan, self.rpc)
        inode = untouched.stat().st_ino
        self.ops.clear()
        upload_media(plan, self.rpc, resume=True)
        self.assertIn('media-probe', self.ops)
        self.assertGreaterEqual(self.ops.count('media-write'), 2)
        self.assertEqual(inode, untouched.stat().st_ino)
        self.assertEqual(old.read_bytes(), (self.source / name).read_bytes())
        self.assertFalse(list(self.target.glob('*.part')))
        finish_media(plan, self.rpc)
        self.ops.clear()
        upload_media(plan, self.rpc, resume=True)
        self.assertEqual(self.ops, ['media-probe', 'media-verify'])

    def test_bad_content_or_offset_does_not_replace_original(self):
        name = 'public/safe.jpg'
        old = fixture(self.target, name, b'old')
        for request in (upload(name, digest='0' * 64), upload(name, offset=1, total=5),
                        upload(name, total=3), upload(name, offset=-1)):
            with self.assertRaisesRegex(RuntimeError, 'media-'):
                self.rpc(request)
            self.assertEqual(old.read_bytes(), b'old')
        self.assertFalse(list(self.target.glob('*.part')))

    def test_partial_retry_with_a_matching_previous_file_and_unsafe_partial(self):
        name = 'private/avatars/photo.webp'
        fixture(self.source, name)
        destination = fixture(self.target, name)
        self.rpc(upload(name, data=b'fi', total=4, digest=hashlib.sha256(b'file').hexdigest()))
        partial, = self.target.glob('*.part')
        self.assertEqual(partial.read_bytes(), b'fi')
        plan = plan_media(self.source)
        upload_media(plan, self.rpc, resume=True)
        self.assertFalse(partial.exists())
        self.assertEqual(destination.read_bytes(), b'file')
        outside = fixture(self.root, 'outside.txt', b'unchanged')
        partial.symlink_to(outside)
        with self.assertRaisesRegex(RuntimeError, 'media-link'):
            upload_media(plan, self.rpc)
        self.assertEqual(outside.read_bytes(), b'unchanged')
        self.assertEqual(destination.read_bytes(), b'file')

    def test_revalidation_prevents_prune_after_local_or_remote_edits(self):
        name = 'private/resumes/a.pdf'
        original = fixture(self.source, name)
        extra = fixture(self.target, 'private/resumes/b.pdf')
        plan = plan_media(self.source)
        upload_media(plan, self.rpc)
        for edited in (original, self.target / name, extra):
            edited.write_bytes(b'edit')
            with self.assertRaises((ValueError, RuntimeError)):
                finish_media(plan, self.rpc)
            self.assertTrue(extra.exists())
            edited.write_bytes(b'file')
        additional = fixture(self.target, 'public/later.jpg')
        with self.assertRaisesRegex(RuntimeError, 'media-changed'):
            finish_media(plan, self.rpc)
        self.assertTrue(extra.exists())
        self.assertTrue(additional.exists())

    def test_missing_or_unacknowledged_data_never_authorizes_cleanup(self):
        fixture(self.source, 'private/resumes/file.pdf')
        extra = fixture(self.target, 'public/extra.png')
        plan = plan_media(self.source)
        for bad_op in ('media-write', 'media-verify'):
            def faulty(payload):
                result = self.rpc(payload)
                if payload['op'] == bad_op:
                    result['size'] += 1
                return result
            with self.assertRaises(ValueError):
                upload_media(plan, faulty)
            with self.assertRaises(ValueError):
                finish_media(plan, self.rpc)
            self.assertTrue(extra.exists())

    def test_excludes_unsafe_names_and_execution_paths(self):
        for name in ('private/unknown/a.pdf', 'private/resumes/f.php', 'private/resumes/f.php.jpg',
                     'public/page.html', 'public/.htaccess', 'public/test.php/a.jpg', 'public/run.sh',
                     'private/chat-attachments/a.html', 'public/view.svg', 'private/resumes/.env'):
            with self.subTest(name=name):
                file = fixture(self.source, name)
                with self.assertRaises(ValueError):
                    plan_media(self.source)
                file.unlink()
                for parent in file.parents:
                    if parent == self.source:
                        break
                    parent.rmdir()
                with self.assertRaisesRegex(RuntimeError, 'media-path'):
                    self.rpc(upload(name))
        for name in ('../outside.jpg', 'private/resumes/../../../outside.pdf', '/public/index.jpg',
                     'public/../other.jpg', 'public/..\\outside.jpg', 'public/injected.jpg\x00.php'):
            with self.assertRaisesRegex(RuntimeError, 'media-path'):
                self.rpc(upload(name))
        self.assertEqual(list(self.target.iterdir()), [])

    def test_rejects_directory_symlinks_and_hardlinks_on_both_sides(self):
        name = 'public/uploads/test.jpg'
        outside = fixture(self.root, 'outside/test.jpg', b'untouched')
        for root in (self.source, self.target):
            destination = root / name
            destination.parent.mkdir(parents=True)
            os.link(outside, destination)
            for kind in ('hardlink', 'symlink', 'directory'):
                if kind == 'symlink':
                    destination.unlink()
                    destination.symlink_to(outside)
                if kind == 'directory':
                    destination.unlink()
                    destination.parent.rmdir()
                    destination.parent.symlink_to(outside.parent, target_is_directory=True)
                if root == self.source:
                    with self.assertRaises(ValueError):
                        plan_media(root)
                else:
                    for op in (upload(name), {'op': 'media-verify', 'paths': []}):
                        with self.assertRaisesRegex(RuntimeError, 'media-'):
                            self.rpc(op)
                self.assertEqual(outside.read_bytes(), b'untouched')

    def test_rejects_wrong_root_and_replaced_parent(self):
        with self.assertRaises(ValueError):
            plan_media(self.root)
        self.source.rmdir()
        self.source.symlink_to(self.target, target_is_directory=True)
        with self.assertRaises(ValueError):
            plan_media(self.source)
        self.target = self.source
        with self.assertRaisesRegex(RuntimeError, 'media-root'):
            self.rpc(upload('public/a.jpg'))

    def test_link_inserted_after_verification_prevents_cleanup(self):
        stale = fixture(self.target, 'private/resumes/report.pdf')
        plan = plan_media(self.source)
        upload_media(plan, self.rpc)
        outside = fixture(self.root, 'outside/report.pdf')
        stale.unlink()
        stale.parent.rmdir()
        stale.parent.symlink_to(outside.parent, target_is_directory=True)
        with self.assertRaisesRegex(RuntimeError, 'media-link'):
            finish_media(plan, self.rpc)
        self.assertEqual(outside.read_bytes(), b'file')


if __name__ == '__main__':
    unittest.main()
