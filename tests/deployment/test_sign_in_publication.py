import io
import json
from pathlib import Path
import subprocess
import sys
import unittest
from unittest.mock import Mock, patch

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / 'tools' / 'deployment'))
import deployment_data as release
import ftp_release


class SignInPublicationTest(unittest.TestCase):
    def test_only_the_paired_site_uses_the_local_profile(self):
        with patch.object(release, 'sign_in_proof') as proof:
            release.sync_sign_in(Mock(), ROOT, 'https://other.invalid')
            release.sync_sign_in(Mock(), ROOT, release.SIGN_IN_SITE + '.other.invalid')
        proof.assert_not_called()

    def test_authenticated_one_use_handler_does_not_transfer_login_details_or_database_records(self):
        with patch.object(release, 'sign_in_proof', return_value='a' * 64), \
             patch.object(release, 'send_release_request', return_value={'complete': True, 'network_matches': True}) as send, \
             patch.object(release, 'verify_sign_in_page') as verify:
            self.assertTrue(release.sync_sign_in(Mock(), ROOT, release.SIGN_IN_SITE))
        verify.assert_called_once_with(release.SIGN_IN_SITE)
        _, _, body, token, handler = send.call_args.args
        self.assertTrue(send.call_args.kwargs['direct'])
        self.assertEqual({'proof': 'a' * 64, 'apply': True}, json.loads(body))
        self.assertIn(release.sha256(token.encode()).hexdigest(), handler)
        self.assertIn(release.sha256(body).hexdigest(), handler)
        self.assertNotIn(token, handler)
        self.assertIn("unlink(__FILE__)", handler)
        self.assertNotIn('function deploymentDataSelect(', handler)
        subprocess.run(['php', '-l'], input=handler, text=True, capture_output=True, check=True)

    def test_invalid_receipts_cannot_pass_verification(self):
        with patch.object(release, 'sign_in_proof', return_value='a' * 64), \
             patch.object(release, 'send_release_request') as send:
            for receipt in [{}, {'complete': True, 'network_matches': 1}, {'complete': False},
                            {'complete': True, 'network_matches': False}]:
                send.return_value = receipt
                with self.assertRaises(ValueError):
                    release.sync_sign_in(Mock(), ROOT, release.SIGN_IN_SITE)

    def test_signed_check_does_not_update_the_address_or_fetch_cards(self):
        with patch.object(release, 'sign_in_proof', return_value='a' * 64), \
             patch.object(release, 'send_release_request', return_value={'complete': True, 'network_matches': False}) as send, \
             patch.object(release, 'verify_sign_in_page') as verify:
            self.assertFalse(release.sync_sign_in(Mock(), ROOT, release.SIGN_IN_SITE, apply=False))
        self.assertFalse(json.loads(send.call_args.args[2])['apply'])
        verify.assert_not_called()

    def test_rejects_cached_incomplete_or_embedded_cards(self):
        cards = [{'cabinet': role, 'email': role + '@site.invalid', 'password': 'fixture-only'}
                 for role in ['admin', 'candidate', 'employer']]
        def check(options, html=b'form', cache='private, no-store'):
            with patch.object(release, 'build_opener') as opener:
                response = io.BytesIO(release.encode({'data': options}))
                response.headers = {'Cache-Control': cache}
                opener.return_value.open.side_effect = [io.BytesIO(html), response]
                release.verify_sign_in_page(release.SIGN_IN_SITE)
        check(cards)
        for args in [(cards[1:],), ([],), (cards, b'fixture-only'), (cards, b'form', 'public')]:
            with self.assertRaises(ValueError):
                check(*args)

    def test_every_normal_publication_checks_access_under_the_lock_even_with_no_code_changes(self):
        args = Mock(data_only=False, web_root=release.SIGN_IN_SITE, dry_run=True, merge_data=False, migrate=True,
                    seed_system=False, initialize=False, replace_site=False, clean_code=False)
        with patch.object(ftp_release, 'Remote') as remote, \
             patch.object(ftp_release, 'release_files', side_effect=lambda path: {'public_html/.htaccess': None}), \
             patch.object(ftp_release, 'release_migrations', return_value=(1, 'digest')), \
             patch.object(ftp_release, 'public_router_status', return_value=True), \
             patch.object(ftp_release, 'report_lock'), patch.object(ftp_release, 'verify_web_root'), \
             patch.object(ftp_release, 'make_plan', return_value=({}, set(), [], [])), \
             patch.object(ftp_release, 'publish'), patch.object(ftp_release, 'migrate_release') as migrate, \
             patch('installation_sync.publish_workspace') as workspace, \
             patch.object(ftp_release, 'sync_sign_in') as sync:
            ftp_release.run(Mock(), '/', ROOT, args)
            sync.assert_not_called()
            workspace.assert_not_called()
            args.dry_run = False
            def verify(remote_site, project, url):
                migrate.assert_called_once()
                remote.return_value.lock.return_value.__exit__.assert_not_called()
                return True
            sync.side_effect = verify
            ftp_release.run(Mock(), '/', ROOT, args)
            sync.assert_called_once_with(remote.return_value, ftp_release.PROJECT, release.SIGN_IN_SITE)
            workspace.assert_called_once_with(remote.return_value, ftp_release.PROJECT, release.SIGN_IN_SITE)
            remote.return_value.lock.return_value.__exit__.assert_called_once()
