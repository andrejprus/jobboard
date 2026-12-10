import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const cli = fileURLToPath(import.meta.resolve('@playwright/test/cli'));
const options = process.argv.slice(2);
const shardCount = 4;
const isolatedGroups = [
    { tag: '@public-locale-sweep', output: 'shard-public-locales' },
    { tag: 'translation-(workspace|terminology)\\.spec\\.js', output: 'shard-translations' },
    { tag: 'translation-(machine|editor-context|provider-settings)\\.spec\\.js', output: 'shard-translation-editor' },
    { tag: 'job-search-center\\.spec\\.js', output: 'shard-job-search' },
    { tag: 'public-home\\.spec\\.js', output: 'shard-public-home' },
    { tag: '@two-factor', output: 'shard-two-factor' },
    { tag: '@candidate-professional-records', output: 'shard-candidate-professional-records' },
    { tag: '@candidate-work-preferences', output: 'shard-candidate-work-preferences' },
    { tag: '@resume-manager', output: 'shard-resume-manager' },
    { tag: '@employer-dashboard', output: 'shard-employer-dashboard' },
    { tag: '@company-profile', output: 'shard-company-profile' },
    { tag: '@company-team', output: 'shard-company-team' },
    { tag: '@job-management', output: 'shard-job-management' },
    { tag: '@recruitment-rich-text', output: 'shard-recruitment-rich-text' },
    { tag: '@visual-modernization', output: 'shard-visual-modernization' },
    { tag: '@browser-vitals', output: 'shard-browser-vitals' },
];
const isolatedTags = isolatedGroups.map(({ tag }) => tag).join('|');
const basePort = Number(process.env.JOBBOARD_E2E_PORT || 8161);
const runs = options.length > 0
    ? [{ args: options, port: basePort }]
    : [
        ...Array.from({ length: shardCount }, (_, index) => ({
            args: ['--shard=' + (index + 1) + '/' + shardCount, '--grep-invert=' + isolatedTags, '--output=test-results/e2e/shard-' + (index + 1)],
            port: basePort + index,
        })),
        ...isolatedGroups.map(({ tag, output }, index) => ({
            args: ['--grep=' + tag, '--output=test-results/e2e/' + output],
            port: basePort + shardCount + index,
        })),
    ];

for (const { args, port } of runs) {
    const child = spawnSync(process.execPath, [cli, 'test', '--config', 'playwright.config.js', ...args], {
        env: { ...process.env, JOBBOARD_E2E_PORT: String(port) },
        stdio: 'inherit',
    });

    if (child.error) throw child.error;
    if (child.status !== 0) process.exit(child.status ?? 1);
}
