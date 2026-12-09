// G3: every frontend request goes through the shared api client; no hardcoded API host,
// no Bearer token read from localStorage (the SPA uses Sanctum cookie auth).
import fs from 'node:fs';
import path from 'node:path';
import { ROOT, assert, walk } from './lib.mjs';

const RULES = [
    { name: 'direct axios import', re: /from\s+['"]axios['"]/, allow: ['resources/js/services/api.js'] },
    { name: 'localStorage token/user', re: /localStorage\.(get|set)Item\(\s*['"](token|user)['"]/ },
    { name: 'Authorization header', re: /['"]Authorization['"]\s*:/ },
    { name: 'hardcoded API host', re: /https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?/ },
    { name: 'blocking alert()', re: /(^|[^\w.])alert\(/ },
];

function scan(rel, text) {
    return RULES.filter((r) => !(r.allow || []).includes(rel) && r.re.test(text)).map((r) => `${rel}: ${r.name}`);
}

// Positive control: each rule must fire on a fixture that contains its pattern.
const fixture = "import axios from 'axios'; localStorage.getItem('token'); headers: { 'Authorization': x }; get('http://localhost:8000/api'); alert('x');";
assert(scan('fixture.vue', fixture).length === RULES.length, 'positive control: not every rule fired');
assert(scan('resources/js/services/api.js', "import axios from 'axios';").length === 0, 'allowlist control failed');

const files = walk(path.join(ROOT, 'resources/js'), (f) => /\.(vue|js)$/.test(f));
assert(files.length > 20, `expected the frontend sources, found ${files.length}`);
const hits = files.flatMap((f) => scan(path.relative(ROOT, f), fs.readFileSync(f, 'utf8')));
assert(hits.length === 0, `forbidden patterns:\n${hits.join('\n')}`);

console.log(`${files.length} frontend files scanned`);
console.log('HYGIENE OK');
