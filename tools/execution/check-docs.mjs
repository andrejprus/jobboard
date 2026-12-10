import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';

const root = new URL('../../', import.meta.url);
const read = (path) => readFileSync(new URL(path, root), 'utf8');
const names = [
    'MASTER_PLAN', 'TASKS', 'PROGRESS', 'BASELINE', 'DECISIONS', 'BLOCKERS', 'TEST_RESULTS',
    'ROUTE_MATRIX', 'COMPONENT_REGISTRY', 'API_REGISTRY', 'DATABASE_CHANGES', 'TRANSLATION_COVERAGE',
    'DEPENDENCIES', 'FINAL_REPORT',
];
const groups = [
    'AUDIT', 'SEC', 'DB', 'API', 'PERF', 'ENUM', 'VAL', 'I18N', 'GEO', 'UI', 'PUBLIC',
    'AUTH', 'CANDIDATE', 'EMPLOYER', 'JOB', 'ATS', 'ADMIN', 'CHAT', 'NOTIFY', 'SEO', 'TEST', 'DOCS', 'CI',
];
const statuses = new Set([
    'pending', 'auditing', 'in_progress', 'testing', 'fixing', 'verifying', 'completed', 'blocked', 'not_applicable',
]);

for (const name of names) {
    const path = new URL('docs/execution/' + name + '.md', root);
    const content = readFileSync(path, 'utf8');
    assert.match(content, /^# .+\n\n\S/u, path.pathname);
    for (const [, target] of content.matchAll(/\]\(([^\s)]+)\)/gu)) {
        const link = new URL(target, path);
        if (link.protocol === 'file:') assert.ok(existsSync(link), name + ' → ' + target);
    }
}

const rows = read('docs/execution/TASKS.md').split('\n')
    .filter((line) => /^\| [A-Z0-9]+-\d{3} \| /u.test(line))
    .map((line) => line.slice(2, -2).split(' | '));
assert.ok(rows.length, 'В реестре задач отсутствуют записи.');
const ids = new Set(rows.map(([id]) => id));
assert.equal(ids.size, rows.length, 'Идентификаторы задач должны быть уникальными.');
for (const group of groups) {
    assert.ok([...ids].some((id) => id.startsWith(group + '-')), 'Нет задач группы ' + group);
}
for (const [id, title, priority, status, dependencies, files, acceptance, result] of rows) {
    assert.match(priority, /^P[0-3]$/u, id);
    assert.ok(title && statuses.has(status) && files && acceptance && result, 'Неполная запись ' + id);
    for (const dependency of dependencies.split(', ').filter((value) => value !== '—')) {
        assert.ok(dependency !== id && ids.has(dependency), id + ' → ' + dependency);
    }
}

const summary = read('docs/execution/FINAL_REPORT.md');
const completed = rows.filter(([, , , status]) => status === 'completed').length;
const blocked = rows.filter(([, , , status]) => status === 'blocked').length;
for (const [label, count] of [
    ['Задачи', rows.length], ['Завершённые', completed], ['Заблокированные', blocked],
    ['Другие открытые', rows.length - completed - blocked],
]) {
    assert.ok(summary.includes('| ' + label + ' | ' + count + ' |'), 'Итог не совпадает с реестром. ' + label);
}
assert.ok(read('AGENTS.md').includes('docs/execution/MASTER_PLAN.md'));
assert.ok(read('GATES.md').includes('docs/execution/TEST_RESULTS.md'));
assert.ok(read('README.md').includes('docs/execution/FINAL_REPORT.md'));
assert.match(read('.github/workflows/verification.yml'), /^\s+- run: npm run quality$/mu);
console.log('EXECUTION DOCUMENTATION VERIFIED');
