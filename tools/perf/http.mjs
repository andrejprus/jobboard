import { spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { performance } from 'node:perf_hooks';
import { setTimeout } from 'node:timers/promises';

const [portValue = '8214', parallelValue = '4'] = process.argv.slice(2);
const port = Number(portValue);
const parallel = Number(parallelValue);
if (!Number.isInteger(port) || port < 1024 || port > 65535 || !Number.isInteger(parallel) || parallel < 1 || parallel > 8) {
    throw new Error('Provide an unprivileged test port and concurrency from 1 to 8.');
}

const base = new URL('http://127.0.0.1:' + port);
const fixture = randomBytes(16).toString('hex');
const server = spawn(process.execPath, ['tools/testing/serve-app.mjs', String(port)], {
    env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4', JOBBOARD_HTTP_BENCH_ID: fixture },
    stdio: ['ignore', 'ignore', 'ignore'],
});
const exited = once(server, 'exit');
const paths = ['/api/v1/public/jobs', '/api/v1/public/jobs?search=Developer'];
const samples = [];
const requests = 96;

function percentiles(values) {
    values.sort((first, second) => first - second);
    return Object.fromEntries([50, 95, 99].map(value => [
        'p' + value, Number(values[Math.ceil(values.length * value / 100) - 1].toFixed(2)),
    ]));
}

try {
    for (let attempt = 0; ; attempt++) {
        const ready = await fetch(new URL('/up', base), { signal: AbortSignal.timeout(1000) })
            .then(response => response.ok && response.headers.get('X-JobBoard-Perf-Fixture') === fixture).catch(() => false);
        if (ready) break;
        if (server.exitCode !== null || attempt >= 120) throw new Error('Isolated fixture server failed to start.');
        await setTimeout(250);
    }

    const start = performance.now();
    let next = 0;
    async function consume() {
        while (next < requests) {
            const path = paths[next++ % paths.length];
            const requestStart = performance.now();
            const response = await fetch(new URL(path, base), { signal: AbortSignal.timeout(15000) });
            const bytes = (await response.arrayBuffer()).byteLength;
            samples.push({ path, status: response.status, bytes, ms: performance.now() - requestStart });
        }
    }

    await Promise.all(Array.from({ length: parallel }, consume));
    const elapsed = performance.now() - start;
    const mismatches = samples.filter(sample => sample.status !== 200);
    console.log(JSON.stringify({
        requests, parallel, workers_requested: 4, elapsed_ms: Number(elapsed.toFixed(2)),
        requests_per_second: Number((requests * 1000 / elapsed).toFixed(2)),
        latency_ms: percentiles(samples.map(sample => sample.ms)),
        body_bytes: samples.reduce((sum, sample) => sum + sample.bytes, 0),
        paths: Object.fromEntries(paths.map(path => [path, percentiles(samples.filter(sample => sample.path === path).map(sample => sample.ms))])),
        status_errors: mismatches.map(({ path, status }) => ({ path, status })),
    }, null, 2));
    if (mismatches.length !== 0) process.exitCode = 1;
} finally {
    server.kill('SIGTERM');
    await exited;
}
