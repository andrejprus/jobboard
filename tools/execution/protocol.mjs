import { existsSync, mkdirSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { randomUUID } from 'node:crypto';
import { join, resolve } from 'node:path';
import { parseArgs } from 'node:util';
import { gates, php, project, runQuality, writeResult } from './quality.mjs';
import { stages } from './stages.mjs';
import { nextTask, readTasks } from './tasks.mjs';

const resultsPath = join(project, 'test-results/execution');
const [operation, ...args] = process.argv.slice(2);
const taskInfo = (task) => ({ ...task, checks: task.stage === 'final' ? 'full' : stages[task.stage] });
const benchmarkRoutes = new Map([
    ['audience.public.jobs.index', 'jobs.index'],
    ['audience.public.jobs.show', 'jobs.show'],
    ['audience.public.companies.index', 'companies.index'],
    ['audience.public.companies.show', 'companies.show'],
    ['audience.employer.notifications', 'employer.notifications.unfiltered,employer.notifications.unread'],
    ['audience.employer.notifications.read-all', 'employer.notifications.read-all'],
]);

const platformTasks = [
    'DB-004', 'DB-005', 'ADMIN-002', 'ADMIN-003', 'ADMIN-004', 'VAL-002', 'VAL-003', 'VAL-004',
    'UI-005', 'UI-006', 'UI-007', 'UI-009', 'UI-010', 'UI-011', 'I18N-002', 'TEST-003',
];

function platformAcceptance(tasks) {
    const open = platformTasks.flatMap((id) => {
        const status = tasks.find((task) => task.id === id)?.status ?? 'missing';
        return status === 'completed' ? [] : [{ id, status }];
    });
    console.log(JSON.stringify({ open }));
    return open.length ? 1 : 0;
}

function runPlatformAudit() {
    const preferred = ['architecture', 'seeders', 'platform-quality', 'menus', 'pages', 'forms', 'fields', 'design-system', 'translations', 'documentation'];
    if (args.includes('--full')) preferred.push('database', 'api', 'enums', 'security', 'design');
    if (args.includes('--strict') || args.includes('--ci')) preferred.push('platform-acceptance');
    const catalog = { ...gates, 'platform-acceptance': [[process.execPath, 'tools/execution/protocol.mjs', 'platform-acceptance']] };
    return runQuality(args, { catalog, preferred, context: { stage: 'platform' } });
}

function runBenchmark() {
    const { values } = parseArgs({ args, options: {
        route: { type: 'string' }, iterations: { type: 'string', default: '100' }, 'job-scale': { type: 'string', default: '1' },
        'dry-run': { type: 'boolean' }, ci: { type: 'boolean' },
    } });
    const profile = benchmarkRoutes.get(values.route);
    if (!profile || !/^[1-9][0-9]{0,2}$/u.test(values.iterations) || Number(values.iterations) > 200) {
        throw new TypeError('Укажите поддерживаемый маршрут и число итераций от 1 до 200. Маршруты: ' + [...benchmarkRoutes.keys()].join(', '));
    }
    if (!['1', '2'].includes(values['job-scale'])) throw new TypeError('Допустимые масштабы набора вакансий: 1 и 2.');
    const name = 'api-benchmark';
    const destination = join('test-results/execution', 'benchmark-' + randomUUID(), 'measurement.json');
    const catalog = { [name]: [[php, 'tools/perf/measure.php', '--label=api-benchmark', '--strict', '--api=v1', '--endpoint=' + profile,
        '--runs=' + values.iterations, '--job-scale=' + values['job-scale'], '--out=' + destination]] };
    const flags = [values['dry-run'] ? '--dry-run' : null, values.ci ? '--ci' : null].filter(Boolean);
    return runQuality(flags, { catalog, preferred: [name], context: { route: values.route, job_scale: Number(values['job-scale']), measurement: destination } });
}

function summary(tasks) {
    const counts = {};
    for (const { status } of tasks) counts[status] = (counts[status] ?? 0) + 1;
    return { total: tasks.length, counts, next: nextTask(tasks)?.id ?? null };
}

function recordedRuns() {
    if (!existsSync(resultsPath)) return [];
    return readdirSync(resultsPath, { withFileTypes: true }).filter(entry => entry.isDirectory())
        .map(entry => join(resultsPath, entry.name))
        .flatMap((directory) => {
            const completed = join(directory, 'result.json');
            const pending = join(directory, 'result-start.json');
            const path = existsSync(completed) ? completed : pending;
            if (!existsSync(path)) return [];

            const report = JSON.parse(readFileSync(path, 'utf8'));
            const checkpoints = () => readdirSync(directory)
                .filter(name => /^result-[a-z][a-z-]+\.json$/u.test(name) && name !== 'result-start.json')
                .map(name => JSON.parse(readFileSync(join(directory, name), 'utf8')));
            return [{ path, profile: report.profile, context: report.context, exitCode: report.exitCode ?? null, updatedAt: statSync(path).mtime.toISOString(),
                startedAt: report.startedAt ?? null, finishedAt: report.finishedAt ?? null,
                gates: (report.gates ?? checkpoints()).map(({ name, status }) => ({ name, status })) }];
        }).toSorted((left, right) => right.updatedAt.localeCompare(left.updatedAt) || right.path.localeCompare(left.path));
}

function taskReport(task, reports) {
    const attempts = reports.filter(run => run.context?.task === task.id);
    const mentionedFiles = [...task.files.matchAll(/`([^`]+)`/gu)].map(([, file]) => file);
    return {
        ...taskInfo(task),
        affected_files: mentionedFiles.length ? mentionedFiles : [task.files],
        acceptance_criteria: task.acceptance,
        started_at: attempts.map(({ startedAt }) => startedAt).filter(Boolean).toSorted()[0] ?? null,
        blocker: task.status === 'blocked' ? task.evidence : null,
        attempts,
    };
}

function runStage(tasks) {
    const { values } = parseArgs({ args, options: {
        stage: { type: 'string' }, task: { type: 'string' }, quick: { type: 'boolean' }, full: { type: 'boolean' },
        'dry-run': { type: 'boolean' }, 'stop-on-failure': { type: 'boolean' }, 'continue-on-failure': { type: 'boolean' },
        report: { type: 'string' }, ci: { type: 'boolean' },
    } });
    if (values.stage && values.task) throw new TypeError('Укажите этап или задачу.');
    const task = values.task ? tasks.find(({ id }) => id === values.task) : undefined;
    if (values.task && !task) throw new TypeError('Идентификатор задачи отсутствует в реестре.');
    const name = values.stage ?? task?.stage ?? (operation === 'verify' ? 'documentation' : undefined);
    if (!name || (!Object.hasOwn(stages, name) && name !== 'documentation')) throw new TypeError('Неизвестный этап. Используйте jobboard:execution:plan.');
    const flags = Object.entries(values).filter(([key, value]) => value && !['stage', 'task'].includes(key))
        .map(([key, value]) => '--' + key + (typeof value === 'string' ? '=' + value : ''));
    const context = { stage: name, task: task?.id ?? null, acceptance: task?.acceptance ?? null };
    if (name === 'final') return runQuality(flags, { context });
    const catalog = name === 'documentation' ? gates : { [name]: stages[name][values.quick ? 'quick' : 'full'] };
    return runQuality(flags, { catalog, preferred: [name], context });
}

function command() {
    if (operation === 'benchmark') return runBenchmark();
    if (operation === 'platform-audit') return runPlatformAudit();
    const tasks = readTasks();
    if (operation === 'platform-acceptance') return platformAcceptance(tasks);
    if (['run', 'verify'].includes(operation)) return runStage(tasks);
    const { values } = parseArgs({ args, options: operation === 'report' ? { report: { type: 'string' } } : {} });
    let result;
    switch (operation) {
        case 'init':
            mkdirSync(resultsPath, { recursive: true });
            result = { ...summary(tasks), registry: 'tools/execution/tasks.json', results: resultsPath };
            break;
        case 'status': result = summary(tasks); break;
        case 'resume': {
            const reports = recordedRuns();
            const task = nextTask(tasks);
            result = { ...summary(tasks), task: task ? taskReport(task, reports) : null, recentChecks: reports.slice(0, 10) };
            break;
        }
        case 'next': result = nextTask(tasks) ?? null; break;
        case 'plan': result = { tasks: tasks.map(taskInfo), stages: Object.keys(stages) }; break;
        case 'report': {
            const reports = recordedRuns();
            result = { ...summary(tasks), tasks: tasks.map(task => taskReport(task, reports)), recentChecks: reports.slice(0, 10) };
            if (values.report) {
                const target = resolve(project, values.report);
                if (!target.endsWith('.json') || existsSync(target)) throw new TypeError('Отчёт требует нового пути с расширением .json.');
                writeResult(target, result);
            }
            break;
        }
        default: throw new TypeError('Неизвестная операция реестра.');
    }
    writeFileSync(1, JSON.stringify(result, null, 2) + '\n');
    return 0;
}

try { process.exitCode = command(); }
catch (issue) { console.error(issue.message); process.exitCode = issue instanceof TypeError || issue instanceof RangeError ? 2 : 1; }
