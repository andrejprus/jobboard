import { spawnSync } from 'node:child_process';
import { globSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { parseArgs } from 'node:util';
import { inspectCode, inspectVue } from './rules.mjs';
import { coverage } from './coverage.mjs';

const { positionals: [mode], values } = parseArgs({ allowPositionals: true, options: { json: { type: 'boolean' } } });
const sources = ['app/**/*.php', 'config/**/*.php', 'routes/**/*.php', 'bootstrap/{app,providers}.php',
    'database/{factories,seeders}/**/*.php', 'resources/{js,views,pwa}/**/*.{js,ts,vue,mjs,php}', 'public/pwa/*.js',
    'android/app/src/main/**/*.{kt,java}', '.env.example'];
if (!['architecture:check', 'seeders:check', 'restrictions:check', 'restrictions:audit', 'functionality:coverage'].includes(mode)) {
    throw new Error('Укажите поддерживаемую проверку.');
}
const excluded = /\/(?:tests?|__tests__|fixtures|generated|node_modules)\/|\.(?:spec|test|generated|d)\.[jt]s$|\.generated\.vue$/u;
const paths = globSync(sources).filter(file => !excluded.test(file) && (mode !== 'seeders:check' || file.startsWith('database/'))).sort();
const metrics = { files: paths.length, lines: 0, seeders: 0, controls: 0, connected: 0, forms: 0 };
const issues = new Map();

// Keep quoted URLs, file masks and line numbers intact when removing comments.
function codeOnly(source) {
    return source.replace(/"(?:[^"\\\n]|\\.)*"|'(?:[^'\\\n]|\\.)*'|\/\*[\s\S]*?\*\/|\/\/[^\n]*/gu,
        part => part.startsWith('/') ? part.replace(/[^\n]/gu, ' ') : part);
}

function report(file) {
    return (line, rule, fix) => {
        issues.set(file + ':' + line + ':' + rule, { file, line, rule, fix });
    };
}

function checkPhp(files) {
    if (!files.length) return;
    const run = spawnSync(process.env.PHP_BIN || 'php', [join(import.meta.dirname, 'source.php')], {
        input: JSON.stringify(files), encoding: 'utf8', maxBuffer: Infinity,
    });
    if (run.status !== 0) throw run.error ?? new Error(run.stderr || 'Ошибка при чтении PHP.');
    const rows = run.stdout.trimEnd().split('\n');
    if (rows.length !== files.length) throw new Error('Часть файлов PHP не прочитана.');
    for (const row of rows) {
        const [file, code] = JSON.parse(row);
        inspectCode(file, code, metrics, report(file));
    }
}

checkPhp(paths.filter(file => file.endsWith('.php')));
const delegated = new Set();
for (const file of paths.filter(file => file.startsWith('public/pwa/'))) {
    const code = codeOnly(readFileSync(file, 'utf8'));
    for (const [, variable, attribute] of code.matchAll(/\b(\w+)\s*=\s*document\.querySelector\(['"]\[(data-[\w-]+)\]['"]\)/gu)) {
        if (new RegExp('\\b' + variable + '\\.addEventListener\\([\'"]click[\'"]').test(code)) delegated.add(attribute);
    }
}
for (const file of paths.filter(file => !file.endsWith('.php'))) {
    const source = codeOnly(readFileSync(file, 'utf8'));
    if (file.endsWith('.vue')) inspectVue(file, source, metrics, report(file), delegated);
    else inspectCode(file, source, metrics, report(file));
}
if (!paths.length || (mode === 'seeders:check' && !metrics.seeders)) throw new Error('Не найдены исходные файлы для проверки.');
if (mode === 'functionality:coverage') coverage(paths, metrics, report);
const issuesList = [...issues.values()].sort((a, b) => a.file.localeCompare(b.file) || a.line - b.line);
const output = { mode, metrics, findings: issuesList };
if (mode === 'restrictions:audit' || mode === 'functionality:coverage') output.files = paths;
if (values.json) console.log(JSON.stringify(output));
else {
    for (const item of output.findings) console.log(item.file + ':' + item.line + ' [' + item.rule + '] ' + item.fix);
    if (mode === 'functionality:coverage') console.log('Связи реестра. Страницы Vue %d из %d, обработчики API %d из %d, маршруты записи %d.',
        metrics.linkedPages, metrics.pages, metrics.linkedEndpoints, metrics.endpoints, metrics.writes);
    console.log('Статическая проверка. Файлов %d, строк %d, сидеров %d, форм %d, действий с обработчиком или адресом %d из %d. Нарушений %d.',
        metrics.files, metrics.lines, metrics.seeders, metrics.forms, metrics.connected, metrics.controls, issuesList.length);
}
process.exitCode = issuesList.length ? 1 : 0;
