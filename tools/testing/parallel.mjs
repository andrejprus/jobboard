import { execFile } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { availableParallelism } from 'node:os';
import { pathToFileURL } from 'node:url';
import { parseArgs, promisify } from 'node:util';

const invoke = promisify(execFile);
const cwd = new URL('../../', import.meta.url);

function timings() {
    try {
        return JSON.parse(readFileSync(new URL('.phpunit.result.cache', cwd), 'utf8')).times ?? {};
    } catch (error) {
        if (error.code !== 'ENOENT' && !(error instanceof SyntaxError)) throw error;
        return {};
    }
}

// PHPUnit owns discovery, including data providers. Previous times only determine distribution.
export function distribute(output, jobs, times = {}) {
    if (!Number.isSafeInteger(jobs) || jobs < 1) throw new Error('Укажите положительное целое число процессов.');
    const classes = new Map();
    const lines = output.trimEnd().split(/\r?\n/u);
    const start = lines.indexOf('Available tests:');
    if (start < 0 || !lines[start + 1]) throw new Error('Не получен список тестов PHPUnit.');
    for (const line of lines.slice(start + 1)) {
        const name = /^ - ([A-Za-z_][A-Za-z0-9_\\]*)::.+$/u.exec(line)?.[1];
        if (!name) throw new Error('Не удалось однозначно определить класс каждого теста.');
        const group = classes.get(name) ?? { name, tests: [], cost: 0 };
        group.tests.push(line);
        const duration = times[line.slice(3)];
        group.cost += Number.isFinite(duration) && duration > 0 ? duration : 0.1;
        classes.set(name, group);
    }
    const workers = Array.from({ length: Math.min(classes.size, jobs) }, () => ({ names: [], tests: [], cost: 0 }));
    for (const item of [...classes.values()].sort((a, b) => b.cost - a.cost)) {
        const worker = workers.reduce((a, b) => a.cost <= b.cost ? a : b);
        worker.names.push(item.name);
        worker.tests.push(...item.tests);
        worker.cost += item.cost;
    }
    return workers.map(worker => ({ ...worker, tests: worker.tests.sort(), count: worker.tests.length }));
}

async function launch(...args) {
    return invoke(process.execPath, ['tools/testing/testing.mjs', 'test', '--compact', '--no-ansi', '--do-not-cache-result', ...args], {
        cwd, maxBuffer: 32 * 1024 * 1024,
    });
}

export async function runSuite(jobs, run = launch, log = console.log, times = timings()) {
    const { stdout } = await run('--list-tests');
    const workers = distribute(stdout, jobs, times);
    log('Тестов в плане ' + workers.reduce((total, worker) => total + worker.count, 0) + ', процессов ' + workers.length);
    const results = await Promise.all(workers.map(async ({ names, count, tests }, index) => {
        const label = 'Группа ' + (index + 1) + ', тестов ' + count;
        const filter = '--filter=/^(?:' + names.join('|').replaceAll('\\', '\\\\') + ')::/';
        const started = Date.now();
        try {
            const selection = await run('--list-tests', filter);
            const [selected] = distribute(selection.stdout, 1);
            if (selected.count !== count || selected.tests.some((name, position) => name !== tests[position])) {
                throw new Error('Список тестов процесса не совпал с планом.');
            }
            log(label + ' · запущено');
            const result = await run('--fail-on-empty-test-suite', filter);
            log(result.stdout.trimEnd());
            if (result.stderr) log(result.stderr.trimEnd());
            const summary = result.stdout.split('\n').find(line => line.startsWith('{"tool":"phpunit"'));
            if (summary && JSON.parse(summary).tests !== count) throw new Error('Количество тестов не совпало с планом.');
            log(label + ' · выполнено за ' + (Date.now() - started) + ' мс');
            return true;
        } catch (error) {
            log(label + ' · ошибка');
            if (error.stdout) log(error.stdout.trimEnd());
            if (error.stderr) log(error.stderr.trimEnd());
            if (!error.stdout && !error.stderr) log(error.code ?? error.message);
            return false;
        }
    }));
    return results.every(Boolean) ? 0 : 1;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    try {
        const { values } = parseArgs({ options: { jobs: { type: 'string' } } });
        const jobs = values.jobs === undefined ? Math.min(4, availableParallelism()) : Number(values.jobs);
        if (!Number.isSafeInteger(jobs) || jobs < 1 || jobs > availableParallelism()) throw new RangeError();
        process.exitCode = await runSuite(jobs);
    } catch (error) {
        console.error(error instanceof RangeError
            ? 'Укажите число процессов от 1 до ' + availableParallelism() + ' через --jobs.'
            : 'Проверьте параметры и список тестов через node tools/testing/testing.mjs test --list-tests.');
        process.exitCode = 2;
    }
}
