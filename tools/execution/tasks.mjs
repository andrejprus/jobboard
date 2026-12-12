import { readFileSync } from 'node:fs';
import { stageForTask } from './stages.mjs';

export const taskGroups = ['AUDIT', 'SEC', 'DB', 'API', 'PERF', 'ENUM', 'VAL', 'I18N', 'GEO', 'UI', 'PUBLIC',
    'AUTH', 'CANDIDATE', 'EMPLOYER', 'JOB', 'ATS', 'ADMIN', 'CHAT', 'NOTIFY', 'SEO', 'REL', 'MED', 'TEST', 'DOCS', 'CI'];
const statuses = new Set(['pending', 'auditing', 'in_progress', 'testing', 'fixing', 'verifying', 'completed', 'blocked', 'not_applicable']);
const terminal = new Set(['completed', 'not_applicable']);

export function parseTasks(json) {
    const tasks = JSON.parse(json).map(task => {
        const { id, title, priority, status, dependencies, files, acceptance, evidence, completed_at } = task;
        const stage = stageForTask(id);
        if (!/^[A-Z0-9]+-\d{3}$/u.test(id) || !stage || !/^P[0-3]$/u.test(priority) || !statuses.has(status)
            || !Array.isArray(dependencies) || !dependencies.every(value => typeof value === 'string')
            || ![title, files, acceptance, evidence].every(value => typeof value === 'string' && value.trim())) {
            throw new Error('Неполная запись ' + id);
        }
        if (completed_at !== null && (status !== 'completed' || !Number.isFinite(Date.parse(completed_at)))) {
            throw new Error('Дата приёмки не соответствует статусу задачи ' + id);
        }
        return { ...task, stage };
    });
    const byId = new Map(tasks.map(task => [task.id, task]));
    if (!tasks.length || tasks.length !== byId.size) throw new Error('В реестре отсутствуют задачи или есть повторяющиеся идентификаторы.');
    const visited = new Set();
    const visiting = new Set();
    function check(id) {
        if (visited.has(id)) return;
        if (visiting.has(id)) throw new Error('Циклическая зависимость в реестре ' + id);
        if (!byId.has(id)) throw new Error('Не найдена зависимость ' + id);
        visiting.add(id);
        byId.get(id).dependencies.forEach(check);
        visiting.delete(id);
        visited.add(id);
    }
    tasks.forEach(({ id }) => check(id));
    return tasks;
}

export function readTasks() {
    return parseTasks(readFileSync(new URL('./tasks.json', import.meta.url), 'utf8'));
}

export function nextTask(tasks) {
    const satisfied = new Set(tasks.filter(({ status }) => terminal.has(status)).map(({ id }) => id));
    return tasks.filter(task => !terminal.has(task.status) && task.status !== 'blocked' && task.dependencies.every(id => satisfied.has(id)))
        .toSorted((a, b) => a.priority.localeCompare(b.priority) || Number(a.status === 'pending') - Number(b.status === 'pending') || a.id.localeCompare(b.id))[0];
}
