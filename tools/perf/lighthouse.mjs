import { spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { fileURLToPath } from 'node:url';
import { chromium } from '@playwright/test';
import lighthouse from 'lighthouse';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const appPort = Number(process.env.JOBBOARD_E2E_PORT ?? 9413);
const runs = Number(process.env.JOBBOARD_LIGHTHOUSE_RUNS ?? 3);
const reportOnly = process.argv.includes('--report-only');
const slow = process.argv.includes('--slow');
const budgets = JSON.parse(await readFile(join(root, 'tools/perf/public-budgets.json'), 'utf8'));
const { score: minimumScore, ...throttling } = budgets.lighthouse;
if (!Number.isInteger(appPort) || appPort < 1024 || appPort > 65535) throw new Error('Invalid fixture port.');
if (!Number.isInteger(runs) || runs < 1 || runs > 5) throw new Error('Use 1–5 cold runs per page.');

const origin = `http://127.0.0.1:${appPort}`;
const fixtureId = randomBytes(16).toString('hex');
const profile = await mkdtemp(join(tmpdir(), 'jobboard-lighthouse-'));
const setup = spawn(process.execPath, ['tools/testing/serve-app.mjs', String(appPort)], {
    cwd: root, stdio: 'ignore', env: { ...process.env, JOBBOARD_LAB_COMPRESSION: '1', JOBBOARD_HTTP_BENCH_ID: fixtureId },
});
let chrome;

async function waitFor(child, probe, attempts) {
    for (let attempt = 0; attempt < attempts; attempt++) {
        if (child.exitCode !== null || child.signalCode !== null) throw new Error('The performance fixture or browser exited early.');
        const value = await probe().catch(() => undefined);
        if (value) return value;
        await delay(250);
    }
    throw new Error('The performance fixture or browser did not respond.');
}

async function stop(child) {
    if (!child || child.exitCode !== null || child.signalCode !== null) return;
    const exited = once(child, 'exit');
    child.kill('SIGTERM');
    await exited;
}

try {
    await waitFor(setup, async () => {
        const response = await fetch(origin + '/up');
        return response.ok && response.headers.get('x-jobboard-perf-fixture') === fixtureId;
    }, 360);
    const jobs = await fetch(origin + '/api/v1/public/jobs?per_page=1');
    const slug = jobs.ok && (await jobs.json()).data?.[0]?.slug;
    if (!slug) throw new Error('A published vacancy is required in the fixture.');
    chrome = spawn(process.env.CHROME_PATH || chromium.executablePath(), [
        '--headless=new', '--no-sandbox', '--disable-background-networking', '--no-first-run',
        '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank',
    ], { stdio: 'ignore' });
    const port = await waitFor(chrome, async () => Number((await readFile(join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]), 80);
    const version = await (await fetch(`http://127.0.0.1:${port}/json/version`)).json();
    let failed = false;

    for (const [route, destination] of [['/', '/'], ['/jobs', '/jobs'], ['/jobs/:slug', '/jobs/' + encodeURIComponent(slug)]]) {
        const measured = [];
        for (let run = 0; run < runs; run++) {
            const result = await lighthouse(origin + destination, {
                port, onlyCategories: ['performance'], logLevel: 'error',
                ...(slow ? {} : { throttling }),
            });
            const report = result?.lhr;
            if (!report || report.runtimeError) throw new Error(report?.runtimeError?.message ?? 'Lighthouse returned no report.');
            const score = Math.round(report.categories.performance.score * 100);
            const lcp = report.audits['largest-contentful-paint'].numericValue;
            const cls = report.audits['cumulative-layout-shift'].numericValue;
            const tbt = report.audits['total-blocking-time'].numericValue;
            if (![score, lcp, cls, tbt].every(Number.isFinite)) throw new Error('Lighthouse returned incomplete metrics.');
            measured.push({ score, lcp, cls, tbt });
        }
        const median = Object.fromEntries(Object.keys(measured[0]).map((key) => {
            const sorted = measured.map((sample) => sample[key]).sort((a, b) => a - b);
            const middle = Math.floor(sorted.length / 2);
            return [key, sorted.length % 2 ? sorted[middle] : (sorted[middle - 1] + sorted[middle]) / 2];
        }));
        console.log(JSON.stringify({ kind: 'lighthouse-mobile-simulated', profile: slow ? 'slow-4g' : 'fast-4g', browser: version.Browser, route, median, measured }));
        if (median.score < minimumScore || median.lcp > budgets.vitals.LCP || median.cls > budgets.vitals.CLS) failed = true;
    }

    if (failed && !reportOnly) throw new Error('A public page exceeded the Lighthouse performance budget.');
    if (!failed) console.log('LIGHTHOUSE PERFORMANCE VERIFIED');
} finally {
    await Promise.all([stop(chrome), stop(setup)]);
    await rm(profile, { recursive: true, force: true });
}
