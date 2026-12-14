import { execFileSync } from 'node:child_process';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const sourceRoot = fileURLToPath(new URL('../../', import.meta.url));
const allowedReports = ['docs/reports/professional-taxonomy-modernization.md', 'docs/reports/full-functionality-refactoring.md'];
const forbiddenDirectory = /(?:^|\/)(?:docs?|\.storybook|storybook(?:-static)?|\.github\/(?:workflows|actions))(?:\/|$)/iu;
const storyFile = /(?:^|\/)(?:[^/]*\.stor(?:y|ies)\.(?:[cm]?[jt]sx?|mdx|vue)|storybook\.config\.[cm]?[jt]s)$/iu;
const automationConfig = /(?:^|\/)(?:\.(?:travis|drone|woodpecker)\.ya?ml|(?:\.circleci\/config|\.github\/dependabot|\.buildkite\/pipeline|\.semaphore\/semaphore|appveyor|azure-pipelines)\.ya?ml)$/iu;
const omittedDirectories = new Set(['.git', 'vendor', 'node_modules']);
const runtimeDirectories = new Set(['storage', '.unlazy', 'coverage', 'test-results', 'bootstrap/cache', 'public/build']);
const storybookPackage = /^(?:@storybook(?:js|-community)?\/[^/]+|(?:@[^/]+\/)?(?:[^/]+-)?storybook(?:-[^/]+)?|chromatic)$/iu;
const groups = ['dependencies', 'devDependencies', 'optionalDependencies', 'peerDependencies'];

export function forbiddenPath(path) {
    if (allowedReports.includes(path)) return false;

    return forbiddenDirectory.test(path) || storyFile.test(path) || automationConfig.test(path);
}

function* workingViolations(root, directory = '') {
    for (const entry of readdirSync(join(root, directory), { withFileTypes: true })) {
        const path = directory ? directory + '/' + entry.name : entry.name;
        if (forbiddenPath(path) && !(entry.isDirectory() && allowedReports.some(file => file.startsWith(path + '/')))) yield path;
        else if (entry.isDirectory() && !omittedDirectories.has(entry.name) && !runtimeDirectories.has(path)) {
            yield* workingViolations(root, path);
        }
    }
}

function inspectDependencies(source, dependencies, violations) {
    for (const [name, version] of Object.entries(dependencies ?? {})) {
        const alias = typeof version === 'string' && /^npm:((?:@[^/]+\/)?[^@]+)(?:@.*)?$/u.exec(version);
        if (storybookPackage.test(name) || (alias && storybookPackage.test(alias[1]))) violations.push(source + ' → ' + name);
    }
}

export function forbiddenPackages(manifest, lock) {
    const violations = [];
    for (const [name, command] of Object.entries(manifest.scripts ?? {})) {
        if (/storybook/iu.test(name + ' ' + command)) violations.push('package.json → ' + name);
    }
    for (const group of groups) inspectDependencies('package.json', manifest[group], violations);
    for (const [path, entry] of Object.entries(lock.packages ?? {})) {
        const name = path.split('node_modules/').at(-1);
        if (storybookPackage.test(name) || (entry.name && storybookPackage.test(entry.name))) violations.push('package-lock.json → ' + path);
        for (const group of groups) inspectDependencies('package-lock.json', entry[group], violations);
    }
    return violations;
}

export function checkRepositoryPolicy({ staged = false } = {}) {
    const root = staged ? execFileSync('git', ['rev-parse', '--show-toplevel'], { encoding: 'utf8' }).trim() : sourceRoot;
    const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8', maxBuffer: 16 * 1024 * 1024 });
    const violations = staged
        ? git('ls-files', '-z').split('\0').filter(forbiddenPath)
        : Array.from(workingViolations(root));
    const read = path => JSON.parse(staged ? git('show', ':' + path) : readFileSync(join(root, path), 'utf8'));
    violations.push(...forbiddenPackages(read('package.json'), read('package-lock.json')));
    if (violations.length) {
        console.error('Правила проекта запрещают следующие файлы или подключения:\n' + [...new Set(violations)].join('\n'));
        process.exitCode = 1;
    }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    checkRepositoryPolicy({ staged: process.argv.includes('--staged') });
}
