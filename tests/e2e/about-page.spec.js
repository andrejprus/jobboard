import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { checkPublicLocales, horizontalOverflow, signIn } from './helpers';

test('about page explains both roles in each enabled language at 320px', { tag: '@public-locale-sweep' }, async ({ page }) => {
    await checkPublicLocales(page, '/about', 'navigation.public.about', async (page, catalog) => {
        const article = page.getByRole('article', { name: catalog['navigation.public.about'] });
        for (const key of ['intro', 'body', 'candidate', 'employer', 'decisionsTitle', 'decisions', 'supportTitle']) {
            await expect(article).toContainText(catalog['public.about.' + key]);
        }
        await expect(article.getByRole('link')).toHaveCount(6);
        for (const [label, url] of [
            ['navigation.public.jobs', '/jobs'], ['navigation.public.companies', '/companies'],
            ['home.candidateAction', '/register/candidate'], ['home.employerAction', '/register/employer'],
            ['navigation.public.privacy', '/privacy'], ['navigation.public.contact', '/contact'],
        ]) {
            await expect(article.getByRole('link', { name: catalog[label], exact: true })).toHaveAttribute('href', url);
        }
    });
});

test('about page provides accessible desktop actions leading to employer registration', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/about?lang=en');
    const article = page.getByRole('article', { name: 'About Us' });
    await expect(article.getByRole('heading', { level: 2 })).toHaveCount(4);
    expect(await horizontalOverflow(page)).toBe(0);
    const audit = await new AxeBuilder({ page }).include('.about-page')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    await article.getByRole('link', { name: 'Create an employer account' }).click();
    await expect(page).toHaveURL(/\/register\/employer/u);
});

for (const [account, path] of [['seeker', '/candidate/profile'], ['employer', '/employer']]) {
    test('about page links to the existing ' + account + ' workspace', async ({ page }) => {
        await signIn(page, account, '/about');
        const article = page.locator('.about-page');
        await expect(article.locator('a[href="' + path + '"]')).toBeVisible();
        await expect(article.locator('a[href^="/register/"]')).toHaveCount(0);
    });
}
