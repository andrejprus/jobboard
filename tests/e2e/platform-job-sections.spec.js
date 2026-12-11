import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

test('administrator publishes section order and visibility on the public vacancy page', async ({ browser, page, baseURL }, testInfo) => {
    const updatePath = '/api/v1/admin/page-sections/job-details';
    const publicPath = '/api/v1/config/pages/job-details';
    const saved = () => page.waitForResponse((response) =>
        new URL(response.url()).pathname === updatePath && response.request().method() === 'PATCH');
    const applicant = await browser.newPage({ baseURL, viewport: { width: 320, height: 900 } });
    const otherEditor = await browser.newPage({ baseURL });

    try {
        await page.setViewportSize({ width: 320, height: 900 });
        await signIn(page, 'admin', '/admin/page-sections');
        await signIn(otherEditor, 'admin', '/admin/page-sections');
        const editor = page.getByRole('region', { name: 'Optional sections' });
        const benefits = editor.getByRole('checkbox', { name: 'Benefits', exact: true });
        const move = editor.getByRole('button', { name: 'Move Required qualifications up', exact: true });
        await expect(benefits).toBeChecked();
        await move.focus();
        await page.keyboard.press('Enter');
        await expect(move).toBeFocused();
        await expect(editor.locator('[data-section-key]').first()).toHaveAttribute('data-section-key', 'requirements');
        await benefits.uncheck();
        expect(await horizontalOverflow(page)).toBe(0);
        const accessibility = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
        expect(accessibility.violations).toEqual([]);

        const response = saved();
        await editor.getByRole('button', { name: 'Save settings', exact: true }).click();
        expect((await response).ok()).toBe(true);
        await expect(page.getByRole('status').filter({ hasText: 'Vacancy page sections published.' })).toBeVisible();
        await page.reload();
        await expect(benefits).not.toBeChecked();
        await expect(editor.locator('[data-section-key]').first()).toHaveAttribute('data-section-key', 'requirements');

        const listing = await applicant.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
        expect(listing.ok()).toBe(true);
        const { data: [job] } = await listing.json();
        const config = applicant.waitForResponse((reply) => new URL(reply.url()).pathname === publicPath);
        expect((await applicant.goto('/jobs/' + job.slug)).ok()).toBe(true);
        expect((await config).ok()).toBe(true);
        await expect(applicant.locator('#job-requirements')).toBeVisible();
        await expect(applicant.locator('#job-responsibilities')).toBeVisible();
        await expect(applicant.getByTestId('job-benefits')).toHaveCount(0);
        const headings = await applicant.locator('.job-detail-narrative h2').evaluateAll((elements) => elements.map(({ id }) => id));
        expect(headings.slice(0, 3)).toEqual(['job-description', 'job-requirements', 'job-responsibilities']);
        const contents = applicant.getByTestId('job-detail-contents');
        const destinations = await contents.getByRole('link').evaluateAll((links) => links.map(({ hash }) => hash.slice(1)));
        expect(destinations).toEqual(headings);
        await expect(contents.getByRole('link', { name: 'Benefits', exact: true })).toHaveCount(0);
        await contents.getByRole('link', { name: 'Required qualifications', exact: true }).press('Enter');
        await expect(applicant.locator('#job-requirements')).toBeFocused();
        await expect(applicant.locator('#job-requirements')).toBeInViewport();
        await expect(applicant.getByTestId('apply-panel')).toBeVisible();
        expect(await horizontalOverflow(applicant)).toBe(0);
        await page.screenshot({ path: testInfo.outputPath('sections-editor-mobile.png'), fullPage: true });
        await applicant.screenshot({ path: testInfo.outputPath('public-job-mobile.png'), fullPage: true });

        const staleEditor = otherEditor.getByRole('region', { name: 'Optional sections' });
        const staleBenefits = staleEditor.getByRole('checkbox', { name: 'Benefits', exact: true });
        const staleRequirements = staleEditor.getByRole('checkbox', { name: 'Required qualifications', exact: true });
        await expect(staleBenefits).toBeChecked();
        await staleRequirements.uncheck();
        const rejected = otherEditor.waitForResponse((reply) =>
            new URL(reply.url()).pathname === updatePath && reply.request().method() === 'PATCH');
        await staleEditor.getByRole('button', { name: 'Save settings', exact: true }).click();
        expect((await rejected).status()).toBe(409);
        await expect(staleRequirements).not.toBeChecked();
        await otherEditor.getByRole('button', { name: 'Reload settings', exact: true }).click();
        await expect(staleRequirements).toBeChecked();
        await expect(staleBenefits).not.toBeChecked();

        await editor.getByRole('button', { name: 'Restore defaults', exact: true }).click();
        const restored = saved();
        await editor.getByRole('button', { name: 'Save settings', exact: true }).click();
        expect((await restored).ok()).toBe(true);
        await applicant.reload();
        await expect(applicant.getByTestId('job-benefits')).toBeVisible();
        await expect(contents.getByRole('link', { name: 'Benefits', exact: true })).toBeVisible();
        await expect(applicant.locator('.job-detail-narrative h2').nth(1)).toHaveAttribute('id', 'job-responsibilities');
    } finally {
        await applicant.close();
        await otherEditor.close();
    }
});
