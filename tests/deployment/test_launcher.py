import os
from pathlib import Path
import subprocess
import tempfile
import unittest


class LauncherTest(unittest.TestCase):
    def arguments(self, *args, site='https://test.invalid'):
        tools = Path(__file__).resolve().parents[2] / 'tools/deployment'
        with tempfile.TemporaryDirectory(prefix='Job Board ') as folder:
            executable = Path(folder) / 'python3'
            executable.write_text("""#!/bin/sh
if [ "$1" = '-c' ]; then exit 0; fi
printf '%s\\n' "$@"
""")
            executable.chmod(0o700)
            env = dict(os.environ, PATH=folder + os.pathsep + os.environ['PATH'])
            output = subprocess.check_output(
                ['sh', str(tools / 'launch-shared-release.sh'), site, *args],
                text=True, cwd=folder, env=env,
            ).splitlines()
            self.assertEqual(output[:4], ['-u', str(tools / 'ftp_release.py'), '--web-root', site])
            return output[4:]

    def test_paired_site_launch_matches_the_automatic_release(self):
        site = 'https://jobboard.prus.dev'
        self.assertEqual(self.arguments(site=site), ['--migrate'])
        self.assertEqual(self.arguments('--dry-run', site=site), ['--migrate', '--dry-run'])

    def test_seed_always_runs_verified_migrations_without_exporting_users(self):
        options = ['--seed-system', '--dry-run', '--release-dir', '/tmp/Release with spaces']
        self.assertEqual(self.arguments(*options), ['--migrate', *options])
        self.assertEqual(self.arguments('--migrate', *options), ['--migrate', *options])
        self.assertEqual(self.arguments('--migrate'), ['--migrate'])

    def test_double_click_preserves_remote_users_and_only_explicit_modes_transfer_data(self):
        self.assertEqual(self.arguments(), ['--migrate', '--seed-system'])
        self.assertEqual(self.arguments('--dry-run'), ['--migrate', '--seed-system', '--dry-run'])
        self.assertEqual(self.arguments('--data-only'), ['--data-only'])
        self.assertEqual(self.arguments('--initialize'), ['--initialize'])
        self.assertEqual(self.arguments('--merge-data'), ['--merge-data'])
