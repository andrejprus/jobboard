import { expect, test } from '@playwright/test';
import { createServer, request } from 'node:http';
import { once } from 'node:events';
import { sessionHeaders, signIn } from './helpers';

const network = test.extend({
    connection: async ({ baseURL }, use) => {
        const upstream = new URL(baseURL);
        let connected = true;
        const proxy = createServer((incoming, outgoing) => {
            if (!connected) {
                outgoing.destroy();
                return;
            }
            const forward = request({
                hostname: upstream.hostname, port: upstream.port, path: incoming.url,
                method: incoming.method, headers: incoming.headers,
            }, (response) => {
                outgoing.writeHead(response.statusCode, response.headers);
                response.pipe(outgoing);
            });
            forward.on('error', () => outgoing.destroy());
            incoming.pipe(forward);
        });
        proxy.listen(0, '127.0.0.1');
        await once(proxy, 'listening');
        try {
            await use({
                origin: `http://127.0.0.1:${proxy.address().port}`,
                setOnline: (value) => { connected = value; },
            });
        } finally {
            proxy.closeAllConnections();
            await new Promise((resolve) => proxy.close(resolve));
        }
    },
});

network('registers an installable app whose offline cache contains only the public snapshot and fallback', async ({ connection, context, page, browserName }) => {
    const url = (path) => new URL(path, connection.origin).href;
    // A user opened the public snapshot with the previous service worker.
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.goto(url('/pwa/jobs'));
    await expect(page.locator('meta[name="color-scheme"]')).toHaveAttribute('content', 'only light');
    await expect(page.locator('html')).toHaveCSS('color-scheme', 'light only');
    await page.evaluate(async () => {
        const cache = await caches.open('jobboard-pwa-v3');
        await cache.put('/pwa/jobs', await fetch('/pwa/jobs'));
    });
    expect((await page.goto(url('/jobs'))).ok()).toBe(true);
    await expect(page.locator('link[rel=manifest]')).toHaveAttribute('href', '/manifest.webmanifest');
    await expect(page.locator('link[rel=apple-touch-icon]')).toHaveAttribute('href', '/pwa/apple-touch-icon.png');
    const manifestResponse = await page.request.get(url('/manifest.webmanifest'));
    expect(manifestResponse.headers()['content-type']).toContain('application/manifest+json');
    const manifest = await manifestResponse.json();
    expect(manifest).toMatchObject({ name: await page.locator('meta[name=application-name]').getAttribute('content'), start_url: '/', display: 'standalone' });
    expect(manifest.icons).toEqual(expect.arrayContaining([
        expect.objectContaining({ sizes: '192x192', purpose: 'any' }),
        expect.objectContaining({ sizes: '512x512', purpose: 'any' }),
        expect.objectContaining({ sizes: '512x512', purpose: 'maskable' }),
    ]));

    await expect.poll(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller))).toBe(true);
    expect(await page.evaluate(async () =>
        (await caches.match('/pwa/jobs', { cacheName: 'jobboard-pwa-v6' }))?.headers.get('X-JobBoard-Pwa'),
    )).toBe('jobs-v1');
    if (browserName === 'chromium') {
        const devTools = await context.newCDPSession(page);
        await expect.poll(async () => (await devTools.send('Page.getInstallabilityErrors')).installabilityErrors).toEqual([]);
        await devTools.detach();
    }

    await page.getByRole('link', { name: 'Offline vacancies', exact: true }).click();
    await expect(page).toHaveURL(url('/pwa/jobs'));
    await expect(page.getByRole('heading', { name: 'Snapshot of published vacancies' })).toBeVisible();
    await expect(page.locator('[data-pwa-snapshot-time]')).toBeVisible();
    await expect.poll(() => page.evaluate(async () => {
        const key = (await caches.keys()).find((name) => name.startsWith('jobboard-pwa-'));
        return (await (await caches.open(key)).keys()).map((entry) => new URL(entry.url).pathname).sort();
    })).toEqual(['/pwa/fonts/MedeoMono.woff2', '/pwa/fonts/MedeoSans-Italic.woff2', '/pwa/fonts/MedeoSans.woff2', '/pwa/jobs', '/pwa/medeo.css', '/pwa/offline', '/pwa/offline.css', '/pwa/offline.js', '/pwa/wayfinder.svg']);

    connection.setOnline(false);
    await page.goto(url('/jobs'));
    await expect(page.getByRole('heading', { name: 'Snapshot of published vacancies' })).toBeVisible();
    await expect(page.getByText('This list may be out of date.', { exact: false })).toBeVisible();
    await page.goto(url('/employer'));
    await expect(page.getByRole('heading', { name: 'You’re offline' })).toBeVisible();
    const authenticatedApi = await page.evaluate(async () => {
        try {
            await fetch('/api/user');
            return 'received a response';
        } catch {
            return 'network unavailable';
        }
    });
    expect(authenticatedApi).toBe('network unavailable');

    await page.evaluate(async () => {
        const key = (await caches.keys()).find((name) => name.startsWith('jobboard-pwa-'));
        const cache = await caches.open(key);
        const previous = await cache.match('/pwa/jobs');
        const headers = new Headers(previous.headers);
        headers.set('X-JobBoard-Snapshot-Expiry', new Date(0).toISOString());
        await cache.put('/pwa/jobs', new Response(await previous.text(), { headers }));
    });
    await page.goto(url('/jobs'));
    await expect(page.getByRole('heading', { name: 'You’re offline' })).toBeVisible();
    connection.setOnline(true);
    await page.getByRole('button', { name: 'Retry' }).click();
    await expect(page.getByRole('link', { name: 'Offline vacancies', exact: true })).toBeVisible();
});

test('sign-out removes the local account offline and waits for an actual server acknowledgment', async ({ context, page }) => {
    await signIn(page, 'employer', '/jobs');
    const accountMenu = page.getByTestId('public-account-toggle');
    const connection = page.getByTestId('connection-status');
    const session = () => page.request.get('/api/user', { headers: sessionHeaders(page) });
    expect((await session()).status()).toBe(200);
    const otherPage = await context.newPage();
    await otherPage.goto('/jobs');
    const otherAccountMenu = otherPage.getByTestId('public-account-toggle');
    await expect(otherAccountMenu).toBeVisible();
    expect(await page.evaluate(async () => (await fetch('/api/user', { headers: { Accept: 'application/json' } })).status)).toBe(200);
    await context.setOffline(true);
    await expect(connection).toContainText('You’re offline');
    await accountMenu.click();
    await page.getByRole('menuitem', { name: 'Log out' }).click();
    await expect(accountMenu).toHaveCount(0);
    await expect(otherAccountMenu).toHaveCount(0);
    await expect(connection).toContainText('Sign-out is awaiting server confirmation');
    await expect(connection.getByRole('button', { name: 'Finish signing out' })).toBeDisabled();

    await context.setOffline(false);
    expect((await session()).status()).toBe(200);
    await page.reload();
    await expect(connection).toContainText('Sign-out is awaiting server confirmation');
    await expect(accountMenu).toHaveCount(0);
    const signOut = page.waitForResponse((response) => response.request().method() === 'POST' && new URL(response.url()).pathname === '/api/v1/auth/logout');
    await connection.getByRole('button', { name: 'Finish signing out' }).click();
    expect((await signOut).ok()).toBe(true);
    await expect(connection).toHaveCount(0);
    expect((await session()).status()).toBe(401);
});
