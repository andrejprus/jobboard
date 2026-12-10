import { readFileSync } from 'node:fs';
import { stageForTask } from './stages.mjs';

export const taskGroups = ['AUDIT', 'SEC', 'DB', 'API', 'PERF', 'ENUM', 'VAL', 'I18N', 'GEO', 'UI', 'PUBLIC',
    'AUTH', 'CANDIDATE', 'EMPLOYER', 'JOB', 'ATS', 'ADMIN', 'CHAT', 'NOTIFY', 'SEO', 'TEST', 'DOCS', 'CI'];
const statuses = new Set(['pending', 'auditing', 'in_progress', 'testing', 'fixing', 'verifying', 'completed', 'blocked', 'not_applicable']);
const terminal = new Set(['completed', 'not_applicable']);

export function parseTasks(markdown) {
    const tasks = markdown.split(/\r?\n/u)
        .filter(line => /^\| [A-Z0-9]+-\d{3} \| /u.test(line))
        .map((line) => {
            const fields = line.trimEnd().slice(2, -2).split(' | ');
            const [id, title, priority, status, dependsOn, files, acceptance, evidence] = fields;
            const stage = stageForTask(id);
            if (fields.length !== 8 || !title || !stage || !/^P[0-3]$/u.test(priority) || !statuses.has(status) || !files || !acceptance || !evidence) {
                throw new Error('Неполная запись ' + id);
            }
            const completedAt = evidence.match(/<time datetime="([^"]+)">/u)?.[1] ?? null;
            if (completedAt !== null && (status !== 'completed' || !Number.isFinite(Date.parse(completedAt)))) {
                throw new Error('Дата приёмки не соответствует статусу задачи ' + id);
            }
            return { id, title: title.replace(/^<a id="[^"]+"><\/a>/u, ''), stage, priority, status,
                dependencies: dependsOn.split(', ').filter(value => value !== '—'), files, acceptance, evidence, completed_at: completedAt };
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
    return parseTasks(readFileSync(new URL('../../docs/execution/TASKS.md', import.meta.url), 'utf8'));
}

export function nextTask(tasks) {
    const satisfied = new Set(tasks.filter(({ status }) => terminal.has(status)).map(({ id }) => id));
    return tasks.filter(task => !terminal.has(task.status) && task.status !== 'blocked' && task.dependencies.every(id => satisfied.has(id)))
        .toSorted((a, b) => a.priority.localeCompare(b.priority) || Number(a.status === 'pending') - Number(b.status === 'pending') || a.id.localeCompare(b.id))[0];
}
