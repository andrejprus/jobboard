from pathlib import Path
import subprocess
import sys
import unittest
from unittest.mock import patch, Mock

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'tools/deployment'))
import mysql_bridge


class MysqlBridgeTest(unittest.TestCase):
    def test_one_shot_request_binds_origin_token_body_and_rejects_bad_token(self):
        token = 'token-for-test-only'
        password = 'fixture-password-only'
        source = mysql_bridge.render('fixture.invalid', token, password.encode())
        self.assertNotIn(password.encode(), source)
        self.assertNotIn(token.encode(), source)
        self.assertIn(b"!== 'fixture.invalid'", source)
        self.assertIn(b'unlink(__FILE__)', source)
        self.assertNotIn(b'__BODY_HASH__', source)
        self.assertNotIn(b'__KEY_HASH__', source)
        subprocess.run(['php', '-l'], input=source, check=True, capture_output=True)
        for bad in [b"'GET'", b"'POST'"]:
            request = b"$_SERVER=['REQUEST_METHOD'=>" + bad + b",'HTTP_HOST'=>'fixture.invalid','HTTP_X_JOBBOARD_RELEASE_KEY'=>'invalid'];"
            result = subprocess.run(['php'], input=source.replace(b'ini_set(', request + b'ini_set(', 1),
                                    check=True, capture_output=True)
            self.assertEqual((result.stdout, result.stderr), (b'', b''))

    def test_forbids_plaintext_and_paths_before_upload(self):
        remote = Mock()
        for origin in ['http://fixture.invalid', 'https://fixture.invalid/login', 'https://foo@fixture.invalid']:
            with self.assertRaises(ValueError):
                mysql_bridge.request(remote, origin, {})
        remote.put_bytes.assert_not_called()

    def test_network_failure_removes_handler(self):
        remote = Mock()
        with patch.object(mysql_bridge, 'build_opener') as opener:
            opener.return_value.open.side_effect = TimeoutError
            with self.assertRaises(TimeoutError):
                mysql_bridge.request(remote, 'https://fixture.invalid', {})
            remote.delete.assert_called_once_with(remote.put_bytes.call_args.args[0])

    def test_launcher_selects_dedicated_migration_command(self):
        result = subprocess.run(['sh', 'tools/deployment/launch-shared-release.sh', 'https://fixture.invalid',
                                 '--mysql-bridge', '--help'], cwd=ROOT, capture_output=True, check=True, text=True)
        self.assertIn('reconcile', result.stdout)
        self.assertIn('verify', result.stdout)
        for action in ['activate', 'retire', 'transfer', 'prepare']:
            self.assertNotIn(action, result.stdout)
