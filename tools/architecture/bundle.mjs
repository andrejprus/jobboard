import { existsSync, readFileSync, statSync } from 'node:fs';
import path from 'node:path';

const build = path.resolve(import.meta.dirname, '../../public/build');
const fail = (message) => { throw new Error(message); };
const json = (file) => JSON.parse(readFileSync(file, 'utf8'));

if (!existsSync(path.join(build, 'manifest.json'))) fail('Run npm run build before checking the production chunks.');
const manifest = json(path.join(build, 'manifest.json'));
const budgets = json(path.resolve(import.meta.dirname, '../perf/public-budgets.json'));
const entryKey = 'resources/js/app.js';
const entry = manifest[entryKey];
if (!entry?.isEntry) fail('Production application entry is missing.');

const initial = new Set();
function visit(key, visited = initial) {
    if (visited.has(key)) return;
    visited.add(key);
    for (const dependency of manifest[key]?.imports ?? []) visit(dependency, visited);
}
visit(entryKey);
const lazy = [
    'resources/js/components/layouts/AdminLayout.vue',
    'resources/js/components/layouts/CandidateLayout.vue',
    'resources/js/components/layouts/EmployerLayout.vue',
    'resources/js/modules/jobs/pages/JobFormView.vue',
    'resources/js/components/resumes/ResumeBuilder.vue',
    'resources/js/components/resumes/ResumePreview.vue',
    'resources/js/modules/messaging/pages/ChatView.vue',
];
for (const key of lazy) {
    const chunk = manifest[key];
    if (!chunk?.isDynamicEntry || initial.has(key) || chunk.file === entry.file) fail(`Expected an independent lazy chunk for ${key}`);
}
const heavy = new Set(lazy);
for (const name of ['UiChart', 'FormRichTextEditor']) {
    const definitions = Object.entries(manifest).filter(([, chunk]) => chunk.name === name);
    if (!definitions.length || definitions.some(([key]) => initial.has(key))) fail(`Expected an isolated feature chunk for ${name}`);
    definitions.forEach(([key]) => heavy.add(key));
}

const initialModules = new Set([...initial].map((key) => manifest[key]?.file).filter(Boolean).filter((file) => file.endsWith('.js')));
const bytes = [...initialModules].reduce((total, file) => total + statSync(path.join(build, file)).size, 0);
if (bytes > budgets.entryJavaScriptBytes) fail(`Initial JavaScript exceeds ${budgets.entryJavaScriptBytes} bytes: ${bytes}`);

console.log(`${lazy.length} lazy entries, ${bytes} bytes of initial JavaScript`);

for (const page of ['modules/public/pages/HomeView.vue', 'modules/jobs/pages/JobIndex.vue', 'modules/jobs/pages/JobShow.vue']) {
    const key = `resources/js/${page}`;
    if (!manifest[key]?.isDynamicEntry) fail(`Missing production route: ${page}`);
    const dependencies = new Set(initial);
    visit('resources/js/components/layouts/PublicLayout.vue', dependencies);
    visit(key, dependencies);
    for (const dependency of dependencies) {
        if (heavy.has(dependency) || /Translation(?:Workspace|Manager)|PipelineView|InterviewCalendar|PdfViewer|ReportBuilder|_workspaces|_chat\./iu.test(dependency)) {
            fail(`Public route ${page} loads a private or editor chunk: ${dependency}`);
        }
    }
}
console.log('BUNDLE VERIFIED');
