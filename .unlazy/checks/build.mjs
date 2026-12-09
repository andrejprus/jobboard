// G7: the production build succeeds and its manifest holds all three entry points.
import fs from 'node:fs';
import path from 'node:path';
import { ROOT, assert, run, readHot } from './lib.mjs';

const hotBefore = readHot();
const manifestPath = path.join(ROOT, 'public/build/manifest.json');
if (fs.existsSync(manifestPath)) fs.rmSync(manifestPath);
const res = run('npm', ['run', 'build']);
assert(res.status === 0, `npm run build exited ${res.status}\n${(res.stdout + res.stderr).slice(-3000)}`);
assert(!/\b(warn|warning)\b/i.test(res.stdout + res.stderr), `build printed warnings:\n${(res.stdout + res.stderr).slice(-3000)}`);
assert(fs.existsSync(manifestPath), 'build did not write public/build/manifest.json');
const manifest = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
for (const entry of ['resources/css/tailwind.css', 'resources/scss/app.scss', 'resources/js/app.js']) {
    assert(manifest[entry]?.isEntry && fs.existsSync(path.join(ROOT, 'public/build', manifest[entry].file)), `manifest lacks built entry ${entry}`);
}
assert(readHot() === hotBefore, 'the build changed public/hot');
console.log(`${Object.keys(manifest).length} manifest entries`);
console.log('BUILD OK');
