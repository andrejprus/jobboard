"""Contract checks with generated rows, a mock transaction and no site or database access."""
from contextlib import redirect_stderr, redirect_stdout
from hashlib import sha256
from io import StringIO
from pathlib import Path
import json
import os
import subprocess
import sys
import unittest
from unittest.mock import Mock, call, patch

ROOT = Path(__file__).resolve().parents[2]
TOOLS = ROOT / 'tools' / 'deployment'
sys.path.insert(0, str(TOOLS))
import ftp_release
import installation_sync as sync

ORIGIN = 'https://jobboard.prus.dev'

# No application bootstrap. Run the actual stream validator with a synthetic connection.
RECEIVER = r'''
namespace Illuminate\Database {
    final class Connection {
        public array $pending = [];
        public bool $committed = false;
        public function getDriverName() { return 'sqlite'; }
        public function getSchemaBuilder() { return $this; }
        public function getTables() { return [['name'=>'users'], ['name'=>'sessions'], ['name'=>'personal_access_tokens']]; }
        public function getColumns($name) {
            $columns = $name === 'users' ? ['id','password','remember_token','two_factor_confirmed_at','two_factor_secret'] : ['id'];
            return array_map(fn($name) => ['name'=>$name, 'generation'=>null], $columns);
        }
        public function getIndexes() { return [['primary'=>true, 'columns'=>['id']]]; }
        public function disableQueryLog() {}
        public function withoutForeignKeyConstraints($write) { return $write(); }
        public function transaction($write) {
            try {
                $result = $write();
                $this->committed = true;
                return $result;
            } finally {
                if (!$this->committed) $this->pending = [];
            }
        }
        public function delete() {}
        public function insert($rows) { $this->pending = $rows; return true; }
        public function select() { return $this; }
        public function orderBy() { return $this; }
        public function cursor() {
            foreach ($this->pending as $row) {
                yield new class($row) {
                    public function __construct(private array $row) {}
                    public function getAttributes() { return $this->row; }
                };
            }
        }
    }
}
namespace App\Models\SystemHealth {
    final class SqliteForeignKeyViolation {
        public static function query() { return new self; }
        public function exists() { return false; }
    }
}
namespace {
    require "tools/deployment/installation-records.php";
    require "tools/deployment/installation-apply.php";
    function config($key) { return 'https://jobboard.test'; }
    function deploymentDataQuery($db, $table) { return $db; }

    if ($argv[1] === 'retired') {
        try {
            installationDispatch(['op'=>'apply', 'preview'=>true]);
        } catch (InstallationMismatch $error) {
            echo installationJson(['error'=>$error->getMessage()]);
            exit;
        }
        exit(1);
    }

    $db = new Illuminate\Database\Connection;
    $primary = password_hash('first', PASSWORD_BCRYPT, ['cost' => 4]);
    $secondary = password_hash('second', PASSWORD_BCRYPT, ['cost' => 4]);
    $db->pending = [
        ['id'=>1, 'password'=>$primary, 'remember_token'=>'private', 'two_factor_confirmed_at'=>null, 'two_factor_secret'=>'pending'],
        ['id'=>2, 'password'=>$secondary, 'remember_token'=>'private', 'two_factor_confirmed_at'=>null, 'two_factor_secret'=>null],
    ];
    $destination = 'https://jobboard.prus.dev';
    if ($argv[1] === 'untrusted') $destination .= '.invalid';
    if ($argv[1] === 'enrolled') $db->pending[0]['two_factor_confirmed_at'] = '2026-01-01';
    try {
        $manifest = installationManifest($db, $destination);
        $schema = installationSchema($db);
        $rows = iterator_to_array(installationRows($db, 'users', $schema['users'], $destination));
    } catch (InstallationMismatch $error) {
        echo installationJson(['error'=>$error->getMessage(), 'committed'=>$db->committed]);
        exit;
    }
    $db->pending = [];
    if ($argv[1] === 'injected') $rows[1][array_search('remember_token', $schema['users']['columns'], true)] = 'injected';
    if ($argv[1] === 'corrupt') $manifest['tables']['users']['hash'] = 'incorrect';
    $stream = fopen('php://memory', 'w+b');
    $chunks = [['start', $manifest, array_keys($manifest['tables'])], ['table','users'], ['data',$rows]];
    if ($argv[1] !== 'truncated') $chunks[] = ['end'];
    foreach ($chunks as $chunk) fwrite($stream, installationJson($chunk)."\n");
    rewind($stream);
    try {
        $result = installationApply($db, $stream);
        $result['filtered'] = $rows === [[1,$primary,null,null,null],[2,$secondary,null,null,null]]
            && array_column($db->pending, 'password') === [$primary, $secondary]
            && array_column($db->pending, 'remember_token') === [null, null]
            && array_column($db->pending, 'two_factor_secret') === [null, null];
    } catch (InstallationMismatch $error) {
        $result = ['error'=>$error->getMessage(), 'empty'=>$db->pending === []];
    }
    echo installationJson($result + ['committed'=>$db->committed]);
}
'''


