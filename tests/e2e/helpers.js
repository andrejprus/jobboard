import { expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';

// Measure the rendered palette after the page and its loaded sections finish fading.
export async function expectPageReadyForContrast(page) {
    const main = page.locator('#app[data-v-app] main#main');
    await expect(main).toBeVisible();
    await expect(main.locator('[data-ui-loading]:visible, [aria-busy="true"]:visible')).toHaveCount(0);
    await expect(main).toHaveCSS('opacity', '1');
    await expect.poll(() => main.evaluate(element => element.getAnimations({ subtree: true })
        .filter(animation => /^(ui-page-|ui-content-|ui-panel-)/.test(animation.animationName))
        .map(animation => animation.animationName))).toEqual([]);
}

export const fixturePng = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII=',
    'base64',
);

// Measure the settled colours, not a partially transparent frame of the arrival animation.
export async function waitForContentArrival(page) {
    await page.evaluate(async () => {
        await new Promise(resolve => requestAnimationFrame(resolve));
        const active = document.getAnimations().filter(animation =>
            /^ui-(page|content|panel)-arrival/.test(animation.animationName ?? ''));
        await Promise.allSettled(active.map(animation => animation.finished));
    });
}

export function horizontalOverflow(page) {
    return page.evaluate(() => {
        const { scrollWidth, clientWidth } = document.documentElement;
        return Math.max(0, scrollWidth - clientWidth);
    });
}

export function flagAssetPattern(code) {
    return new RegExp(`/build/assets/flags/[a-f0-9]{12}/${RegExp.escape(code)}\\.svg$`, 'u');
}

export async function openInterfaceLanguages(trigger) {
    if (await trigger.getAttribute('aria-expanded') !== 'true') await trigger.click();
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await expect(trigger).toHaveAttribute('aria-controls', /\S+/);
    const menuId = await trigger.getAttribute('aria-controls');
    return trigger.page().locator(`[id="${menuId}"]`).and(trigger.page().getByRole('menu'));
}

export async function selectInterfaceLanguage(trigger, locale) {
    const menu = await openInterfaceLanguages(trigger);
    await menu.getByRole('menuitemradio').filter({ has: trigger.page().locator(`[lang="${locale}"]`) }).click();
}

export async function checkPublicLocales(page, path, titleKey, checkPage, { localeInUrl = false } = {}) {
    const response = await page.request.get('/api/v1/public/languages');
    expect(response.ok()).toBe(true);
    const { data: languages } = await response.json();
    expect(languages.length).toBeGreaterThanOrEqual(12);
    await page.setViewportSize({ width: 320, height: 900 });
    const url = new URL(path, response.url());
    const switcher = page.getByRole('banner').getByTestId('interface-language');
    if (!localeInUrl) expect((await page.goto(url.href)).status()).toBe(200);
    for (const { code } of languages) {
        const templates = JSON.parse(await readFile(new URL(`../../resources/js/localization/locales/${code}.json`, import.meta.url), 'utf8'));
        if (localeInUrl) {
            url.searchParams.set('lang', code);
            const document = await page.goto(url.href);
            expect(document.status()).toBe(200);
            expect(document.headers()['content-language']).toBe(code);
        } else {
            await selectInterfaceLanguage(switcher, code);
        }
        await expect(page.locator('html')).toHaveAttribute('lang', code);
        const name = await page.locator('meta[name="application-name"]').getAttribute('content');
        const catalog = Object.fromEntries(Object.entries(templates).map(([key, text]) => [key, text.replaceAll('{appName}', () => name)]));
        await expect(page.getByRole('heading', { level: 1, name: catalog[titleKey], exact: true })).toBeVisible();
        await checkPage(page, catalog);
        expect(await horizontalOverflow(page)).toBe(0);
    }
}

export async function signIn(page, account, destination) {
    await page.goto('/login' + (destination ? `?redirect=${encodeURIComponent(destination)}` : ''));
    await page.getByLabel('Email address').fill(`${account}@example.com`);
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

export async function currentAccount(page) {
    const response = await page.request.get('/api/user', { headers: sessionHeaders(page) });
    expect(response.ok()).toBe(true);
    return response.json();
}

export function sessionHeaders(page) {
    return { Accept: 'application/json', Origin: new URL(page.url()).origin };
}

export async function chooseCountry(page, field, name) {
    await page.getByRole('combobox', { name: field, exact: true }).fill(name);
    await page.getByRole('listbox', { name: field, exact: true }).getByRole('option', { name }).click();
}

export async function registerCandidate(page, email) {
    await page.goto('/register/candidate');
    await page.getByLabel('First name').fill('Aistė');
    await page.getByLabel('Last name').fill('Jonaitė');
    await page.getByRole('textbox', { name: 'Email address', exact: true }).fill(email);
    await chooseCountry(page, 'Your country', 'Lithuania');
    await page.getByLabel('Preferred language').selectOption('en');
    await page.locator('#password').fill('Candidate browser verification fixture');
    await page.locator('#password_confirmation').fill('Candidate browser verification fixture');
    await page.getByRole('checkbox', { name: /accept the Portal Fixture terms/i }).check();
    const registration = page.waitForResponse((response) =>
        response.request().method() === 'POST' && new URL(response.url()).pathname === '/api/v1/auth/register/candidate');
    await page.getByRole('button', { name: /create account/i }).click();
    expect((await registration).status()).toBe(201);
    await expect(page).toHaveURL(/\/email\/verify/);
}

export function pdfDocument() {
    const stream = 'BT /F1 14 Tf 50 700 Td (Fixture candidate resume) Tj ET';
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        `<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`,
    ];
    let text = '%PDF-1.4\n';
    const offsets = [0];
    for (const [index, document] of objects.entries()) {
        offsets.push(text.length);
        text += `${index + 1} 0 obj\n${document}\nendobj\n`;
    }
    const table = text.length;
    text += `xref\n0 ${offsets.length}\n0000000000 65535 f \n`;
    for (const offset of offsets.slice(1)) text += `${String(offset).padStart(10, '0')} 00000 n \n`;
    return Buffer.from(text + `trailer\n<< /Size ${offsets.length} /Root 1 0 R >>\nstartxref\n${table}\n%%EOF\n`);
}
