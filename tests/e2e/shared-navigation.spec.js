import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow, selectInterfaceLanguage } from './helpers';

test.use({ serviceWorkers: 'block' });

async function expectSharedNavigation(page) {
    const header = page.getByRole('banner');
    const footer = page.getByRole('contentinfo');
    await expect(header).toHaveCount(1);
    await expect(header.getByRole('link', { name: 'Portal Fixture', exact: true })).toHaveAttribute('href', '/');
    await expect(header.getByTestId('interface-language')).toBeVisible();
    await expect(page.getByRole('main')).toHaveCount(1);
    await expect(footer).toHaveCount(1);
    for (const name of ['Find work', 'Help', 'About Portal Fixture']) {
        await expect(footer.getByRole('heading', { name, exact: true })).toBeVisible();
    }
    await expect(footer.getByRole('link', { name: 'Pakeitimų istorija' })).toHaveAttribute('lang', 'lt');
}

test('public, identity, invitation and not-found pages use the same site navigation', async ({ page }) => {
    for (const path of ['/', '/jobs', '/changelog', '/login', '/register', '/register/candidate', '/register/employer',
        '/forgot-password', '/reset-password/' + 'a'.repeat(64), '/email/verified', '/company-invitation', '/not-a-real-page']) {
        await page.goto(path);
        await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toBeVisible();
        await expectSharedNavigation(page);
    }

    const invalidVerification = '/email/verify/1/' + 'a'.repeat(40);
    const response = await page.goto(invalidVerification);
    expect(response.status()).toBe(403);
    await expect(page.getByRole('main').getByRole('heading', { name: '403' })).toBeVisible();
    await expectSharedNavigation(page);
    expect(new URL(page.url()).pathname).toBe(invalidVerification);
    await page.getByRole('contentinfo').getByRole('link', { name: 'Pakeitimų istorija' }).click();
    await expect(page).toHaveURL(/\/changelog$/);

    const errorPage = await response.text();
    await page.route('**/account/security', (route) => route.fulfill({ status: 403, contentType: 'text/html', body: errorPage }));
    await page.goto('/account/security');
    await expect(page.getByRole('main').getByRole('heading', { name: '403' })).toBeVisible();
    await expectSharedNavigation(page);
    await expect(page).toHaveURL(/\/account\/security$/);
});

for (const [user, paths] of [
    ['seeker', ['/candidate', '/candidate/onboarding', '/account/security', '/email/verify']],
    ['employer', ['/employer', '/employer/onboarding', '/company-invitation']],
    ['admin', ['/admin', '/admin/settings']],
]) {
    test(`${user} navigation includes the shared header and footer on workspace and account pages`, async ({ page }) => {
        await signIn(page, user);
        for (const path of paths) {
            await page.goto(path);
            await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toBeVisible();
            await expectSharedNavigation(page);
        }
    });
}

test('the redesigned footer is accessible, changes language and reaches the changelog on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/company-invitation');
    await expectSharedNavigation(page);
    const footer = page.getByRole('contentinfo');
    const language = footer.getByTestId('footer-language');
    const header = page.getByRole('banner');
    await selectInterfaceLanguage(language, 'lt');
    await expect(header.getByTestId('interface-language')).toHaveAttribute('data-locale', 'lt');
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
    await expect(footer.getByRole('heading', { name: 'Darbo paieška' })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
    const audit = await new AxeBuilder({ page }).include('footer').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    const changes = footer.getByRole('link', { name: 'Pakeitimų istorija' });
    await changes.focus();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/changelog$/);
    await expect(changes).toHaveAttribute('aria-current', 'page');
});
