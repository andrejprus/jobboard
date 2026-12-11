import assert from 'node:assert/strict';
import { existsSync, lstatSync, readFileSync } from 'node:fs';
import { readTasks, taskGroups } from './tasks.mjs';

const root = new URL('../../', import.meta.url);
const read = (path) => readFileSync(new URL(path, root), 'utf8');
const readme = read('README.md');
assert.match(readme, /^# .+\n\n\S/u);
for (const [, target] of readme.matchAll(/\]\(([^\s)]+)\)/gu)) {
    const link = new URL(target, new URL('README.md', root));
    if (link.protocol === 'file:') assert.ok(existsSync(link), 'README.md → ' + target);
}

const rows = readTasks();
for (const group of taskGroups) {
    assert.ok(rows.some(({ id }) => id.startsWith(group + '-')), 'Нет задач группы ' + group);
}
assert.equal(lstatSync(new URL('docs', root), { throwIfNoEntry: false }), undefined,
    'Каталог docs/ создавать нельзя. Ведите руководство и отчёты в README.md.');
const { scripts } = JSON.parse(read('package.json'));
assert.ok(scripts['check:changelog'], 'Проверка литовского журнала обязательна.');
const changelog = JSON.parse(read('resources/js/modules/public/content/changelog.lt.json'));
assert.ok(changelog.length && Object.keys(changelog[0].sections).length, 'Публичный журнал пуст.');
assert.match(read('.github/workflows/verification.yml'), /^\s+- run: npm run quality -- --ci --dashboard-report=test-results\/execution\/platform-dashboard\.json$/mu);
console.log('EXECUTION DOCUMENTATION VERIFIED');
