import { execFileSync, spawnSync } from 'node:child_process';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { firefoxAppData } from './firefox-data.mjs';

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
const usesMissingSettings = (file) => ['platform-dataset-sync.spec.js', 'platform-quality.spec.js'].includes(file.split(/[/\\]/u).at(-1));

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
        if (!includesLocaleSweep(suite)) return [{
            args: [file, '--output=' + directory],
            missingSettings: usesMissingSettings(suite.file),
            occupations: /(?:job-category-tree|profession-duplicates|candidate-professional-records|lpk-candidates)\.spec\.js$/u.test(suite.file),
        }];
        return [
            { args: [file, '--grep-invert=@' + localeSweep, '--output=' + directory] },
            { args: [file, '--grep=@' + localeSweep, '--output=' + directory + '-locale-sweep'] },
        ];
    });
    const projects = isolatedProjects.length ? isolatedProjects : defaultProject;
    return groups.flatMap((group) => projects.map((project) => {
        const name = project.slice('--project='.length);
        if (!/^[\w-]+$/u.test(name)) throw new Error('Provide an exact Playwright project name for each isolated run.');
        const args = group.args.map((option) => option.startsWith('--output=') ? option + '-' + name : option);
        return { ...group, args: [project, ...args] };
    })).map((group, index) => ({ ...group, port: basePort + index }));
}

// A fresh database per browser and specification isolates persisted preferences and keeps real API quotas enabled.
const runs = isolate ? discover() : [{
    args: options, port: basePort, missingSettings: options.some(usesMissingSettings),
    occupations: options.some((option) => /(?:job-category-tree|profession-duplicates|candidate-professional-records|lpk-candidates)/u.test(option)),
}];
if (isolate) console.log('Playwright artifacts: ' + reportRoot);
// Use a disposable app-data directory for the bundled Firefox on macOS.
const firefoxData = firefoxAppData(requestedProjects.includes('firefox'));
const failed = [];
try {
    for (const { args, port, missingSettings, occupations } of runs) {
        const env = { ...process.env, ...firefoxData.env, JOBBOARD_E2E_PORT: String(port) };
        if (args.some(arg => /browser(?:-|\\-|\\x2d)vitals/iu.test(arg))) {
            env.JOBBOARD_E2E_LARGE_REGION = '1';
        }
        if (args.some(arg => /profession(?:-|\\-|\\x2d)picker/iu.test(arg))) env.JOBBOARD_E2E_SWEDEN = '1';
        if (missingSettings) env.JOBBOARD_E2E_DATASET_SYNC = '1';
        if (occupations) env.JOBBOARD_E2E_OCCUPATIONS = '1';
        const child = spawnSync(process.execPath, [cli, 'test', '--config', config, ...(isolate ? [] : defaultProject), ...args], { env, stdio: 'inherit' });
        if (child.status !== 0) {
            failed.push({ args, port, result: child.error?.message ?? child.signal ?? child.status ?? 1 });
        }
    }
} finally {
    firefoxData.close();
}
if (failed.length) {
    console.error(JSON.stringify(failed));
    process.exitCode = 1;
}
