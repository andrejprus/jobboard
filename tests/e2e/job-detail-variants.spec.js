import { expect, test } from '@playwright/test';
import { jsonFrom, publishFixtureVacancy } from './employer-helpers';
import { horizontalOverflow, sessionHeaders, signIn, selectInterfaceLanguage } from './helpers';

const salaryContract = { currency: 'EUR', period: 'monthly', basis: 'gross', visible: true };
const minimumDescription = 'Maintain recruitment tools and support their users';
const longPlace = 'Llanfairpwllgwyngyllgogerychwyrndrobwllllantysiliogogogoch';

test('public vacancy and card render each salary variant without overflow', async ({ browser, page }, testInfo) => {
    test.setTimeout(90_000);
    const longTitle = 'Infrastructure'.repeat(10);
    const variants = [
        { title: longTitle, salary: { ...salaryContract, min: '1500.25' }, labels: ['From', '1,500.25', 'EUR', 'Monthly', 'Gross'] },
        { title: 'Maximum salary acceptance', salary: { ...salaryContract, max: '2200.75', basis: 'net' }, labels: ['Up to', '2,200.75', 'EUR', 'Monthly', 'Net'], location: { city_name: longPlace } },
        { title: 'Salary range acceptance', salary: { ...salaryContract, min: '1700', max: '2500' }, labels: ['1,700', '2,500', 'EUR', 'Gross'] },
        { title: 'Negotiable salary acceptance', salary: { visible: true, negotiable: true }, labels: ['Negotiable salary'] },
        { title: 'Hidden salary acceptance', salary: { ...salaryContract, min: '6300', max: '7800', visible: false }, labels: [] },
        { title: 'No salary acceptance', salary: null, labels: [] },
    ];
    await signIn(page, 'employer', '/employer/jobs');
    const catalog = await jsonFrom(await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E'));
    const { data: { form: { location: office } } } = await jsonFrom(await page.request.get(`/api/v1/public/jobs/${catalog.data[0].slug}`));
    const { data: skills } = await jsonFrom(await page.request.get('/api/v1/public/references/skills?per_page=15'));
    expect(skills).toHaveLength(15);
    const skillIds = skills.map(({ id }) => id);
    const officeProfile = { work_format: 'onsite', location: office,
        required_skill_ids: skillIds.slice(0, 8), preferred_skill_ids: skillIds.slice(8) };
    const guest = await browser.newContext({ viewport: { width: 320, height: 568 }, locale: 'en-US' });
    try {
        const visitor = await guest.newPage();
        for (const { title, salary, labels, location } of variants) {
            const workplace = title === longTitle ? officeProfile : {};
            const job = await publishFixtureVacancy(page, title, { salary, location, ...workplace });
            const detail = await visitor.goto(`/jobs/${job.slug}`);
            expect(detail.status()).toBe(200);
            const header = visitor.getByTestId('job-detail-header');
            await expect(header.getByRole('heading', { level: 1, name: title, exact: true })).toBeVisible();
            if (location?.city_name) await expect(header.getByText(location.city_name, { exact: true })).toBeVisible();
            await expect(visitor.getByRole('heading', { level: 1 })).toHaveCount(1);
            const amount = visitor.getByTestId('job-salary');
            for (const label of labels) await expect(amount).toContainText(label);
            if (!labels.length) {
                await expect(amount).toHaveCount(0);
                await expect(visitor.getByRole('heading', { name: 'Salary and compensation' })).toHaveCount(0);
            }
            expect(await horizontalOverflow(visitor)).toBe(0);
            if (title === longTitle) {
                await expect(header.getByRole('heading', { level: 1 })).toHaveCSS('overflow-wrap', 'anywhere');
                await expect(header.getByText('On-site', { exact: true })).toBeVisible();
                await expect(header.getByText('Vilnius, Lithuania', { exact: true })).toBeVisible();
                const qualifications = visitor.getByRole('region', { name: 'Skills', exact: true });
                await expect(qualifications.getByRole('heading', { name: 'Required skills', exact: true })).toBeVisible();
                await expect(qualifications.getByRole('heading', { name: 'Preferred skills', exact: true })).toBeVisible();
                await expect(qualifications.getByRole('listitem')).toHaveCount(15);
                await visitor.screenshot({ path: testInfo.outputPath('long-vacancy-320.png'), animations: 'disabled' });
                await selectInterfaceLanguage(visitor.getByTestId('interface-language'), 'lt');
                await expect(visitor.locator('html')).toHaveAttribute('lang', 'lt');
                await expect(amount).toContainText('Nuo');
                await expect(amount).toContainText('1 500,25');
                await expect(amount).toContainText('Per mėnesį');
                await expect(amount).toContainText('Neatskaičius mokesčių');
                await selectInterfaceLanguage(visitor.getByTestId('interface-language'), 'en');
                await expect(visitor.locator('html')).toHaveAttribute('lang', 'en');
            }

            const search = new URLSearchParams({ q: title });
            await visitor.goto(`/jobs?${search}`);
            const card = visitor.getByRole('article').filter({ has: visitor.getByRole('heading', { name: title, exact: true }) });
            await expect(card).toBeVisible();
            const cardAmount = card.getByTestId('job-salary');
            for (const label of labels) await expect(cardAmount).toContainText(label);
            if (!labels.length) await expect(cardAmount).toHaveCount(0);
        }
    } finally {
        await guest.close();
    }
});

test('public vacancy keeps its external application and ordinary closed state', async ({ browser, page }) => {
    const title = 'External application acceptance';
    const external = 'https://careers.example.test/opportunities/infrastructure';
    await signIn(page, 'employer', '/employer/jobs');
    const job = await publishFixtureVacancy(page, title, {
        location: { remote_countries: ['LT'] },
        description: { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: minimumDescription }] }] },
        application: { method: 'external', external_url: external },
    });

    const guest = await browser.newContext({ viewport: { width: 390, height: 844 }, locale: 'en-US' });
    try {
        const visitor = await guest.newPage();
        await visitor.route(/\/api\/v1\/public\/company-media\//u, (route) => route.abort());
        const path = `/jobs/${job.slug}`;
        expect((await visitor.goto(path)).status()).toBe(200);
        await expect(visitor.getByTestId('description')).toHaveText(minimumDescription);
        const header = visitor.getByTestId('job-detail-header');
        await expect(header.getByText('Remote', { exact: true })).toBeVisible();
        await expect(header.locator('.ui-avatar > span')).toBeVisible();
        const company = header.locator('a[href^="/companies/"]');
        await expect(company).toBeVisible();
        const destination = await company.getAttribute('href');
        await company.click();
        await expect(visitor).toHaveURL(url => url.pathname === destination);
        await visitor.goBack();

        const apply = visitor.getByTestId('apply-panel');
        await expect(apply.getByRole('link', { name: 'Apply on the company website' })).toHaveAttribute('href', external);
        await expect(visitor.getByRole('heading', { name: 'Responsibilities' })).toHaveCount(0);
        await expect(visitor.getByRole('heading', { name: 'Salary and compensation' })).toHaveCount(0);

        const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
        const response = await page.request.post(`/api/v1/employer/jobs/${job.id}/actions`, {
            headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) }, data: { action: 'close' },
        });
        await jsonFrom(response);
        expect((await visitor.reload()).status()).toBe(200);
        await expect(visitor.getByRole('heading', { level: 1, name: title })).toBeVisible();
        await expect(apply.getByTestId('closed')).toBeVisible();
        await expect(apply.getByRole('link', { name: 'Apply on the company website' })).toHaveCount(0);
        await expect(visitor.locator('meta[name=robots]')).toHaveAttribute('content', 'noindex, follow');

        expect((await visitor.goto('/jobs/absent-vacancy-acceptance')).status()).toBe(404);
        await expect(visitor.getByRole('heading', { name: 'Job not found', exact: true })).toBeVisible();
        await visitor.getByRole('link', { name: 'Browse all jobs', exact: true }).click();
        await expect(visitor).toHaveURL(url => url.pathname === '/jobs');
    } finally {
        await guest.close();
    }
});
