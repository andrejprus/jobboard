// Shared helpers for the jobboard gate checks. Every check exits non-zero on the first
// failed assertion and prints its success marker only after all assertions pass.
import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
export const PHP86 = '/Users/a/Library/Application Support/envkit/services/php/8.6.0/php-8.6.0-darwin-arm64/bin/php';
export const PHP86_INI = '/Users/a/Library/Application Support/envkit/conf/php-8.6.0/php.ini';

export function fail(message) {
    console.error(`FAILED: ${message}`);
    process.exit(1);
}

export function assert(condition, message) {
    if (!condition) fail(message);
}

export function run(cmd, args, opts = {}) {
    const res = spawnSync(cmd, args, {
        cwd: ROOT,
        encoding: 'utf8',
        maxBuffer: 256 * 1024 * 1024,
        ...opts,
        env: { ...process.env, ...(opts.env || {}) },
    });
    if (res.error) fail(`could not start ${cmd}: ${res.error.message}`);
    return res;
}

export function php86(args, opts = {}) {
    return run(PHP86, args, { ...opts, env: { PHPRC: PHP86_INI, PHP_INI_SCAN_DIR: '', ...(opts.env || {}) } });
}

export function assertPhp86() {
    const res = php86(['-r', 'echo PHP_VERSION;']);
    assert(res.status === 0, 'PHP 8.6 binary did not run');
    assert(res.stdout.startsWith('8.6.'), `expected PHP 8.6.x, got ${res.stdout}`);
    return res.stdout;
}

export function walk(dir, filter, skip = new Set(['node_modules', 'vendor', '.git', '.unlazy', 'storage', 'public'])) {
    const out = [];
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        if (skip.has(entry.name)) continue;
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) out.push(...walk(full, filter, skip));
        else if (filter(full)) out.push(full);
    }
    return out;
}

export function tmpDir(prefix) {
    return fs.mkdtempSync(path.join(fs.realpathSync('/private/tmp'), `jobboard-${prefix}-`));
}

export function readHot() {
    const hot = path.join(ROOT, 'public', 'hot');
    return fs.existsSync(hot) ? fs.readFileSync(hot, 'utf8') : null;
}

// Minimal JUnit parser: returns suite totals and every testcase with its outcome.
export function parseJunit(xml) {
    const cases = [];
    const re = /<testcase\b([^>]*?)(\/>|>([\s\S]*?)<\/testcase>)/g;
    let m;
    while ((m = re.exec(xml))) {
        const attrs = Object.fromEntries([...m[1].matchAll(/(\w[\w-]*)="([^"]*)"/g)].map((a) => [a[1], decode(a[2])]));
        const body = m[3] || '';
        cases.push({
            name: attrs.name || '',
            classname: attrs.classname || attrs.class || '',
            failed: /<(failure|error)\b/.test(body),
            skipped: /<skipped\b/.test(body),
        });
    }
    return cases;
}

function decode(s) {
    return s.replace(/&gt;/g, '>').replace(/&lt;/g, '<').replace(/&quot;/g, '"').replace(/&apos;/g, "'").replace(/&amp;/g, '&');
}

const REQUIRED_IDS = {
    php: [...Array(16)].map((_, i) => `B${i + 1}`),
    js: [...Array(24)].map((_, i) => `F${i + 1}`),
};

// Each suite owns its own inventory file (.unlazy/bugs-php.json, .unlazy/bugs-js.json) so the
// backend and frontend work can proceed in parallel; every GATES.md id must have an entry.
export function loadBugInventory(suite) {
    const file = path.join(ROOT, '.unlazy', `bugs-${suite}.json`);
    assert(fs.existsSync(file), `bug inventory ${path.relative(ROOT, file)} is missing`);
    const bugs = JSON.parse(fs.readFileSync(file, 'utf8'));
    assert(Array.isArray(bugs) && bugs.length > 0, `${path.relative(ROOT, file)} is empty`);
    for (const b of bugs) {
        assert(b.id && b.summary && b.suite === suite && Array.isArray(b.tests) && b.tests.length, `malformed bug entry ${JSON.stringify(b)}`);
    }
    const ids = bugs.map((b) => b.id);
    for (const required of REQUIRED_IDS[suite]) assert(ids.includes(required), `bug ${required} from GATES.md has no entry in ${path.relative(ROOT, file)}`);
    return bugs;
}

// Every regression test named in the inventory for this suite must have run and passed.
export function assertRegressionTests(cases, suite) {
    const bugs = loadBugInventory(suite);
    for (const bug of bugs) {
        for (const title of bug.tests) {
            const hits = cases.filter((c) => c.name === title || c.name.endsWith(` > ${title}`) || c.name.endsWith(title));
            assert(hits.length > 0, `${bug.id}: regression test "${title}" did not run`);
            assert(hits.every((c) => !c.failed && !c.skipped), `${bug.id}: regression test "${title}" did not pass`);
        }
    }
    return bugs.length;
}
