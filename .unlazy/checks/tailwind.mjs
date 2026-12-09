// G2: Tailwind and its plugins are on the npm "latest" release, and every class used in the
// templates is valid and canonical for that release (judged by Tailwind's own design system).
import fs from 'node:fs';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { ROOT, assert, run, walk } from './lib.mjs';

const packages = ['tailwindcss', '@tailwindcss/vite', '@tailwindcss/forms', '@tailwindcss/typography'];
const pkg = JSON.parse(fs.readFileSync(path.join(ROOT, 'package.json'), 'utf8'));
const declared = { ...pkg.dependencies, ...pkg.devDependencies };
for (const name of packages) {
    const view = run('npm', ['view', name, 'version']);
    assert(view.status === 0, `npm view ${name} failed: ${view.stderr}`);
    const latest = view.stdout.trim();
    const installed = JSON.parse(fs.readFileSync(path.join(ROOT, 'node_modules', name, 'package.json'), 'utf8')).version;
    assert(installed === latest, `${name}: installed ${installed}, npm latest is ${latest}`);
    assert(declared[name] === `^${latest}`, `${name}: package.json declares ${declared[name]}, expected ^${latest}`);
    console.log(`${name} ${installed} (latest)`);
}

const twn = await import(pathToFileURL(path.join(ROOT, 'node_modules/@tailwindcss/node/dist/index.mjs')).href);
const cssPath = path.join(ROOT, 'resources/css/tailwind.css');
const ds = await twn.__unstable__loadDesignSystem(fs.readFileSync(cssPath, 'utf8'), { base: path.dirname(cssPath) });

// Non-utility marker classes that Tailwind reads through variants (group-hover:, peer-*).
const MARKERS = new Set(['group', 'peer']);

function problems(tokens) {
    const out = [];
    const unique = [...new Set(tokens)];
    const css = ds.candidatesToCss(unique);
    unique.forEach((token, i) => {
        if (MARKERS.has(token)) return;
        if (!css[i]) { out.push(`${token} (not a Tailwind ${ds.theme ? 'v4' : ''} class)`); return; }
        const canonical = ds.canonicalizeCandidates([token]).join(' ');
        if (canonical !== token) out.push(`${token} (use ${canonical})`);
    });
    return out;
}

// Positive control: the detector must flag removed, deprecated and unknown classes.
const control = problems(['flex', 'bg-opacity-50', 'flex-shrink-0', 'ring-opacity-5', 'definitely-not-a-class']);
assert(control.length === 4 && !control.some((p) => p.startsWith('flex ')), `positive control failed: ${control.join(', ')}`);

function classTokens(source) {
    const tokens = [];
    for (const m of source.matchAll(/(?<![:\w-])class="([^"]*)"/g)) tokens.push(...m[1].split(/\s+/));
    for (const m of source.matchAll(/:class="([^"]*)"/g)) {
        for (const s of m[1].matchAll(/'([^']*)'/g)) tokens.push(...s[1].split(/\s+/));
    }
    return tokens.filter((t) => t && !t.includes('{{'));
}

const files = [
    ...walk(path.join(ROOT, 'resources/js'), (f) => f.endsWith('.vue')),
    ...walk(path.join(ROOT, 'resources/views'), (f) => f.endsWith('.blade.php')),
];
assert(files.length > 10, `expected the Vue/Blade templates, found ${files.length}`);
let total = 0;
const report = [];
for (const file of files) {
    const tokens = classTokens(fs.readFileSync(file, 'utf8'));
    total += tokens.length;
    const bad = problems(tokens);
    if (bad.length) report.push(`${path.relative(ROOT, file)}: ${bad.join(', ')}`);
}
assert(report.length === 0, `non-canonical or invalid classes:\n${report.join('\n')}`);
assert(total > 500, `only ${total} class tokens found; extraction looks broken`);

const twCss = fs.readFileSync(cssPath, 'utf8');
for (const plugin of ['@tailwindcss/forms', '@tailwindcss/typography']) {
    assert(twCss.includes(`@plugin '${plugin}'`), `tailwind.css does not load ${plugin}`);
}

console.log(`${files.length} templates, ${total} class tokens checked`);
console.log('TAILWIND OK');
