import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, expectPageReadyForContrast, signIn } from './helpers';
import { anonymousJob, audienceGet, jobFormPath, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';
import { pickJobCategory } from './job-picker';
import { pageAddress } from './page-address';

test('employer saves and reloads a private vacancy draft, resolves publication errors, then edits, pauses and closes the listing', async ({ page, request }) => {
    const title = 'Employer Lifecycle Browser Vacancy';
    const revised = title + ' Updated';
    const content = 'Develop accessible tools for job seekers and maintain the recruitment platform with the engineering team.';
    await signIn(page, 'employer', '/employer/jobs/new');
    await expect(page.getByRole('heading', { name: 'Create vacancy' })).toBeVisible();

    const { data: options } = await jsonFrom(await audienceGet(page, jobFormPath + '/options'));
    expect(options.company.name).toBe('Tech Corp');
    const titleField = page.getByLabel('Job title', { exact: false });
    await page.getByRole('button', { name: 'Continue', exact: true }).click();
    await expect(titleField).toBeFocused();
    await expect(page.getByText('Enter a title of at least 3 characters.').first()).toBeVisible();

    await titleField.fill(title);
    const category = options.references.categories[0];
    const employment = options.references.employment_types[0];
    await pickJobCategory(page, category.name);
    await page.getByLabel('Employment type').selectOption({ label: employment.name });
    await page.getByLabel('Work format').selectOption('remote');
    await page.getByLabel('Career level').selectOption('senior');
    await page.getByRole('button', { name: /^Save (as )?draft$/ }).click();
    await expect(page).toHaveURL(/\/draft_id\/\d+/);
    const draftId = pageAddress(page.url()).searchParams.get('draft_id');
    const draftPath = `${jobFormPath}/drafts/${draftId}`;
    // Autosave can assign a URL before the explicit save completes.
    await expect.poll(async () => (await jsonFrom(await audienceGet(page, draftPath))).data.form)
        .toMatchObject({ title, category_id: category.id, job_type_id: employment.id, work_format: 'remote', career_level: 'senior' });
    expect(await anonymousJob(request, title)).toBeUndefined();
    expect((await request.get(draftPath, { headers: { Accept: 'application/json' } })).status()).toBe(401);

    await page.reload();
    await expect(titleField).toHaveValue(title);
    await expect(page.locator('#job-form-category_id')).toHaveAttribute('value', String(category.id));
    await expect(page.locator('#job-form-category_id')).toContainText(category.name);
    await expect(page.getByLabel('Employment type')).toHaveValue(String(employment.id));
    await page.getByRole('button', { name: 'Continue', exact: true }).click();
    const editor = page.getByRole('textbox', { name: /Detailed description/ });
    await page.getByRole('button', { name: 'Continue', exact: true }).click();
    await expect(editor).toBeFocused();
    await editor.fill(content);
    const descriptionField = page.locator('.form-field').filter({ has: editor });
    await editor.press('ControlOrMeta+a');
    await descriptionField.getByRole('button', { name: 'Bold', exact: true }).click();
    await expect(editor.locator('strong')).toHaveText(content);
    await descriptionField.getByRole('button', { name: 'Add link', exact: true }).click();
    await page.getByLabel('Link address').fill('not-a-url');
    await page.getByRole('button', { name: 'Apply link', exact: true }).click();
    await expect(page.getByText('Enter a valid HTTP or HTTPS address.')).toBeVisible();
    await page.getByRole('button', { name: 'Cancel', exact: true }).click();
    const hiring = page.getByRole('textbox', { name: 'Hiring process', exact: true });
    await hiring.fill('Meet the team during a short workshop.');
    await hiring.press('ControlOrMeta+a');
    await page.locator('.form-field').filter({ has: hiring }).getByRole('button', { name: 'Italic', exact: true }).click();

    await page.getByRole('button', { name: 'Applications', exact: true }).click();
    await page.getByRole('button', { name: 'Add screening question' }).click();
    await page.getByLabel('Question text').fill('What work format do you prefer?');
    await page.getByLabel('Answer type').selectOption('single');
    await page.getByRole('button', { name: 'Preview vacancy' }).click();
    const preview = page.getByRole('article');
    await expect(preview.getByRole('heading', { name: title })).toBeVisible();
    await expect(preview.locator('strong')).toHaveText(content);
    await expect(preview.locator('em')).toHaveText('Meet the team during a short workshop.');
    await expect(preview.getByText('not-a-url')).toHaveCount(0);

    const publication = responseFor(page, 'POST', draftPath + '/publish');
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    expect((await publication).status()).toBe(422);
    const choices = page.getByRole('textbox', { name: /Answer choices/ });
    await expect(choices).toBeFocused();
    await expect(page.getByText('Review the highlighted fields.')).toBeVisible();

    await choices.fill('Remote\nHybrid');
    await page.getByRole('button', { name: 'Preview vacancy' }).click();
    const confirmed = responseFor(page, 'POST', draftPath + '/publish');
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    const { data: published } = await jsonFrom(await confirmed);
    const jobId = published.published_job.id;
    await expect(page).toHaveURL(new RegExp(`/employer/jobs/${jobId}(?:/_/|$)`));
    await expect(page.getByRole('heading', { name: title })).toBeVisible();
    await expect(page.locator('.rich-text strong')).toHaveText(content);
    await expect(page.locator('.rich-text em')).toHaveText('Meet the team during a short workshop.');
    const listed = await anonymousJob(request, title);
    expect(listed).toMatchObject({ id: jobId });
    const publicPage = await page.context().newPage();
    await publicPage.goto(`/jobs/${listed.slug}`);
    await expect(publicPage.getByTestId('description').locator('strong')).toHaveText(content);
    await expect(publicPage.locator('.rich-text em')).toHaveText('Meet the team during a short workshop.');
    await publicPage.close();

    await page.getByRole('link', { name: 'Edit vacancy' }).click();
    await expect(titleField).toHaveValue(title);
    await titleField.fill(revised);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await page.getByRole('button', { name: 'Save vacancy', exact: true }).click();
    await expect(page.getByRole('heading', { level: 1, name: revised })).toBeVisible();
    expect(await anonymousJob(request, revised)).toMatchObject({ id: jobId });

    async function applyLifecycle(action, state) {
        await page.getByRole('combobox', { name: 'Action', exact: true }).selectOption(action);
        const updated = responseFor(page, 'POST', `/api/v1/employer/jobs/${jobId}/actions`);
        await page.getByRole('button', { name: 'Apply action' }).click();
        if (action === 'close') await page.getByRole('alertdialog').getByRole('button', { name: 'Close', exact: true }).click();
        const { data } = await jsonFrom(await updated);
        expect(data.lifecycle).toBe(state);
        await expect(page.getByText(new RegExp(`^${state} ·`, 'i'))).toBeVisible();
        expect(await anonymousJob(request, revised)).toBeUndefined();
    }

    await applyLifecycle('pause', 'paused');
    await page.getByRole('combobox', { name: 'Action', exact: true }).selectOption('publish');
    await page.getByRole('button', { name: 'Apply action' }).click();
    await expect(page.getByRole('heading', { name: 'Edit vacancy' })).toBeVisible();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    await expect(page.getByText(/^Active ·/)).toBeVisible();
    expect(await anonymousJob(request, revised)).toMatchObject({ id: jobId });
    await applyLifecycle('close', 'closed');
});

test('employer moves an applicant through the ATS, scores an interview and receives the candidate’s confirmation', async ({ page, browser, request, baseURL }) => {
    const title = 'Applicant Pipeline Browser Vacancy';
    const internalNote = 'Employer-only assessment from the hiring team.';
    const ratingComment = 'Explained how to audit a complex keyboard workflow.';
    await signIn(page, 'employer', '/employer/pipeline');
    const job = await publishFixtureVacancy(page, title);
    const published = await anonymousJob(request, title);
    expect(published).toMatchObject({ id: job.id });

    const candidate = await browser.newContext({ baseURL });
    try {
        const applicant = await candidate.newPage();
        await signIn(applicant, 'seeker', `/jobs/${published.slug}?action=apply`);
        const account = await currentAccount(applicant);
        const send = responseFor(applicant, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await applicant.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        await applicant.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await send, 201);

        await page.reload();
        await page.getByRole('combobox', { name: 'Vacancy', exact: true }).selectOption({ label: title });
        const card = page.getByRole('button', { name: account.name, exact: true });
        await expect(card).toBeVisible();
        await card.click();
        const preview = page.getByRole('dialog', { name: account.name, exact: true });
        await expect(preview.getByText(title, { exact: true })).toBeVisible();
        await expect(preview.getByText('New', { exact: true })).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(card).toBeFocused();
        await card.click();
        await preview.getByRole('link', { name: /application details/i }).click();
        await expect(page).toHaveURL(new RegExp(`/employer/applications/${application.id}(?:/_/|$)`));
        await page.getByRole('combobox', { name: 'Stage', exact: true }).selectOption('interview');
        await page.getByRole('button', { name: 'Update stage', exact: true }).click();
        await expect(page.getByText('Hiring stage updated.')).toBeVisible();
        const transition = page.getByRole('listitem').filter({ hasText: /New\s+Interview/ });
        await expect(transition.getByRole('img', { name: 'Changed to' })).toBeVisible();

        await page.getByLabel('New note').fill(internalNote);
        await page.getByRole('button', { name: 'Add note', exact: true }).click();
        await expect(page.getByText('Internal note added.', { exact: true })).toBeVisible();
        await expect(page.getByText(internalNote, { exact: true })).toBeVisible();
        await expect(page.getByLabel('New note')).toBeEditable();

        await page.getByRole('button', { name: 'Add template', exact: true }).click();
        await page.getByLabel('Template name').fill('Platform interview rubric');
        await page.getByLabel('Criteria (one per line)').fill('Accessibility review\nTechnical communication');
        await page.getByRole('button', { name: 'Save template' }).click();
        const criterion = page.getByRole('group', { name: 'Accessibility review', exact: true });
        await criterion.getByLabel('Score (1 to 5)').fill('5');
        await criterion.getByLabel('Comment').fill(ratingComment);
        await page.getByRole('button', { name: 'Save assessment' }).click();
        await expect(page.getByText('Accessibility review · 5/5')).toBeVisible();
        await page.reload();
        await expect(page.getByText(ratingComment, { exact: true })).toBeVisible();

        await applicant.goto('/candidate/applications');
        await expect(applicant.getByText(title, { exact: true }).first()).toBeVisible();
        const { data: applications } = await jsonFrom(await audienceGet(applicant, '/api/v1/candidate/applications'));
        const candidateApplication = applications.find(({ id }) => id === application.id);
        expect(candidateApplication).toMatchObject({ status: 'interview' });
        expect(JSON.stringify(candidateApplication)).not.toContain(internalNote);
        expect(JSON.stringify(candidateApplication)).not.toContain(ratingComment);
        await expect(applicant.getByText(internalNote, { exact: true })).toHaveCount(0);
        await expect(applicant.getByText(ratingComment, { exact: true })).toHaveCount(0);
        const denied = await audienceGet(applicant, `/api/v1/employer/applications/${application.id}/scorecards`);
        expect(denied.status()).toBe(403);

        await page.getByRole('main').getByRole('link', { name: 'Interviews', exact: true }).click();
        await expect(page.getByRole('heading', { level: 1, name: 'Interview calendar', exact: true })).toBeVisible();
        const [start, end] = await page.evaluate(() => {
            const start = new Date();
            start.setDate(start.getDate() + 3);
            start.setHours(14, 0, 0, 0);
            const end = new Date(start.getTime() + 45 * 60 * 1000);
            return [start, end].map((date) =>
                new Date(date.getTime() - date.getTimezoneOffset() * 60 * 1000).toISOString().slice(0, 16));
        });
        await page.getByLabel(/Start/).fill(start);
        await page.getByLabel(/End/).fill(end);
        await page.getByLabel(/Interview title/).fill('Workspace interview');
        await page.getByLabel(/Meeting link/).fill('https://meet.example.test/workspace-interview');
        await page.getByLabel('Preparation instructions').fill('Prepare a short walkthrough of a recent project.');
        const invitation = responseFor(page, 'POST', '/api/v1/employer/interviews');
        await page.getByRole('button', { name: 'Send invitation' }).click();
        const invitationResponse = await invitation;
        const browserZone = await page.evaluate(() => Intl.DateTimeFormat().resolvedOptions().timeZone);
        expect(invitationResponse.request().postDataJSON()).toHaveProperty('timezone', browserZone);
        const { data: interview } = await jsonFrom(invitationResponse, 201);
        await expect(page.getByText('Interview invitation created.')).toBeVisible();

        await applicant.goto(`/candidate/interviews?application_id=${application.id}`);
        await expect(applicant.getByRole('heading', { name: 'Workspace interview' })).toBeVisible();
        await expect(applicant.getByRole('link', { name: 'Open meeting link' })).toHaveAttribute('href', 'https://meet.example.test/workspace-interview');
        const confirmation = responseFor(applicant, 'PATCH', `/api/v1/candidate/interviews/${interview.id}`);
        await applicant.getByRole('button', { name: 'Confirm', exact: true }).click();
        expect((await jsonFrom(await confirmation)).data.status).toBe('accepted');
        await expect(applicant.getByText('Response sent.')).toBeVisible();
        await page.reload();
        await expect(page.getByText('Confirmed', { exact: true })).toBeVisible();
    } finally {
        await candidate.close();
    }
});

test('company team invitation and revocation scope assigned vacancies @company-team', async ({ page, browser, baseURL }) => {
    const secondCompany = 'Independent Recruiting Browser Company';
    const memberEmail = 'team-employer@example.com';
    const memberContext = await browser.newContext({ baseURL });
    try {
        const member = await memberContext.newPage();
        await signIn(page, 'employer', '/employer/team');
        const owner = await currentAccount(page);
        const companyId = owner.company.id;
        const { data: vacancies } = await jsonFrom(await audienceGet(page, `/api/v1/employer/jobs?company_id=${companyId}&per_page=50`));
        const assignedVacancy = vacancies.find((vacancy) => vacancy.lifecycle === 'active');
        expect(assignedVacancy).toBeDefined();
        const assignedTitle = assignedVacancy.title;
        await page.getByLabel('Employer email').fill(memberEmail);
        await page.getByRole('combobox', { name: 'Role', exact: true }).selectOption('viewer');
        await page.getByLabel('Position', { exact: true }).fill('External hiring reviewer');
        await page.getByRole('combobox', { name: 'Assigned vacancies', exact: true }).fill(assignedTitle);
        await page.getByRole('option', { name: assignedTitle, exact: true }).click();
        const saved = responseFor(page, 'POST', '/api/v1/employer/team');
        await page.getByRole('button', { name: 'Create invitation', exact: true }).click();
        await jsonFrom(await saved, 201);
        const link = page.getByLabel('Invitation link', { exact: true });
        const code = page.getByLabel('Invitation code', { exact: true });
        await expect(link).toHaveValue(new URL('/company-invitation', baseURL).href);
        await expect(code).toHaveValue(/^[0-9a-f]{64}$/);
        await expect(page.getByText('Viewer · External hiring reviewer')).toHaveCount(0);

        await member.setViewportSize({ width: 390, height: 844 });
        await member.goto(await link.inputValue());
        await member.getByRole('link', { name: 'Sign in', exact: true }).click();
        await expect(member).toHaveURL('/login/redirect/company-invitation');
        await member.getByLabel('Email address').fill(memberEmail);
        await member.locator('#password').fill('password');
        await member.getByRole('button', { name: 'Sign in', exact: true }).click();
        await expect(member).toHaveURL(/\/company-invitation$/);
        const invitationCode = await code.inputValue();
        const review = member.getByRole('button', { name: 'Review invitation', exact: true });
        const input = member.getByLabel('Invitation code');
        const message = member.locator('#invitation-code-error');
        await review.click();
        await expect(message).toHaveText('Fill in this field to continue.');
        await expect(input).toBeFocused();
        await input.fill('invalid');
        await review.click();
        await expect(message).toHaveText('Enter a valid 64-character invitation code.');
        await expect(input).toBeFocused();
        await input.fill(invitationCode);
        await expect(message).toHaveCount(0);
        await review.click();
        await expect(member.getByRole('heading', { name: 'Tech Corp', exact: true })).toBeVisible();
        await member.goto(`/company-invitation#${invitationCode}`);
        await expect(member).toHaveURL(/\/company-invitation$/);
        expect(await member.evaluate(() => sessionStorage.getItem('jobboard-company-invitation'))).toBeNull();
        expect(await member.evaluate((value) => JSON.stringify(history.state).includes(value), invitationCode)).toBe(false);
        await expect(member.getByRole('heading', { name: 'Tech Corp', exact: true })).toBeVisible();
        await expectPageReadyForContrast(member);
        const accessibility = await new AxeBuilder({ page: member }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(accessibility.violations).toEqual([]);
        await member.setViewportSize({ width: 1280, height: 720 });
        const accepted = responseFor(member, 'POST', '/api/v1/employer/team/invitations/accept');
        await member.getByRole('button', { name: 'Accept invitation', exact: true }).click();
        const { data: membership } = await jsonFrom(await accepted, 201);
        await expect(member).toHaveURL(`/employer/_/company_id/${companyId}`);
        const account = await currentAccount(member);
        expect(account.company.name).toBe(secondCompany);
        await page.reload();
        await expect(page.getByText('Viewer · External hiring reviewer')).toBeVisible();
        await expect(page.getByText('Membership accepted', { exact: true })).toBeVisible();

        await member.goto('/employer/jobs');
        const companies = member.getByLabel('Active company');
        await expect(companies.getByRole('option', { name: secondCompany, exact: true })).toBeAttached();
        await expect(companies.getByRole('option', { name: 'Tech Corp', exact: true })).toBeAttached();
        await companies.selectOption(String(companyId));
        await expect(member).toHaveURL(`/employer/_/company_id/${companyId}`);
        const dashboard = member.getByRole('main');
        await expect(dashboard.getByRole('heading', { name: 'Hiring dashboard' })).toBeVisible();
        await expect(dashboard.getByRole('link', { name: 'Active vacancies', exact: true }).getByTestId('stat-value')).toHaveText('1');
        await expect(dashboard.getByRole('heading', { name: 'Recent team activity' })).toHaveCount(0);
        await member.getByRole('link', { name: 'Jobs', exact: true }).click();
        await expect(member).toHaveURL(`/employer/jobs/_/company_id/${companyId}`);
        const assigned = member.getByRole('link', { name: assignedTitle, exact: true });
        await expect(assigned).toBeVisible();
        await expect(member.getByRole('link', { name: 'Create vacancy', exact: true })).toHaveCount(0);
        const { data: visibleJobs } = await jsonFrom(await audienceGet(member, `/api/v1/employer/jobs?company_id=${companyId}`));
        expect(visibleJobs.map(({ id }) => id)).toEqual([assignedVacancy.id]);
        expect((await audienceGet(member, `/api/v1/employer/team?company_id=${companyId}`)).status()).toBe(403);

        await member.getByTestId('back-to-site').click();
        await expect(member).toHaveURL(/\/$/);
        const publicHeader = member.getByRole('navigation', { name: 'Global', exact: true });
        const publicCompany = publicHeader.getByRole('combobox', { name: 'Active company' });
        await expect(publicCompany).toHaveValue(String(companyId));
        await expect(publicHeader.getByRole('link', { name: 'Candidate search', exact: true })).toHaveCount(0);
        await expect(publicHeader.getByRole('link', { name: 'Post a job', exact: true })).toHaveCount(0);
        await publicCompany.selectOption(String(account.company.id));
        await expect(publicHeader.getByTestId('cabinet-link')).toHaveAttribute('href', '/employer');
        await publicCompany.selectOption(String(companyId));
        await publicHeader.getByTestId('cabinet-link').click();
        await expect(member).toHaveURL(`/employer/_/company_id/${companyId}`);

        await companies.selectOption(String(account.company.id));
        await member.getByRole('link', { name: 'Jobs', exact: true }).click();
        await expect(member).toHaveURL(`/employer/jobs/_/company_id/${account.company.id}`);
        await expect(member.getByText('No vacancies found')).toBeVisible();
        await expect(assigned).toHaveCount(0);

        const invitedMember = page.getByRole('listitem').filter({ hasText: 'External hiring reviewer' });
        await invitedMember.getByRole('button', { name: 'Edit access' }).click();
        await page.getByRole('combobox', { name: 'Membership status' }).selectOption('inactive');
        const revoked = responseFor(page, 'PATCH', `/api/v1/employer/team/${membership.id}`);
        await page.getByRole('button', { name: 'Save membership', exact: true }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Save membership', exact: true }).click();
        expect((await jsonFrom(await revoked)).data.active).toBe(false);
        await expect(invitedMember.getByText('(Inactive)', { exact: true })).toBeVisible();

        const denied = responseFor(member, 'GET', '/api/v1/employer/jobs');
        await member.goto(`/employer/jobs?company_id=${companyId}`);
        expect((await denied).status()).toBe(403);
        await expect(member.getByText('You do not have access to this company.')).toBeVisible();
        await expect(assigned).toHaveCount(0);
        await expect(member.getByRole('link', { name: /create vacancy|post a job/i })).toHaveCount(0);
        expect((await audienceGet(member, `/api/v1/employer/jobs?company_id=${companyId}`)).status()).toBe(403);

        await invitedMember.getByRole('button', { name: 'Edit access' }).click();
        await page.getByRole('combobox', { name: 'Role', exact: true }).selectOption('company_administrator');
        await page.getByRole('combobox', { name: 'Membership status' }).selectOption('active');
        const promoted = responseFor(page, 'PATCH', `/api/v1/employer/team/${membership.id}`);
        await page.getByRole('button', { name: 'Save membership', exact: true }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Save membership', exact: true }).click();
        expect((await jsonFrom(await promoted)).data.role).toBe('company_administrator');

        await invitedMember.getByRole('button', { name: 'Transfer ownership', exact: true }).click();
        const transfer = page.getByRole('alertdialog', { name: 'Transfer ownership', exact: true });
        await expect(transfer).toContainText('Asta Recruiter');
        const transferred = responseFor(page, 'POST', '/api/v1/employer/team/ownership');
        await transfer.getByRole('button', { name: 'Transfer ownership', exact: true }).click();
        expect((await transferred).status()).toBe(204);
        await expect(page).toHaveURL(/\/employer$/);

        await member.goto(`/employer/team?company_id=${companyId}`);
        await expect(member.getByText('Asta Recruiter', { exact: true }).first()).toBeVisible();
        const team = await jsonFrom(await audienceGet(member, `/api/v1/employer/team?company_id=${companyId}`));
        expect(team.owner.user.id).toBe(account.id);
        await expect(member.getByText('Ownership transferred', { exact: true })).toBeVisible();

    } finally {
        await memberContext.close();
    }
});
