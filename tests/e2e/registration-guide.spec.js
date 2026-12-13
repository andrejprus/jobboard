import { readdirSync, readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, selectInterfaceLanguage } from './helpers';

const catalogs = new URL('../../resources/js/localization/locales/', import.meta.url);
const locales = readdirSync(catalogs).filter((file) => file.endsWith('.json')).map((file) => file.slice(0, -5));
const messages = (locale) => JSON.parse(readFileSync(new URL(`${locale}.json`, catalogs), 'utf8'));

async function expectPublicLinksInFooter(page) {
    const footer = page.getByRole('contentinfo');
    for (const path of ['/privacy', '/terms', '/contact']) {
        const toggle = footer.getByTestId('footer-group').nth(path === '/contact' ? 1 : 2);
        if (await toggle.isVisible() && await toggle.getAttribute('aria-expanded') === 'false') await toggle.click();
        await expect(page.locator(`a[href="${path}"]`)).toHaveCount(1);
        await expect(footer.locator(`a[href="${path}"]`)).toBeVisible();
    }
}

test('registration guide explains both roles and keeps the return address', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/register?redirect=/jobs/example');
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { name: 'What happens after you register?' })).toBeVisible();
    await expect(main.getByText('Save jobs and searches that interest you.')).toBeVisible();
    await expect(main.getByText('Invite colleagues and give them access based on their role.')).toBeVisible();
    await expectPublicLinksInFooter(page);

    const privacy = main.getByRole('button', { name: 'Who can see my profile and résumé?' });
    await privacy.focus();
    await page.keyboard.press('Enter');
    await expect(privacy).toHaveAttribute('aria-expanded', 'true');
    await expect(main.getByText(/Choose who can see your profile and résumés/)).toBeVisible();
    const results = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(results.violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);

    await main.getByRole('link', { name: 'Create a candidate account' }).click();
    await expect(page).toHaveURL(/\/register\/candidate\?redirect=/);
    expect(new URL(page.url()).searchParams.get('redirect')).toBe('/jobs/example');
    await expect(main.getByRole('group', { name: 'Account details' })).toBeVisible();
    await expectPublicLinksInFooter(page);
    const terms = main.locator('details');
    await terms.locator('summary').click();
    await expect(terms.locator('.rich-text')).toBeVisible();
    await expect(main.getByRole('checkbox', { name: /accept the Portal Fixture terms/i })).toBeEnabled();
    await main.getByRole('link', { name: 'Change account type' }).click();
    await main.getByRole('link', { name: 'Create an employer account' }).click();
    await expect(page).toHaveURL(/\/register\/employer\?redirect=/);
    expect(new URL(page.url()).searchParams.get('redirect')).toBe('/jobs/example');
    await expect(main.getByRole('group', { name: 'Company details' })).toBeVisible();
    await expectPublicLinksInFooter(page);

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/about');
    await expect(page.getByRole('banner').locator('a[href="/contact"]')).toBeVisible();
});

test('registration guide uses every installed interface language', async ({ page }) => {
    await page.goto('/register');
    const main = page.getByRole('main');
    const switcher = page.getByTestId('interface-language');
    const appName = await page.locator('meta[name="application-name"]').getAttribute('content');
    expect(appName).toBe('Portal Fixture');
    for (const locale of locales) {
        const copy = messages(locale);
        const t = (key) => copy[`auth.registration.${key}`].replaceAll('{appName}', () => appName);
        expect(t('intro')).toBeTruthy();
        await selectInterfaceLanguage(switcher, locale);
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
        for (const key of ['intro', 'candidateNeeds', 'employerNeeds', 'emailStep', 'workspaceStep']) {
            await expect(main.getByText(t(key), { exact: true })).toBeVisible();
        }
        const question = main.getByRole('button', { name: t('companyQuestion'), exact: true });
        await question.click();
        await expect(main.getByText(t('companyAnswer'), { exact: true })).toBeVisible();
        await question.click();
    }

    const copy = messages(locales.at(-1));
    await main.getByRole('link', { name: copy['auth.employerTitle'], exact: true }).click();
    await expect(main.getByRole('group', { name: copy['auth.registration.accountDetails'] })).toBeVisible();
    await expect(main.getByText(copy['auth.registration.companyHint'], { exact: true })).toBeVisible();
});
