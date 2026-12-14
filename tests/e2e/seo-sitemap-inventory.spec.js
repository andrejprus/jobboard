import { expect, test } from '@playwright/test';
import { pageAddress } from './page-address';

test('public sitemap URLs return canonical HTML and public directories work without JavaScript', async ({ browser, baseURL, request }) => {
    test.setTimeout(180_000);
    const sitemapResponse = await request.get('/sitemap.xml');
    expect(sitemapResponse.ok()).toBe(true);
    const maps = locations(await sitemapResponse.text());
    const urls = [];
    for (const map of maps) {
        expect(new URL(map).origin).toBe(baseURL);
        const response = await request.get(map);
        expect(response.status(), map).toBe(200);
        urls.push(...locations(await response.text()));
    }
    expect(new Set(urls).size).toBe(urls.length);
    expect(urls.length).toBeGreaterThan(20);

    const fixturePaths = ['/about', '/contact', '/faq', '/', '/jobs', '/companies', '/job-categories', '/job-locations'];
    const scopes = new Set(fixturePaths);
    const context = await browser.newContext({ baseURL, javaScriptEnabled: false });
    const tab = await context.newPage();
    try {
        for (const url of urls) {
            const parsed = pageAddress(url);
            expect(parsed.origin).toBe(baseURL);
            const response = await request.get(url, { maxRedirects: 0, headers: { 'User-Agent': 'Googlebot' } });
            expect(response.status(), url).toBe(200);
            expect(response.headers()['x-robots-tag'] ?? '').not.toContain('noindex');
            const html = await response.text();
            expect(html.match(/<link rel="canonical"/gu)?.length, url).toBe(1);
            expect(html).toContain(`href="${url.replaceAll('&', '&amp;')}"`);
            expect(html).toContain('id="public-page-content"');
            const scope = fixturePaths.find((path) => path === parsed.pathname);
            if (scope && parsed.searchParams.get('lang') === 'en' && scopes.delete(scope)) {
                expect((await tab.goto(url)).status()).toBe(200);
                await expect(tab.locator('#public-page-content h1')).toBeVisible();
                await expect(tab.locator('#public-page-content a').first()).toBeVisible();
            }
        }
        expect([...scopes]).toEqual([]);
        const social = await request.get('/pwa/jobboard-share.png');
        expect(social.status()).toBe(200);
        expect(social.headers()['content-type']).toContain('image/png');
        console.log(JSON.stringify({ kind: 'seo-sitemap-inventory', sitemap_files: maps.length, public_urls: urls.length, no_js_page_types: fixturePaths.length }));
    } finally {
        await context.close();
    }
});

function locations(xml) {
    return [...xml.matchAll(/<loc>(.*?)<\/loc>/gu)].map(([, location]) => location.replaceAll('&amp;', '&'));
}
