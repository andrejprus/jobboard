import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { pdfDocument, registerCandidate, sessionHeaders, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

test('a candidate builds and exports a localized resume and pages through authorized downloads', { tag: '@resume-manager' }, async ({ page, browser, baseURL }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'seeker', '/candidate/resumes');
    const main = page.getByRole('main');
    const title = 'Platform research CV';
    await main.getByRole('button', { name: 'Add resume', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Add resume' });
    await dialog.getByRole('textbox', { name: 'Resume title', exact: true }).fill(title);
    await dialog.locator('#candidate-resume-language').selectOption('lt');
    await dialog.getByRole('button', { name: 'Build a resume', exact: true }).click();
    await dialog.locator('#candidate-resume-name').fill('Aistė Petrauskė');
    await dialog.getByRole('button', { name: 'Experience and achievements', exact: true }).click();
    await dialog.getByRole('textbox', { name: 'Professional summary', exact: true }).fill('Projektuoju prieinamas įdarbinimo sistemas.');
    await dialog.getByRole('button', { name: 'Education and certificates', exact: true }).click();
    await dialog.getByRole('textbox', { name: 'Certifications', exact: true }).fill('Prieinamumo sertifikatas');
    await dialog.getByRole('button', { name: 'Skills', exact: true }).click();
    await dialog.getByRole('textbox', { name: 'Languages', exact: true }).fill('Lietuvių C2');
    await dialog.getByRole('button', { name: 'Preview', exact: true }).click();
    await dialog.locator('#candidate-resume-template').selectOption('modern');
    const draft = responseFor(page, 'POST', '/api/v1/candidate/resumes/preview');
    await dialog.getByRole('button', { name: 'Preview PDF', exact: true }).click();
    const previewResponse = await draft;
    expect(previewResponse.status()).toBe(200);
    expect((await previewResponse.body()).subarray(0, 5).toString()).toBe('%PDF-');
    await expect(dialog.getByRole('link', { name: 'Open PDF in a new tab' })).toHaveAttribute('href', /^blob:/);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
    const built = responseFor(page, 'POST', '/api/v1/candidate/resumes');
    await dialog.getByRole('button', { name: 'Save resume', exact: true }).click();
    const resume = (await jsonFrom(await built, 201)).data;
    expect(resume.versions[0]).toMatchObject({ language: 'lt', template: 'modern' });
    expect(resume.versions[0].content).toMatchObject({ languages: 'Lietuvių C2', certifications: 'Prieinamumo sertifikatas' });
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
    await page.goto(`/jobs/${job.slug}?action=apply`);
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

test('a candidate can drop a file, cancel its upload, retry and add a version', { tag: '@resume-manager' }, async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 844 });
    await registerCandidate(page, 'resume-upload-transfer@example.test');
    await page.goto('/candidate/resumes');
    const add = page.getByRole('button', { name: 'Add resume', exact: true });
    await add.click();
    const dialog = page.getByRole('dialog', { name: 'Add resume' });
    await expect(dialog.getByRole('textbox', { name: 'Resume title', exact: true })).toBeFocused();
    await dialog.getByRole('textbox', { name: 'Resume title', exact: true }).fill('Field research CV');
    await dialog.getByRole('checkbox', { name: 'Make primary' }).check();
    const file = pdfDocument();
    await dialog.locator('.form-file-drop').evaluate((target, bytes) => {
        const data = new DataTransfer();
        data.items.add(new File([new Uint8Array(bytes)], 'field-research.pdf', { type: 'application/pdf' }));
        target.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: data }));
    }, [...file]);
    await expect(dialog.getByText('field-research.pdf', { exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);

    const endpoint = '**/api/v1/candidate/resumes';
    let held;
    const paused = new Promise((resolve) => { held = resolve; });
    await page.route(endpoint, async (route) => {
        if (route.request().method() !== 'POST') return route.continue();
        held(route);
    });
    await dialog.getByRole('button', { name: 'Save resume', exact: true }).click();
    const transfer = await paused;
    const firstKey = transfer.request().headers()['idempotency-key'];
    expect(firstKey).toBeTruthy();
    await expect(dialog.getByRole('progressbar', { name: 'Uploading resume' })).toBeVisible();
    await dialog.getByRole('button', { name: 'Cancel upload' }).click();
    await expect(dialog.getByRole('status')).toHaveText('Upload canceled.');
    await expect(dialog.getByText('field-research.pdf', { exact: true })).toBeVisible();
    await page.unroute(endpoint);

    const retry = responseFor(page, 'POST', '/api/v1/candidate/resumes');
    await dialog.getByRole('button', { name: 'Save resume', exact: true }).click();
    const uploaded = await retry;
    expect(uploaded.request().headers()['idempotency-key']).toBe(firstKey);
    const { data: resume } = await jsonFrom(uploaded, 201);
    expect(resume).toMatchObject({ is_default: true, visibility: 'private' });
    await expect(dialog).toHaveCount(0);
    await expect(add).toBeFocused();

    const card = page.getByRole('listitem').filter({ has: page.getByRole('heading', { name: resume.title, exact: true }) });
    await card.getByRole('button', { name: 'New version', exact: true }).click();
    const versionDialog = page.getByRole('dialog', { name: 'New version' });
    await versionDialog.locator('input[type=file]').setInputFiles({ name: 'research-updated.pdf', mimeType: 'application/pdf', buffer: file });
    const version = responseFor(page, 'POST', `/api/v1/candidate/resumes/${resume.id}/versions`);
    await versionDialog.getByRole('button', { name: 'Save resume', exact: true }).click();
    expect((await jsonFrom(await version, 201)).data.versions[0]).toMatchObject({ version: 2, name: 'research-updated.pdf' });
    await expect(card.getByText('Version 2', { exact: true })).toBeVisible();
});
