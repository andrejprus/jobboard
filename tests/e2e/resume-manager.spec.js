import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

test('a candidate builds and exports a localized resume and pages through authorized downloads', { tag: '@resume-manager' }, async ({ page, browser, baseURL }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'seeker', '/candidate/resumes');
    const main = page.getByRole('main');
    const title = 'Platform research CV';
    await main.getByRole('button', { name: 'Add resume', exact: true }).click();
    await main.getByRole('textbox', { name: 'Resume title', exact: true }).fill(title);
    await main.locator('#candidate-resume-language').selectOption('lt');
    await main.getByRole('button', { name: 'Build a resume', exact: true }).click();
    await main.locator('#candidate-resume-name').fill('Aistė Petrauskė');
    await main.getByRole('textbox', { name: 'Professional summary', exact: true }).fill('Projektuoju prieinamas įdarbinimo sistemas.');
    await main.locator('#candidate-resume-template').selectOption('modern');
    const built = responseFor(page, 'POST', '/api/v1/candidate/resumes');
    await main.getByRole('button', { name: 'Save resume', exact: true }).click();
    const resume = (await jsonFrom(await built, 201)).data;
    expect(resume.versions[0]).toMatchObject({ language: 'lt', template: 'modern' });
    const card = main.getByRole('listitem').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
    const popup = page.waitForEvent('popup');
    await card.getByRole('link', { name: 'Preview', exact: true }).click();
    const preview = await popup;
    await expect(preview.locator('html')).toHaveAttribute('lang', 'lt');
    await expect(preview.getByRole('heading', { name: 'Profilis', exact: true })).toBeVisible();
    await preview.close();
    const download = page.waitForEvent('download');
    await card.getByRole('link', { name: 'Export PDF', exact: true }).click();
    expect((await download).suggestedFilename()).toBe('resume.pdf');

    await card.getByRole('button', { name: 'Copy', exact: true }).click();
    await expect(main.getByRole('status')).toContainText('Resume copied.');
    const jobs = await page.request.get('/api/v1/public/jobs?search=Platform%20Engineer%20E2E');
    const [job] = (await jobs.json()).data;
    await page.goto(`/jobs/${job.slug}#apply`);
    await page.getByLabel('Submitted resume version').selectOption(String(resume.versions[0].id));
    const sent = responseFor(page, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
    await page.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
    await page.getByRole('button', { name: 'Submit application' }).click();
    const application = (await jsonFrom(await sent, 201)).application;
    expect(application.resume_version_id).toBe(resume.versions[0].id);

    const employerContext = await browser.newContext({ baseURL });
    try {
        const employer = await employerContext.newPage();
        await signIn(employer, 'employer', '/employer');
        for (let count = 0; count < 21; count++) {
            const result = await employer.request.get(`/api/v1/employer/applications/${application.id}/resume`, { headers: sessionHeaders(employer) });
            expect(result.ok()).toBe(true);
            await result.dispose();
        }
    } finally {
        await employerContext.close();
    }

    await page.goto('/candidate/resumes');
    const counter = card.getByText('0 previews · 21 downloads', { exact: true });
    await counter.click();
    const history = card.locator('details').filter({ has: page.getByText('0 previews · 21 downloads', { exact: true }) }).last();
    await expect(history.getByRole('listitem')).toHaveCount(20);
    await history.getByRole('button', { name: 'Older events' }).click();
    await expect(history.getByRole('listitem')).toHaveCount(1);
    await history.getByRole('button', { name: 'Newer events' }).click();
    await expect(history.getByRole('listitem')).toHaveCount(20);
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
});
