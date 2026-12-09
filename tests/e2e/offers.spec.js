import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
import { anonymousJob, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';

test('company sends an approved job offer and the applicant accepts it on mobile', async ({ page, browser, request, baseURL }) => {
    const vacancy = 'Offer Workflow Browser Vacancy';
    const title = 'Platform Engineer Offer';
    const terms = 'Permanent role with a flexible schedule and an agreed start date.';
    await signIn(page, 'employer', '/employer/pipeline');
    const job = await publishFixtureVacancy(page, vacancy);
    const published = await anonymousJob(request, vacancy);

    const candidate = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        const applicant = await candidate.newPage();
        await signIn(applicant, 'seeker', `/jobs/${published.slug}`);
        const applied = responseFor(applicant, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await applicant.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await applied, 201);
        await page.goto(`/employer/applications/${application.id}`);

        await page.getByRole('button', { name: 'Create offer' }).click();
        await page.getByLabel('Offer title').fill(title);
        const termsEditor = page.getByRole('textbox', { name: 'Employment terms' });
        await termsEditor.fill(terms);
        await termsEditor.press('ControlOrMeta+a');
        await page.locator('.form-field').filter({ has: termsEditor }).getByRole('button', { name: 'Bold', exact: true }).click();
        const deadline = new Date(Date.now() + 7 * 86400 * 1000).toISOString().slice(0, 10);
        await page.getByLabel('Response deadline').fill(deadline);
        await page.getByRole('button', { name: 'Save draft' }).click();

        await applicant.goto('/candidate/applications');
        const applicationCard = applicant.getByRole('listitem').filter({ has: applicant.getByRole('link', { name: vacancy, exact: true }) });
        await applicationCard.getByRole('button', { name: 'Job offers' }).click();
        await expect(applicationCard.getByText('No job offers yet')).toBeVisible();

        await page.getByRole('button', { name: 'Request approval' }).click();
        await page.getByRole('button', { name: 'Approve offer' }).click();
        await page.getByRole('button', { name: 'Send offer' }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
        await expect(page.getByText('Awaiting response', { exact: true })).toBeVisible();

        await applicant.reload();
        await applicationCard.getByRole('button', { name: 'Job offers' }).click();
        await expect(applicationCard.getByRole('heading', { name: title })).toBeVisible();
        await expect(applicationCard.locator('.rich-text strong')).toHaveText(terms);
        const axe = await new AxeBuilder({ page: applicant }).include(`#offers-${application.id}`)
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(axe.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
        await applicationCard.getByRole('button', { name: 'Accept offer' }).focus();
        await applicant.keyboard.press('Enter');
        await applicant.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
        await expect(applicationCard.getByText('Offer accepted', { exact: true })).toBeVisible();
        await expect(applicationCard.getByText('Response saved.')).toBeVisible();
        await expect(applicationCard.getByRole('button', { name: 'Accept offer' })).toHaveCount(0);
        const layout = await applicant.locator('body').evaluate((body) => ({
            width: body.scrollWidth,
            overflowing: [...body.querySelectorAll('*')]
                .filter((element) => element.getBoundingClientRect().right > window.innerWidth)
                .slice(0, 10).map((element) => element.outerHTML.slice(0, 160)),
        }));
        expect(layout.width, JSON.stringify(layout.overflowing)).toBeLessThanOrEqual(390);

        await page.reload();
        await expect(page.getByText('Accepted', { exact: true })).toBeVisible();
    } finally {
        await candidate.close();
    }
});
