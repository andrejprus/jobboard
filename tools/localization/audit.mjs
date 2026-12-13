import { existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { parseArgs } from 'node:util';
import { compareCatalogs, loadFrontendCatalogs, phpCatalogs, phpFrontendEntries } from './catalogs.mjs';
import { scanFrontend } from './frontend.mjs';

const { values } = parseArgs({
    options: {
        root: { type: 'string' }, report: { type: 'boolean' }, php: { type: 'boolean' },
        'write-usage': { type: 'boolean' }, 'check-usage': { type: 'boolean' },
    },
});
const root = values.root ? path.resolve(values.root) : path.resolve(import.meta.dirname, '../..');
const frontend = path.join(root, 'resources/js');
const errors = [];
const findings = [];
const catalogs = loadFrontendCatalogs(path.join(frontend, 'localization/locales'), errors);
const coverage = {};
let phpReferences = {};
let phpSource = {};

if (values.php || values['write-usage'] || values['check-usage']) {
    try {
        const php = phpCatalogs(root);
        phpReferences = php.references;
        phpSource = php.catalogs.en ?? {};
        for (const [locale, messages] of Object.entries(php.catalogs)) {
            const frontendMessages = catalogs.get(locale);
            if (!frontendMessages) continue;
            for (const [key, message] of phpFrontendEntries(messages)) frontendMessages.set(key, message);
        }
        coverage.php = compareCatalogs(new Map(Object.entries(php.catalogs).map(([locale, messages]) => [locale, new Map(Object.entries(messages))])), errors, findings, { php: true });
        errors.push(...php.errors);
        findings.push(...php.findings);
    } catch (error) {
        errors.push({ code: 'php-audit-failed', detail: error.message });
    }
}

coverage.vue = compareCatalogs(catalogs, errors, findings);
const english = catalogs.get('en') ?? new Map();
const serverCatalog = values.php || values['check-usage'] || values['write-usage']
    ? new Map([...english, ...Object.entries(phpSource)]) : null;
const { usage, ...referenceCounts } = scanFrontend(root, frontend, english, errors, findings, serverCatalog);
coverage.references = referenceCounts;

if ((values['write-usage'] || values['check-usage']) && errors.length === 0) {
    const keys = new Set([...Object.keys(phpSource), ...Object.keys(phpReferences), ...english.keys()]);
    const eligible = findings.filter(({ code, pattern }) => code === 'dynamic-reference' && /^(?:[\w-]+::)?[a-z][\w-]*\.[\w.*-]*\*/i.test(pattern));
    const patterns = eligible.map(({ pattern, file, line }) => ({
        match: new RegExp(`^${pattern.split('*').map((part) => part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('.*')}$`),
        location: { file, line, kind: 'dynamic' },
    }));
    const references = {};
    for (const key of [...keys].sort()) {
        const observed = [...(usage.get(key) ?? []), ...(phpReferences[key] ?? [])];
        for (const { match, location } of patterns) {
            if (match.test(key)) observed.push(location);
        }
        if (observed.length === 0) continue;

        const unique = new Map(observed.map((item) => [`${item.file}:${item.line}:${item.kind}`, item]));
        const importance = { static: 0, group: 1, dynamic: 2 };
        references[key] = [...unique.values()].sort((a, b) => importance[a.kind] - importance[b.kind]
            || (a.file < b.file ? -1 : a.file > b.file ? 1 : a.line - b.line)).slice(0, 20);
    }

    const generated = JSON.stringify({ schema: 1, references }) + '\n';
    const relative = 'resources/localization/translation-usage.json';
    const destination = path.join(root, relative);
    if (values['write-usage']) {
        mkdirSync(path.dirname(destination), { recursive: true });
        const temporary = `${destination}.${process.pid}.tmp`;
        writeFileSync(temporary, generated);
        renameSync(temporary, destination);
    } else if (!existsSync(destination) || readFileSync(destination, 'utf8') !== generated) {
        errors.push({ code: 'stale-usage-registry', file: relative });
    }
}

const totals = (items) => Object.fromEntries([...items.reduce((counts, { code }) =>
    counts.set(code, (counts.get(code) ?? 0) + 1), new Map())].sort(([left], [right]) => left.localeCompare(right)));
const report = { coverage, totals: { errors: totals(errors), findings: totals(findings) }, errors, findings };
if (values.report) {
    console.log(JSON.stringify(report, null, 2));
} else {
    console.log(JSON.stringify(report.totals));
    for (const item of errors.slice(0, 20)) console.error(JSON.stringify(item));
    if (errors.length > 20) console.error(JSON.stringify({ remaining: errors.length - 20, full_report: '--report' }));
    if (errors.length === 0) console.log('LOCALIZATION VERIFIED');
}
process.exitCode = errors.length === 0 ? 0 : 1;
