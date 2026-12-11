import { spawnSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseArgs } from 'node:util';
import manifest from '../../tools/execution/inventories/VISUAL_ROUTES.json' with { type: 'json' };
import languageSeed from '../../database/data/system/locales.json' with { type: 'json' };
import { auditWidths, captureSizes } from '../execution/visual-pages.mjs';
import { firefoxAppData } from './firefox-data.mjs';

const accounts = ['guest', 'seeker', 'employer', 'admin'];
const browsers = ['chromium', 'firefox', 'webkit'];
const { values } = parseArgs({ options: {
    account: { type: 'string' },
    route: { type: 'string' },
    locale: { type: 'string' },
    'all-locales': { type: 'boolean' },
    'all-widths': { type: 'boolean' },
    browser: { type: 'string', default: 'chromium' },
} });
if (values.account && !accounts.includes(values.account)) {
    throw new RangeError('--account must be guest, seeker, employer or admin.');
}
if (values.route && !values.account) throw new RangeError('--route requires --account.');
if (values.route && !manifest.routes.some(({ name, account }) => name === values.route && account === values.account)) {
    throw new RangeError('Route is outside the selected account.');
}
if (values.locale && values['all-locales']) throw new RangeError('Choose --locale or --all-locales.');
const locales = values['all-locales'] ? Object.keys(languageSeed.locales) : [values.locale ?? languageSeed.default];
if (locales.some((locale) => !Object.hasOwn(languageSeed.locales, locale))) {
    throw new RangeError('--locale must be a seeded platform language.');
}
if (!browsers.includes(values.browser)) throw new RangeError('--browser must be chromium, firefox or webkit.');

const root = fileURLToPath(new URL('../../', import.meta.url));
const port = Number(process.env.JOBBOARD_E2E_PORT || 8161);
const startedAt = new Date().toISOString();
const reports = join(root, 'test-results/visual-routes/runs', startedAt.replaceAll(':', '-') + '-' + randomUUID());
mkdirSync(reports, { recursive: true });
const cli = fileURLToPath(import.meta.resolve('@playwright/test/cli'));
const selectedAccounts = values.account ? [values.account] : accounts;
const revision = spawnSync('git', ['rev-parse', 'HEAD'], { cwd: root, encoding: 'utf8' });
const status = spawnSync('git', ['status', '--porcelain'], { cwd: root, encoding: 'utf8' });
const batches = [];
const firefoxData = firefoxAppData(values.browser === 'firefox');

function runBatch(account, locale, batch, index, total) {
    const suffix = values.route ? '-' + values.route.replace(/[^\w.-]/gu, '_') : total > 1 ? '-' + (index + 1) : '';
    const runName = account + suffix + '-' + locale;
    const name = '(?:' + batch.map(RegExp.escape).join('|') + ')$';
    const report = runName + '.json';
    const result = spawnSync(process.execPath, [
        cli, 'test', '--config', 'playwright.route-audit.config.js',
        '--grep', RegExp.escape(account) + ' · ' + name,
        '--output', join(reports, runName), '--reporter=line,json',
    ], {
        cwd: root,
        env: {
            ...process.env,
            ...firefoxData.env,
            JOBBOARD_E2E_PORT: String(port + accounts.indexOf(account)),
            JOBBOARD_E2E_VISUAL_ROUTES: '1',
            JOBBOARD_E2E_VISUAL_LOCALE: locale,
            JOBBOARD_E2E_VISUAL_BROWSER: values.browser,
            JOBBOARD_E2E_VISUAL_ALL_WIDTHS: values['all-widths'] ? '1' : '0',
            PLAYWRIGHT_JSON_OUTPUT_NAME: join(reports, report),
        },
        stdio: 'inherit',
    });
    let stats;
    try { ({ stats } = JSON.parse(readFileSync(join(reports, report), 'utf8'))); }
    catch (error) { console.error(`${report}: ${error.message}`); }
    if (result.error) console.error(result.error.message);
    const passed = result.status === 0 && stats?.expected === batch.length
        && stats.flaky === 0 && stats.skipped === 0 && stats.unexpected === 0;
    return { account, locale, routes: batch, report: stats ? report : null, stats, exitCode: result.status, passed };
}

try {
    for (const locale of locales) for (const account of selectedAccounts) {
        const names = manifest.routes.filter((entry) => entry.account === account).map(({ name }) => name);
        // Screens share the real API quota. Give each batch a fresh SQLite and cache.
        const batchSize = account === 'guest' ? 8 : 12;
        const routeBatches = values.route ? [[values.route]]
            : Array.from({ length: Math.ceil(names.length / batchSize) }, (_, index) => names.slice(index * batchSize, (index + 1) * batchSize));
        for (const [index, batch] of routeBatches.entries()) {
            batches.push(runBatch(account, locale, batch, index, routeBatches.length));
        }
    }
} finally {
    firefoxData.close();
}
const passed = batches.length > 0 && batches.every((batch) => batch.passed);
const summary = join(reports, 'summary.json');
writeFileSync(summary, JSON.stringify({
    schema: 1,
    startedAt,
    finishedAt: new Date().toISOString(),
    environment: 'browser-fixtures',
    revision: revision.status === 0 ? revision.stdout.trim() : null,
    dirty: status.status === 0 ? status.stdout.length > 0 : null,
    browser: values.browser,
    accounts: selectedAccounts,
    locales,
    widths: values['all-widths'] ? auditWidths : [...captureSizes.keys()],
    screenshotWidths: [...captureSizes.keys()],
    passed,
    batches,
}, null, 2) + '\n');
console.log(`${passed ? 'VISUAL ROUTES VERIFIED' : 'VISUAL ROUTES FAILED'} ${summary}`);
if (!passed) process.exitCode = 1;
