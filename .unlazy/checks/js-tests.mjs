// G6: the Vitest suite passes, every frontend source file is in the coverage report with 100%
// function coverage (measured in this run), every JS regression test named in .unlazy/bugs-js.json
// passed, and EnvKit's running Vite (public/hot) is left alone.
import fs from 'node:fs';
import path from 'node:path';
import { ROOT, assert, run, walk, tmpDir, readHot, parseJunit, assertRegressionTests } from './lib.mjs';

const hotBefore = readHot();
const out = tmpDir('vitest');
const junit = path.join(out, 'junit.xml');
const coverageDir = path.join(out, 'coverage');
const res = run('npx', [
    'vitest', 'run',
    '--coverage.enabled', '--coverage.reporter=json-summary', `--coverage.reportsDirectory=${coverageDir}`,
    '--reporter=default', '--reporter=junit', `--outputFile.junit=${junit}`,
]);
assert(res.status === 0, `vitest exited ${res.status}\n${(res.stdout + res.stderr).slice(-4000)}`);

const cases = parseJunit(fs.readFileSync(junit, 'utf8'));
assert(cases.length > 0, 'no test cases ran');
const failed = cases.filter((c) => c.failed);
const skipped = cases.filter((c) => c.skipped);
assert(failed.length === 0, `failed tests: ${failed.map((c) => c.name).join(', ')}`);
assert(skipped.length === 0, `skipped tests: ${skipped.map((c) => c.name).join(', ')}`);

const summary = JSON.parse(fs.readFileSync(path.join(coverageDir, 'coverage-summary.json'), 'utf8'));
const sources = walk(path.join(ROOT, 'resources/js'), (f) => /\.(js|vue)$/.test(f)).map((f) => path.resolve(f));
const reported = Object.keys(summary).filter((k) => k !== 'total').map((k) => path.resolve(k));
const missing = sources.filter((f) => !reported.includes(f));
assert(missing.length === 0, `source files absent from coverage:\n${missing.map((f) => path.relative(ROOT, f)).join('\n')}`);
const notFull = Object.entries(summary)
    .filter(([k, v]) => k !== 'total' && v.functions.pct !== 100)
    .map(([k, v]) => `${path.relative(ROOT, k)} functions ${v.functions.covered}/${v.functions.total}`);
assert(notFull.length === 0, `files below 100% function coverage:\n${notFull.join('\n')}`);
const t = summary.total;
assert(t.functions.total > 50 && t.functions.covered === t.functions.total, `functions ${t.functions.covered}/${t.functions.total}`);

const regressions = assertRegressionTests(cases, 'js');
assert(readHot() === hotBefore, 'the test run changed public/hot');

console.log(`${cases.length} tests passed, ${sources.length} files, functions ${t.functions.covered}/${t.functions.total}, lines ${t.lines.pct}%, statements ${t.statements.pct}%, branches ${t.branches.pct}%, ${regressions} regression entries`);
console.log('JS TESTS OK');