class PairedWorkspaceTest(unittest.TestCase):
    def test_workspace_relations_repeat_and_rollback_on_isolated_sqlite(self):
        env = dict(os.environ, APP_ENV='testing', DB_CONNECTION='sqlite', DB_DATABASE=':memory:',
                   DB_URL='', LOG_CHANNEL='null', CACHE_STORE='array', SESSION_DRIVER='array')
        output = subprocess.check_output(['php', 'tests/deployment/workspace-publication-test.php'],
                                         cwd=ROOT, env=env, text=True)
        self.assertEqual(output, 'verified')

    def test_only_paired_regular_publications_use_the_workspace(self):
        args = Mock(web_root=ORIGIN, migrate=True, revision=None)
        self.assertTrue(ftp_release.paired_workspace(args))
        for flag in ['initialize', 'force_upload', 'clean_code', 'merge_data', 'data_only', 'replace_site', 'revision']:
            setattr(args, flag, True)
            self.assertFalse(ftp_release.paired_workspace(args))
            setattr(args, flag, False)
        args.web_root = 'https://other.invalid'
        self.assertFalse(ftp_release.paired_workspace(args))
        with self.assertRaises(ValueError):
            sync.publish_workspace(Mock(), ROOT, args.web_root)

    def test_fresh_comparison_is_required_and_no_files_are_pruned(self):
        target = {'paired': {'admin': 6, 'employer': 9, 'candidate': 8}, 'profiles': {}, 'catalog': {}, 'identities': {},
                  'space_available': 100000, 'schema': 'schema', 'secure': True, 'foreign_keys_valid': True}
        plan = Mock(count=1, files={'private/resumes/resume.pdf': ()}, size=1)
        def local(*args, **kwargs):
            return {'schema': 'schema', 'paths': list(plan.files), 'tables': {'users': [[1]]}}
        with patch.object(sync, 'local_data_source', return_value=(Path(__file__), 'https://jobboard.test')), \
             patch.object(sync.Source, 'read', side_effect=local) as read, \
             patch.object(sync, 'request_site', side_effect=[
                 target, {'verified': 1, 'integrity': {'tables': 1}},
                 {'count': 1}, {'rows': 1, 'changes': {'users': {'missing': 1}}},
             ]) as rpc, patch.object(sync, 'plan_media', return_value=plan), \
             patch.object(sync, 'upload_media', return_value={'count': 1}) as upload, patch.object(sync, 'finish_media') as prune:
            with self.assertRaisesRegex(ValueError, 'Повторное чтение'):
                sync.publish_workspace(Mock(), ROOT, ORIGIN)
            self.assertEqual(read.call_count, 2)
            self.assertEqual([args[0][2]['op'] for args in rpc.call_args_list],
                             ['publication-info', 'publication-write', 'media-verify', 'publication-compare'])
            upload.assert_called_once()
            prune.assert_not_called()


