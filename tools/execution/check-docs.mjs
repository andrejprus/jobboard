import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { readTasks, taskGroups } from './tasks.mjs';

const root = new URL('../../', import.meta.url);
const read = (path) => readFileSync(new URL(path, root), 'utf8');
const names = [
    'MASTER_PLAN', 'TASKS', 'PROGRESS', 'BASELINE', 'DECISIONS', 'BLOCKERS', 'TEST_RESULTS',
    'ROUTE_MATRIX', 'COMPONENT_REGISTRY', 'API_REGISTRY', 'DATABASE_CHANGES', 'TRANSLATION_COVERAGE', 'PLATFORM_COVERAGE', 'VISUAL_COVERAGE',
    'DEPENDENCIES', 'COMMANDS', 'FINAL_REPORT',
];
for (const name of names) {
    const path = new URL('docs/execution/' + name + '.md', root);
    const content = readFileSync(path, 'utf8');
    assert.match(content, /^# .+\n\n\S/u, path.pathname);
    for (const [, target] of content.matchAll(/\]\(([^\s)]+)\)/gu)) {
        const link = new URL(target, path);
        if (link.protocol === 'file:') assert.ok(existsSync(link), name + ' → ' + target);
    }
}

const rows = readTasks();
for (const group of taskGroups) {
    assert.ok(rows.some(({ id }) => id.startsWith(group + '-')), 'Нет задач группы ' + group);
}

const summary = read('docs/execution/FINAL_REPORT.md');
const completed = rows.filter(({ status }) => status === 'completed').length;
const blocked = rows.filter(({ status }) => status === 'blocked').length;
for (const [label, count] of [
    ['Задачи', rows.length], ['Завершённые', completed], ['Заблокированные', blocked],
    ['Другие открытые', rows.length - completed - blocked],
]) {
    assert.ok(summary.includes('| ' + label + ' | ' + count + ' |'), 'Итог не совпадает с реестром. ' + label);
}
assert.ok(read('AGENTS.md').includes('docs/execution/MASTER_PLAN.md'));
assert.ok(read('GATES.md').includes('docs/execution/TEST_RESULTS.md'));
assert.ok(read('README.md').includes('docs/execution/FINAL_REPORT.md'));
assert.match(read('.github/workflows/verification.yml'), /^\s+- run: npm run quality -- --ci --dashboard-report=test-results\/execution\/platform-dashboard\.json$/mu);
console.log('EXECUTION DOCUMENTATION VERIFIED');
