// G2: Tailwind and its plugins are on the npm "latest" release, and every class used in the
// templates is valid and canonical for that release (judged by Tailwind's own design system).
import fs from 'node:fs';
import { compile } from 'sass-embedded';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { ROOT, assert, run, walk } from './lib.mjs';

const packages = ['tailwindcss', '@tailwindcss/postcss', '@tailwindcss/forms', '@tailwindcss/typography'];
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
const cssPath = path.join(ROOT, 'resources/scss/app.scss');
const ds = await twn.__unstable__loadDesignSystem(compile(cssPath).css, { base: path.dirname(cssPath) });

// Non-utility marker classes that Tailwind reads through variants (group-hover:, peer-*).
const MARKERS = new Set(['group', 'peer']);
// v3 leftovers that v4 still accepts but that no longer do what v3 code relied on: in v3 the bare
// `transform` applied a real transform (a stacking context that lifted modal panels above their
// overlays); in v4 it resolves to no transform at all. Strip it and position the element instead.
const V3_NO_OPS = new Map([['transform', 'no-op in v4; it no longer creates a stacking context, use relative/z-* instead']]);

function problems(tokens) {
    const out = [];
    const unique = [...new Set(tokens)];
    const css = ds.candidatesToCss(unique);
    unique.forEach((token, i) => {
        if (MARKERS.has(token)) return;
        const base = token.split(':').pop();
        if (V3_NO_OPS.has(base)) { out.push(`${token} (${V3_NO_OPS.get(base)})`); return; }
        if (!css[i]) { out.push(`${token} (not a Tailwind ${ds.theme ? 'v4' : ''} class)`); return; }
        const canonical = ds.canonicalizeCandidates([token]).join(' ');
        if (canonical !== token) out.push(`${token} (use ${canonical})`);
    });
    return out;
}

// Positive control: the detector must flag removed, deprecated and unknown classes.
const control = problems(['flex', 'bg-opacity-50', 'flex-shrink-0', 'ring-opacity-5', 'definitely-not-a-class', 'transform', 'sm:transform', 'transform-gpu']);
assert(control.length === 6 && !control.some((p) => p.startsWith('flex ') || p.startsWith('transform-gpu')), `positive control failed: ${control.join(', ')}`);

// String literals that are compared against (status === 'hired') are data, not classes.
function bindingStrings(expr) {
    const out = [];
    for (const s of expr.matchAll(/'([^']*)'/g)) {
        const before = expr.slice(0, s.index).trimEnd();
        const after = expr.slice(s.index + s[0].length).trimStart();
        if (/[=!]==?$/.test(before) || /^[=!]==?/.test(after)) continue;
        out.push(s[1]);
    }
    return out;
}

function classTokens(source) {
    const tokens = [];
    for (const m of source.matchAll(/(?<![:\w-])class="([^"]*)"/g)) tokens.push(...m[1].split(/\s+/));
    for (const m of source.matchAll(/:class="([^"]*)"/g)) {
        for (const s of bindingStrings(m[1])) tokens.push(...s.split(/\s+/));
    }
    return tokens.filter((t) => t && !t.includes('{{'));
}

// Class lists kept in <script> (lookup tables, computed classes): a string literal counts as a
// class list when at least half of its tokens are Tailwind classes. Its Tailwind tokens must be
// canonical and its other utility-shaped tokens (containing "-" or ":") must be valid.
function scriptProblems(source) {
    const scripts = [...source.matchAll(/<script[^>]*>([\s\S]*?)<\/script>/g)].map((m) => m[1]);
    const code = scripts.length ? scripts.join('\n') : source;
    const out = [];
    let lists = 0;
    for (const m of code.matchAll(/(['"`])((?:(?!\1)[^\\\n$]){2,})\1/g)) {
        const tokens = m[2].trim().split(/\s+/).filter(Boolean);
        if (!tokens.length) continue;
        const css = ds.candidatesToCss(tokens);
        const valid = css.filter(Boolean).length;
        if (valid === 0 || valid * 2 < tokens.length) continue;
        lists++;
        tokens.forEach((t, i) => {
            if (css[i]) {
                const canonical = ds.canonicalizeCandidates([t]).join(' ');
                if (canonical !== t) out.push(`${t} (use ${canonical})`);
            } else if (/[-:]/.test(t)) {
                out.push(`${t} (not a Tailwind class)`);
            }
        });
    }
    return { out, lists };
}

// Controls for the extractors: comparisons are skipped, script class lists are inspected.
assert(JSON.stringify(classTokens(`<i :class="{ 'bg-red-100 text-red-800': s === 'hired' }"></i>`)) === JSON.stringify(['bg-red-100', 'text-red-800']), 'binding extractor control failed');
const scriptControl = scriptProblems("<script>const A = { a: 'bg-yellow-100 flex-shrink-0 bg-opacity-50 grow', m: 'Failed to load hidden jobs' };</script>");
assert(scriptControl.lists === 1 && scriptControl.out.length === 2, `script extractor control failed: ${JSON.stringify(scriptControl)}`);

const files = [
    ...walk(path.join(ROOT, 'resources/js'), (f) => f.endsWith('.vue')),
    ...walk(path.join(ROOT, 'resources/views'), (f) => f.endsWith('.blade.php')),
];
assert(files.length > 10, `expected the Vue/Blade templates, found ${files.length}`);
let total = 0;
let scriptLists = 0;
const report = [];
for (const file of [...files, ...walk(path.join(ROOT, 'resources/js'), (f) => f.endsWith('.js'))]) {
    const source = fs.readFileSync(file, 'utf8');
    const bad = [];
    if (!file.endsWith('.js')) {
        const tokens = classTokens(source);
        total += tokens.length;
        bad.push(...problems(tokens));
    }
    if (!file.endsWith('.blade.php')) {
        const sp = scriptProblems(source);
        scriptLists += sp.lists;
        bad.push(...sp.out);
    }
    if (bad.length) report.push(`${path.relative(ROOT, file)}: ${[...new Set(bad)].join(', ')}`);
}
assert(report.length === 0, `non-canonical or invalid classes:\n${report.join('\n')}`);
assert(total > 500, `only ${total} class tokens found; extraction looks broken`);

const twCss = compile(cssPath).css;
for (const plugin of ['@tailwindcss/forms', '@tailwindcss/typography']) {
    assert(twCss.includes(`@plugin '${plugin}'`), `app.css does not load ${plugin}`);
}

console.log(`${files.length} templates, ${total} class tokens checked, ${scriptLists} class lists in scripts`);
console.log('TAILWIND OK');
