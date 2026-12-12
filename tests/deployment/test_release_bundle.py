import hashlib
import io
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import Mock, patch


sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'tools/deployment'))
import ftp_release as release


class ReleaseBundleTest(unittest.TestCase):
    def test_published_bytes_must_match_the_plan_before_cleanup(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            source = root / 'source'
            source.write_bytes(b'local content')
            entry = release.File(source, source.stat().st_size, hashlib.sha256(source.read_bytes()).hexdigest())
            files = {'jobboard/app/example.php': entry, 'public_html/build/assets/test.js': entry}
            retired = 'public_html/build/assets/old.js'
            plan = ({}, set(), list(files), [retired])
            remote = Mock()
            staging = root / '.jobboard-deploy.lock'
            staging.mkdir()

            def put(path, stream, size, callback):
                self.assertEqual(path, release.LOCK + '/release.zip')
                archive = stream.read()
                self.assertEqual(len(archive), size)
                (staging / 'release.zip').write_bytes(archive)
                callback(archive)

            def remove(path):
                (root / path.partition('/')[2] if '/' in path else root / path).unlink(missing_ok=True)

            def invoke(request, timeout):
                script = root / request.selector.lstrip('/')
                headers = {key.lower(): value for key, value in request.header_items()}
                output = subprocess.check_output(
                    ['php', str(script)], cwd=root, timeout=timeout,
                    env=dict(os.environ, REQUEST_METHOD='POST', HTTP_X_JOBBOARD_RELEASE_KEY=headers['x-jobboard-release-key']),
                )
                self.assertFalse(script.exists())
                response = io.BytesIO(output)
                response.geturl = lambda: request.full_url
                return response

            remote.put.side_effect = put
            remote.put_bytes.side_effect = lambda name, data: (root / name).write_bytes(data)
            remote.delete.side_effect = remove
            old = root / 'build/assets/old.js'
            old.parent.mkdir(parents=True)
            old.write_bytes(b'previous')
            with patch.object(release, 'urlopen', side_effect=invoke):
                # The archive is valid, but the file changed after planning without changing size.
                source.write_bytes(b'other content')
                with self.assertRaisesRegex(ValueError, 'Контрольная сумма'):
                    release.publish(remote, files, plan, 'https://test.invalid')
                self.assertEqual(old.read_bytes(), b'previous')
                self.assertEqual(list(staging.iterdir()), [])
                source.write_bytes(b'local content')
                release.publish(remote, files, plan, 'https://test.invalid')
                self.assertFalse(old.exists())
                self.assertEqual(list(staging.iterdir()), [])
                for path in files:
                    self.assertEqual((root / path.partition('/')[2]).read_bytes(), source.read_bytes())
