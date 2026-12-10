import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { parseArgs } from 'node:util';
import { compareCatalogs, loadFrontendCatalogs } from './catalogs.mjs';
import { scanFrontend } from './frontend.mjs';

const { values } = parseArgs({
    options: { root: { type: 'string' }, report: { type: 'boolean' }, php: { type: 'boolean' } },
});
const root = values.root ? path.resolve(values.root) : path.resolve(import.meta.dirname, '../..');
const frontend = path.join(root, 'resources/js');
const errors = [];
const findings = [];
const catalogs = loadFrontendCatalogs(path.join(frontend, 'localization/locales'), errors);
const vue = compareCatalogs(catalogs, errors, findings);
const references = scanFrontend(root, frontend, catalogs.get('en') ?? new Map(), errors, findings);
const coverage = { vue, references };

if (values.php) {
    const result = spawnSync(process.env.PHP_BIN || 'php', [path.join(import.meta.dirname, 'audit-php.php'), root], { encoding: 'utf8' });
    if (result.status !== 0) {
        const detail = result.error?.message || result.stderr?.trim() || result.stdout?.trim()
            || `Process ended with ${result.signal ?? result.status}`;
        errors.push({ code: 'php-audit-failed', detail });
    } else {
        const php = JSON.parse(result.stdout);
        coverage.php = compareCatalogs(new Map(Object.entries(php.catalogs).map(([locale, messages]) => [locale, new Map(Object.entries(messages))])), errors, findings, { php: true });
        errors.push(...php.errors);
        findings.push(...php.findings);
    }
}

const totals = (items) => Object.fromEntries([...items.reduce((counts, { code }) =>
    counts.set(code, (counts.get(code) ?? 0) + 1), new Map())].sort(([left], [right]) => left.localeCompare(right)));
const report = { coverage, totals: { errors: totals(errors), findings: totals(findings) }, errors, findings };
if (values.report) {
    console.log(JSON.stringify(report, null, 2));
} else {
    console.log('Localization audit:', JSON.stringify(report.totals));
    for (const item of errors.slice(0, 20)) console.error(JSON.stringify(item));
    if (errors.length > 20) console.error(`Use --report to inspect all ${errors.length} errors.`);
    if (errors.length === 0) console.log('LOCALIZATION VERIFIED');
}
process.exitCode = errors.length === 0 ? 0 : 1;
