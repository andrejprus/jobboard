import { execFileSync, spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const cli = fileURLToPath(import.meta.resolve('@playwright/test/cli'));
const config = 'playwright.config.js';
const args = process.argv.slice(2);
const options = args.filter(option => option !== '--isolate');
const isolate = !options.length || args.includes('--isolate');
const requestedProjects = options.flatMap((option, index) => {
    if (option === '--project') return [options[index + 1]];
    return option.startsWith('--project=') ? [option.slice('--project='.length)] : [];
});
const defaultProject = requestedProjects.length ? [] : ['--project=chromium'];
if (isolate && options.some(option => option.startsWith('-') && !/^--project(?:=|$)/u.test(option))) {
    throw new Error('--isolate accepts spec paths and --project. Run one fixture for other Playwright flags.');
}
const isolatedProjects = isolate ? requestedProjects.map(project => '--project=' + project) : [];
const basePort = Number(process.env.JOBBOARD_E2E_PORT || 8161);
const localeSweep = 'public-locale-sweep';
const reportRoot = isolate ? mkdtempSync(join(tmpdir(), 'jobboard-browser-results-')) : null;

function includesLocaleSweep(suite) {
    return suite.specs?.some((spec) => spec.tags.includes(localeSweep)) || suite.suites?.some(includesLocaleSweep);
}

function discover() {
    const output = execFileSync(process.execPath, [cli, 'test', '--config', config, ...defaultProject, ...options, '--list', '--reporter=json'], { encoding: 'utf8' });
    const { suites } = JSON.parse(output);
    if (!suites.length) throw new Error('Playwright did not discover any browser specifications.');
    const groups = suites.flatMap((suite) => {
        const file = '(?:^|[/\\\\])' + RegExp.escape(suite.file) + '$';
        const directory = join(reportRoot, suite.file.replace(/\.spec\.\w+$/, ''));
        if (!includesLocaleSweep(suite)) return [[file, '--output=' + directory]];
        return [
            [file, '--grep-invert=@' + localeSweep, '--output=' + directory],
            [file, '--grep=@' + localeSweep, '--output=' + directory + '-locale-sweep'],
        ];
    });
    return groups.map((args, index) => ({ args, port: basePort + index }));
}

// A fresh database per specification isolates persisted preferences and keeps real API quotas enabled.
const runs = isolate ? discover() : [{ args: options, port: basePort }];
if (isolate) console.log('Playwright artifacts: ' + reportRoot);
// Use a disposable app-data directory for the bundled Firefox on macOS.
const firefoxData = process.platform === 'darwin' && requestedProjects.includes('firefox')
    ? mkdtempSync(join(tmpdir(), 'jobboard-firefox-data-'))
    : null;
const failed = [];
try {
    if (firefoxData) {
        mkdirSync(join(firefoxData, 'Library', 'Application Support'), { recursive: true, mode: 0o700 });
        mkdirSync(join(firefoxData, 'Downloads'), { mode: 0o700 });
    }
    for (const { args, port } of runs) {
        const env = { ...process.env, JOBBOARD_E2E_PORT: String(port) };
        if (firefoxData) env.CFFIXED_USER_HOME = firefoxData;
        const child = spawnSync(process.execPath, [cli, 'test', '--config', config, ...defaultProject, ...isolatedProjects, ...args], { env, stdio: 'inherit' });
        if (child.status !== 0) {
            failed.push({ args, port, result: child.error?.message ?? child.signal ?? child.status ?? 1 });
        }
    }
} finally {
    if (firefoxData) rmSync(firefoxData, { recursive: true, force: true });
}
if (failed.length) {
    console.error(JSON.stringify(failed));
    process.exitCode = 1;
}
