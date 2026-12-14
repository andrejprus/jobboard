import { execFileSync } from 'node:child_process';
import { basename, dirname } from 'node:path';
import { expect, test } from '@playwright/test';
import { fixtureEnvironment } from '../../tools/testing/fixture.mjs';
import { currentAccount, pdfDocument } from './helpers';
import { anonymousJob, audienceGet, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';
import { pageAddress } from './page-address';

// Seeded accounts: the employer and the SEO fixture owner run two unrelated companies.
const company = 'employer@example.com';
const otherCompany = 'seo-owner@example.test';

async function signInAs(page, email, destination) {
    await page.goto('/login?redirect=' + encodeURIComponent(destination));
    await page.getByLabel('Email address').fill(email);
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}

async function withAccount(browser, baseURL, email, destination, callback) {
    const context = await browser.newContext({ baseURL });
    try {
        const page = await context.newPage();
        await signInAs(page, email, destination);

        return await callback(page);
    } finally {
        await context.close();
    }
}

function applyTo(browser, baseURL, email, listing, { resume = false } = {}) {
    return withAccount(browser, baseURL, email, `/jobs/${listing.slug}?action=apply`, async (page) => {
        const { name } = await currentAccount(page);
        const sent = responseFor(page, 'POST', `/api/v1/candidate/jobs/${listing.id}/apply`);
        if (resume) {
            await page.getByLabel(/^Resume \(PDF or DOCX/).setInputFiles({ name: 'resume.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
        }
        await page.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        await page.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await sent, 201);

        return { id: application.id, name };
    });
}

async function publish(page, request, title) {
    await publishFixtureVacancy(page, title);

    return anonymousJob(request, title);
}

/**
 * Retention ends with server time, which a browser cannot move. This finds the server that serves this run,
 * and ages one entry in its disposable database through Eloquent. The page is then read as usual.
 */
function endRetention(baseURL, list, application) {
    const { port } = new URL(baseURL);
    const server = execFileSync('ps', ['-axww', '-o', 'command='], { encoding: 'utf8' })
        .split('\n').find((command) => command.includes(`-S 127.0.0.1:${port} -t `));
    expect(server, 'the fixture server of this run').toBeTruthy();
    const fixture = dirname(server.split(' -t ')[1].split(' tools/testing/router.php')[0]);
    expect(basename(fixture)).toMatch(/^jobboard-e2e-/);

    const script = `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        if (config('database.connections.sqlite.database') !== getenv('DB_DATABASE')) { exit(2); }
        App\\Models\\TalentPools\\RecruitmentTalentEntry::query()
            ->where('list_id', getenv('ATS_LIST'))->where('application_id', getenv('ATS_APPLICATION'))->sole()
            ->forceFill(['retain_until' => now()->subMinute()])->save();
    `;
    execFileSync(process.env.PHP_BIN || 'php', ['-r', script], {
        cwd: new URL('../../', import.meta.url),
        env: { ...fixtureEnvironment(fixture, 'browser', baseURL), ATS_LIST: String(list), ATS_APPLICATION: String(application) },
        stdio: 'pipe',
    });
}

test('a recruitment task is created, completed and hidden from another company', async ({ page, browser, baseURL }) => {
    const title = 'Call the shortlisted engineers';
    await signInAs(page, company, '/employer/tasks');
    const main = page.getByRole('main');
    const due = `${new Date(Date.now() + 7 * 86_400_000).toISOString().slice(0, 10)}T10:30`;
    await main.getByLabel(/^Title/).fill(title);
    await main.getByLabel(/^Due date/).fill(due);
    const created = responseFor(page, 'POST', '/api/v1/employer/tasks');
    await main.getByRole('button', { name: 'Save task' }).click();
    const { data: task } = await jsonFrom(await created, 201);

    const row = main.getByRole('table', { name: 'Company tasks' }).getByRole('row').filter({ hasText: title });
    await expect(row.getByRole('cell', { name: 'Open', exact: true })).toBeVisible();
    // Opening a dated task and saving it again must keep the date.
    await row.getByRole('button', { name: title }).click();
    await expect(main.getByRole('heading', { name: 'Edit task' })).toBeVisible();
    await expect(main.getByLabel(/^Due date/)).toHaveValue(due);
    const resaved = responseFor(page, 'PATCH', `/api/v1/employer/tasks/${task.id}`);
    await main.getByRole('button', { name: 'Save task' }).click();
    expect((await jsonFrom(await resaved)).data.due_at).toBe(task.due_at);
    await expect(main.getByRole('heading', { name: 'New task' })).toBeVisible();
    const completed = responseFor(page, 'PATCH', `/api/v1/employer/tasks/${task.id}`);
    await row.getByRole('button', { name: 'Complete' }).click();
    await jsonFrom(await completed);
    await expect(row.getByRole('cell', { name: 'Done', exact: true })).toBeVisible();
    await page.reload();
    await expect(row.getByRole('cell', { name: 'Done', exact: true })).toBeVisible();
    await expect(row.getByRole('button', { name: 'Complete' })).toHaveCount(0);

    await withAccount(browser, baseURL, otherCompany, '/employer/tasks', async (other) => {
        const listed = other.getByRole('main');
        await expect(listed.getByRole('heading', { name: 'New task' })).toBeVisible();
        await expect(listed.getByText(title)).toHaveCount(0);
    });
});

test('assessments of two applicants are recorded and compared', async ({ page, browser, request, baseURL }) => {
    test.setTimeout(120_000);
    const vacancy = 'Scorecard Comparison Vacancy';
    const template = 'Platform interview';
    const criterion = 'Systems reasoning';
    await signInAs(page, company, '/employer/pipeline');
    const listing = await publish(page, request, vacancy);
    const applicants = [
        { ...await applyTo(browser, baseURL, 'seeker@example.com', listing), score: 5 },
        { ...await applyTo(browser, baseURL, 'candidate-1@jobboard.test', listing), score: 2 },
    ];
    const main = page.getByRole('main');

    for (const [index, applicant] of applicants.entries()) {
        await page.goto(`/employer/applications/${applicant.id}`);
        if (index === 0) {
            await main.getByRole('button', { name: 'Add template' }).click();
            await main.getByLabel(/^Template name/).fill(template);
            await main.getByLabel(/^Criteria/).fill(criterion);
            const added = responseFor(page, 'POST', '/api/v1/employer/scorecards/templates');
            await main.getByRole('button', { name: 'Save template' }).click();
            await jsonFrom(await added, 201);
        }
        await main.getByLabel('Assessment template').selectOption({ label: template });
        await main.getByLabel(/^Score \(1 to 5\)/).fill(String(applicant.score));
        const saved = responseFor(page, 'PUT', `/api/v1/employer/applications/${applicant.id}/scorecards`);
        await main.getByRole('button', { name: 'Save assessment' }).click();
        await jsonFrom(await saved);
        await expect(main.getByText('Your assessment was saved.')).toBeVisible();
    }

    await page.goto(`/employer/candidates?job_id=${listing.id}`);
    for (const applicant of applicants) {
        await main.getByRole('checkbox', { name: `Compare ${applicant.name}`, exact: true }).check();
    }
    await main.getByRole('link', { name: 'Compare scorecards' }).click();
    await main.getByLabel('Template', { exact: true }).selectOption({ label: template });

    const table = main.getByRole('table', { name: 'Scorecards by application and evaluator' });
    const headers = table.getByRole('columnheader');
    await expect(headers).toHaveCount(3);
    const titles = await headers.allInnerTexts();
    const scores = table.getByRole('row').filter({ has: page.getByRole('rowheader', { name: criterion }) }).getByRole('cell');
    for (const applicant of applicants) {
        const column = titles.findIndex((text) => text.includes(applicant.name));
        expect(column, `column of ${applicant.name}`).toBeGreaterThan(0);
        // The first column holds the criterion name, so data cells start one position later.
        await expect(scores.nth(column - 1)).toHaveText(String(applicant.score));
    }

    await withAccount(browser, baseURL, otherCompany, `/employer/candidates/compare${pageAddress(page.url()).search}`, async (other) => {
        const comparison = other.getByRole('main');
        await expect(comparison.getByRole('heading', { name: 'Compare applicant scorecards' })).toBeVisible();
        await expect(comparison.getByLabel('Template', { exact: true }).getByRole('option', { name: template })).toHaveCount(0);
        for (const applicant of applicants) await expect(comparison.getByText(applicant.name)).toHaveCount(0);
    });
});

test('a talent pool entry is added and disappears when its retention ends', async ({ page, browser, request, baseURL }) => {
    test.setTimeout(90_000);
    const vacancy = 'Talent Retention Vacancy';
    await signInAs(page, company, '/employer/pipeline');
    const listing = await publish(page, request, vacancy);
    const applicant = await applyTo(browser, baseURL, 'candidate-2@jobboard.test', listing);

    await page.goto('/employer/talent-pool');
    const main = page.getByRole('main');
    await main.getByLabel(/^List name/).fill('Future platform hires');
    const created = responseFor(page, 'POST', '/api/v1/employer/talent-pool');
    await main.getByRole('button', { name: 'Create list' }).click();
    const { data: list } = await jsonFrom(await created, 201);

    await main.getByLabel(/^Application/).selectOption({ label: `${applicant.name} · ${vacancy}` });
    await main.getByLabel(/^Tags/).fill('Platform');
    await main.getByLabel(/^Retain through/).fill(new Date(Date.now() + 30 * 86_400_000).toISOString().slice(0, 10));
    const saved = responseFor(page, 'PUT', `/api/v1/employer/talent-pool/${list.id}/applications/${applicant.id}`);
    await main.getByRole('button', { name: 'Save applicant' }).click();
    await jsonFrom(await saved);

    const entry = main.getByRole('listitem').filter({ has: page.getByRole('link', { name: applicant.name, exact: true }) });
    await expect(entry).toContainText('Platform');
    await expect(entry).toContainText('Retain through');
    await page.reload();
    const select = main.getByRole('button', { name: 'Future platform hires' });
    await select.click();
    await expect(entry).toBeVisible();
    // Choosing a listed applicant again starts from the stored values, so saving cannot erase them.
    await main.getByLabel(/^Application/).selectOption({ label: `${applicant.name} · ${vacancy}` });
    await expect(main.getByLabel(/^Tags/)).toHaveValue('Platform');
    await expect(main.getByLabel(/^Retain through/)).not.toHaveValue('');

    endRetention(baseURL, list.id, applicant.id);
    await page.reload();
    await select.click();
    await expect(main.getByText('No eligible candidates saved.')).toBeVisible();
    await expect(entry).toHaveCount(0);
});

test('analytics show only the data of the selected company', async ({ page, browser, request, baseURL }) => {
    test.setTimeout(90_000);
    const vacancy = 'Analytics Scope Vacancy';
    const foreignVacancy = 'Search Fixture Design Engineer';
    await signInAs(page, company, '/employer/pipeline');
    const listing = await publish(page, request, vacancy);
    await applyTo(browser, baseURL, 'candidate-3@jobboard.test', listing);
    const { data: companies } = await jsonFrom(await audienceGet(page, '/api/v1/employer/companies'));
    const ownCompany = companies[0];

    const main = page.getByRole('main');
    const applications = main.getByRole('group', { name: 'Applications', exact: true }).getByTestId('stat-value');
    const results = main.getByRole('table', { name: 'Vacancy results' });
    await page.goto('/employer/analytics');
    await expect(results.getByRole('row').filter({ hasText: vacancy })).toBeVisible();
    await expect(results.getByText(foreignVacancy)).toHaveCount(0);
    await expect(applications).toHaveText(/^[1-9]/);
    const before = await applications.innerText();

    const foreign = await anonymousJob(request, foreignVacancy);
    // The other company's seeded vacancy asks for a resume.
    await applyTo(browser, baseURL, 'candidate-4@jobboard.test', foreign, { resume: true });
    await page.reload();
    await expect(applications).toHaveText(before);
    await expect(results.getByText(foreignVacancy)).toHaveCount(0);

    await withAccount(browser, baseURL, otherCompany, '/employer/analytics', async (other) => {
        const analytics = other.getByRole('main');
        const table = analytics.getByRole('table', { name: 'Vacancy results' });
        await expect(analytics.getByRole('group', { name: 'Applications', exact: true }).getByTestId('stat-value')).toHaveText('1');
        await expect(table.getByRole('row').filter({ hasText: foreignVacancy })).toBeVisible();
        await expect(table.getByText(vacancy)).toHaveCount(0);

        const refused = other.waitForResponse((response) => new URL(response.url()).pathname === '/api/v1/employer/analytics');
        await other.goto(`/employer/analytics?company_id=${ownCompany.id}`);
        expect((await refused).status()).toBe(403);
        await expect(analytics.getByRole('group', { name: 'Applications', exact: true })).toHaveCount(0);
        await expect(analytics.getByText(vacancy)).toHaveCount(0);
    });
});
