import { expect, test } from '@playwright/test';
import { createServer, request } from 'node:http';
import { once } from 'node:events';
import { sessionHeaders, signIn } from './helpers';

const network = test.extend({
    connection: async ({ baseURL }, use) => {
        const upstream = new URL(baseURL);
        let connected = true;
        let legacy = true;
        const proxy = createServer((incoming, outgoing) => {
            if (!connected) {
                outgoing.destroy();
                return;
            }
            if (legacy && incoming.url === '/service-worker.js') {
                outgoing.writeHead(200, { 'Content-Type': 'text/javascript', 'Cache-Control': 'no-store' });
                outgoing.end("self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));");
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
                switchToCurrentRelease: () => { legacy = false; },
                setOnline: (value) => { connected = value; },
            });
        } finally {
            proxy.closeAllConnections();
            await new Promise((resolve) => proxy.close(resolve));
        }
    },
});

network('retires old workers and only their caches, with no replacement page when disconnected', async ({ connection, page }) => {
    const url = path => new URL(path, connection.origin).href;
    await page.goto(url('/jobs'));
    await expect(page.locator('footer')).toBeVisible();
    await expect(page.locator('meta[name="pwa-connection-url"], a[href^="/pwa/"]')).toHaveCount(0);
    expect(await page.evaluate(async () => (await navigator.serviceWorker.getRegistrations()).length)).toBe(0);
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

    await page.evaluate(async () => {
        for (const name of ['jobboard-pwa-v3', 'jobboard-pwa-v6', 'unrelated']) {
            const cache = await caches.open(name);
            await cache.put('/pwa/jobs', new Response('previous listing'));
        }
        await navigator.serviceWorker.register('/service-worker.js');
        await navigator.serviceWorker.ready;
    });
    await expect.poll(() => page.evaluate(() => Boolean(navigator.serviceWorker.controller))).toBe(true);
    connection.switchToCurrentRelease();
    await page.reload();
    await expect.poll(() => page.evaluate(async () => (await navigator.serviceWorker.getRegistrations()).length)).toBe(0);
    await expect.poll(() => page.evaluate(() => caches.keys())).toEqual(['unrelated']);
    await page.goto(url('/companies'));
    expect(await page.evaluate(() => navigator.serviceWorker.controller)).toBeNull();
    await expect(page.getByTestId('company-directory-card').first()).toBeVisible();
    for (const path of ['/pwa/jobs', '/pwa/offline', '/pwa/offline.js', '/pwa/offline.css']) {
        expect((await page.request.get(url(path))).status()).toBe(404);
    }
    const disconnectedTab = await page.context().newPage();
    connection.setOnline(false);
    await expect(disconnectedTab.goto(url('/jobs'))).rejects.toThrow();
    await disconnectedTab.close();
    connection.setOnline(true);
    expect((await page.goto(url('/jobs'))).ok()).toBe(true);
    await expect(page.locator('footer')).toBeVisible();
    expect(await page.evaluate(async () => (await navigator.serviceWorker.getRegistrations()).length)).toBe(0);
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
    await expect(connection).toHaveCount(0);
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
