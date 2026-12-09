// G1: the whole app is one Laravel project at the repository root.
import fs from 'node:fs';
import path from 'node:path';
import { ROOT, assert, walk } from './lib.mjs';

for (const gone of ['backend', 'frontend']) {
    assert(!fs.existsSync(path.join(ROOT, gone)), `${gone}/ still exists`);
}

const required = [
    'artisan', 'composer.json', 'package.json', 'vite.config.js', 'vitest.config.js',
    'resources/js/app.js', 'resources/js/App.vue', 'resources/views/app.blade.php',
    'resources/css/tailwind.css', 'resources/scss/app.scss', 'routes/api.php', 'routes/web.php',
    'app/Http/Controllers/Jobs', 'database/migrations', 'tests/Feature', 'tests/js',
];
for (const rel of required) assert(fs.existsSync(path.join(ROOT, rel)), `missing ${rel}`);

const manifests = walk(ROOT, (f) => /(^|\/)(package|composer)\.json$/.test(f)).map((f) => path.relative(ROOT, f)).sort();
assert(JSON.stringify(manifests) === JSON.stringify(['composer.json', 'package.json']), `expected exactly one composer.json and one package.json, found ${manifests.join(', ')}`);

const pkg = JSON.parse(fs.readFileSync(path.join(ROOT, 'package.json'), 'utf8'));
const deps = { ...pkg.dependencies, ...pkg.devDependencies };
for (const d of ['vue', 'vue-router', 'pinia', 'laravel-vite-plugin', 'vite']) assert(deps[d], `package.json lacks ${d}`);
const composer = JSON.parse(fs.readFileSync(path.join(ROOT, 'composer.json'), 'utf8'));
assert(composer.require['laravel/framework'], 'composer.json lacks laravel/framework');

console.log(`manifests: ${manifests.join(', ')}`);
console.log('STRUCTURE OK');