class ReplacementTest(unittest.TestCase):
    def receiver(self, mode):
        process = subprocess.run(['php', '-r', RECEIVER, mode], cwd=ROOT, capture_output=True, check=True)
        self.assertFalse(process.stderr)
        return json.loads(process.stdout)

    def test_handler_binds_host_body_token_and_destination(self):
        for bulk in (True, False):
            with self.subTest(bulk=bulk):
                handler = sync.request_source('test.invalid', 'test-token', b'body', bulk)
                self.assertNotIn('test-token', handler)
                self.assertNotIn('__BULK__', handler)
                self.assertNotIn('preview', handler.lower())
                self.assertIn('test.invalid', handler)
                self.assertIn(sha256(b'test-token').hexdigest(), handler)
                self.assertIn(sha256(b'body').hexdigest(), handler)
                subprocess.run(['php', '-l'], cwd=ROOT, input=handler.encode(), capture_output=True, check=True)

    def test_bad_digest_truncation_and_injected_tokens_abort_the_transaction(self):
        for mode, reason in [('corrupt', 'digest mismatch users'), ('truncated', 'incomplete data stream'),
                             ('injected', 'account contains session credentials')]:
            with self.subTest(mode=mode):
                self.assertEqual(self.receiver(mode), {'error': reason, 'empty': True, 'committed': False})

    def test_retired_operation_cannot_fall_back_to_the_regular_database(self):
        self.assertEqual(self.receiver('retired'), {'error': 'unsupported parameters'})

    def test_only_the_trusted_destination_can_receive_accounts_and_2fa_requires_a_separate_transition(self):
        for mode, reason in [('untrusted', 'unexpected account destination'),
                             ('enrolled', 'two factor enrollment requires a separate transition')]:
            with self.subTest(mode=mode):
                self.assertEqual(self.receiver(mode), {'error': reason, 'committed': False})

    def test_accounts_retain_individual_password_hashes_without_sessions_tokens_or_two_factor_secrets(self):
        result = self.receiver('valid')
        self.assertTrue(result['verified'] and result['committed'] and result['filtered'])
        self.assertEqual(result['tables'], 1)
        self.assertEqual(result['cleared'], 2)

    def test_regular_publication_has_one_source_and_verifies_before_cleanup(self):
        manifest = {'schema': 'schema', 'tables': {'users': {'count': 2}}}
        geography = {'hash': 'unchanged'}
        remote = Mock()
        db = Mock()
        db.is_file.return_value = True
        with redirect_stdout(StringIO()), \
                patch.object(sync, 'local_data_source', return_value=(db, 'https://jobboard.test')), \
                patch.object(sync, 'plan_media') as media, \
                patch.object(sync.Source, 'read', side_effect=[manifest, geography, b'check', manifest, b'write']) as read, \
                patch.object(sync, 'request_site', side_effect=[manifest, geography, {'valid': True}, manifest]) as rpc, \
                patch.object(sync, 'upload_media', return_value={'count': 0, 'extra': 0}) as upload, \
                patch.object(sync, 'send_request', return_value={'verified': True, 'tables': 1}) as apply, \
                patch.object(sync, 'finish_media', return_value={'removed': 0}) as finish:
            source = sync.prepare_installation(ROOT, ORIGIN)
            sync.publish_installation(remote, source, resume=True)
        media.assert_called_once_with(ROOT / 'storage/app')
        self.assertEqual([entry.args[0] for entry in read.call_args_list],
                         ['inspect', 'geography', 'transfer', 'inspect', 'transfer'])
        self.assertEqual(read.call_args.kwargs['geography'], geography)
        self.assertEqual(rpc.call_args_list, [call(remote, ORIGIN, {'op': op})
                                              for op in ('schema', 'geography', 'integrity', 'manifest')])
        upload.assert_called_once()
        self.assertTrue(upload.call_args.kwargs['resume'])
        apply.assert_called_once_with(remote, ORIGIN, 'apply', b'write')
        finish.assert_called_once()

    def test_failed_verification_never_removes_media(self):
        source = Mock(origin=ORIGIN, geography={'hash': 'old'})
        source.transfer.return_value = b'write'
        source.manifest = source.read.return_value = {'schema': 'schema', 'tables': {'users': {'count': 2}}}
        with redirect_stdout(StringIO()), \
                patch.object(sync, 'request_site', side_effect=[source.manifest, {}, {'valid': False}]), \
                patch.object(sync, 'upload_media', return_value={'count': 0, 'extra': 0}), \
                patch.object(sync, 'send_request', return_value={'verified': True, 'tables': 1}), \
                patch.object(sync, 'finish_media') as finish:
            with self.assertRaisesRegex(ValueError, 'Целостность'):
                sync.publish_installation(Mock(), source)
        self.assertEqual(source.geography, {})
        self.assertEqual(source.transfer.call_count, 2)
        finish.assert_not_called()

    def test_replace_requires_explicit_mode_and_target_before_network_access(self):
        with patch.object(ftp_release, 'connection_settings') as settings, patch.object(ftp_release, 'run_pinned') as pinned:
            for args in [['--replace-site'], ['--resume-site'],
                         ['--apply', '--replace-site', '--release-dir', '.', '--force-upload', '--seed-system']]:
                with self.subTest(args=args), patch.object(sys, 'argv', ['deploy.command', *args]), \
                        redirect_stderr(StringIO()) as errors:
                    self.assertEqual(ftp_release.main(), 1)
                    self.assertIn('--replace-site', errors.getvalue())
            with patch.object(sys, 'argv', ['deploy.command', '--preview-fixture', '.']), redirect_stderr(StringIO()):
                with self.assertRaises(SystemExit) as failure:
                    ftp_release.main()
                self.assertEqual(failure.exception.code, 2)
            settings.assert_not_called()
            pinned.assert_not_called()
