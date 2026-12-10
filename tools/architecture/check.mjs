import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync, statSync } from 'node:fs';
import path from 'node:path';

const root = path.resolve(import.meta.dirname, '../..');
const build = path.join(root, 'public/build');
const fail = (message) => { throw new Error(message); };
const json = (file) => JSON.parse(readFileSync(file, 'utf8'));

for (const [command, args] of [
    [process.execPath, ['tools/changelog/check.mjs']],
    [process.env.PHP_BIN || 'php', ['tools/architecture/backend.php']],
    [process.env.PHP_BIN || 'php', ['tools/architecture/modules.php']],
    [process.execPath, ['tools/architecture/frontend.mjs']],
    [process.execPath, ['tools/architecture/design-system.mjs']],
]) {
    const result = spawnSync(command, args, { cwd: root, stdio: 'inherit' });
    if (result.error) throw result.error;
    if (result.status !== 0) process.exit(result.status ?? 1);
}

if (!existsSync(path.join(build, 'manifest.json'))) fail('Run npm run build before checking the production chunks.');
const manifest = json(path.join(build, 'manifest.json'));
const entryKey = 'resources/js/app.js';
const entry = manifest[entryKey];
if (!entry?.isEntry) fail('Production application entry is missing.');

const initial = new Set();
function visit(key) {
    if (initial.has(key)) return;
    initial.add(key);
    for (const dependency of manifest[key]?.imports ?? []) visit(dependency);
}
visit(entryKey);
const lazy = [
    'resources/js/components/layouts/AdminLayout.vue',
    'resources/js/components/layouts/CandidateLayout.vue',
    'resources/js/components/layouts/EmployerLayout.vue',
    'resources/js/modules/jobs/pages/JobFormView.vue',
    'resources/js/components/resumes/ResumeBuilder.vue',
    'resources/js/modules/messaging/pages/ChatView.vue',
];
for (const key of lazy) {
    const chunk = manifest[key];
    if (!chunk?.isDynamicEntry || initial.has(key) || chunk.file === entry.file) fail(`Expected an independent lazy chunk for ${key}`);
}

const initialModules = new Set([...initial].map((key) => manifest[key]?.file).filter(Boolean).filter((file) => file.endsWith('.js')));
const bytes = [...initialModules].reduce((total, file) => total + statSync(path.join(build, file)).size, 0);
if (bytes > 300 * 1024) fail(`Initial JavaScript exceeds the 300 KiB budget: ${bytes} bytes`);

console.log(`${lazy.length} lazy entries, ${bytes} bytes of initial JavaScript`);
console.log('ARCHITECTURE VERIFIED');
