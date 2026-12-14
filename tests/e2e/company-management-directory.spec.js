import { expect, test } from '@playwright/test';
import { horizontalOverflow, sessionHeaders, signIn } from './helpers';
import { matchesPage } from './page-address';

async function patchProfile(page, data) {
    const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const response = await page.request.patch('/api/v1/employer/company', {
        headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
        data,
    });
    expect(response.ok(), await response.text()).toBe(true);
}

test('published offices, candidate saved criteria and restricted visibility work on the normal pages', async ({ browser, page, baseURL }) => {
    await signIn(page, 'employer', '/employer');
    await patchProfile(page, {
        name: 'Baltic Prototype Browser',
        profile_visibility: 'public',
        tagline: 'Tools for public services',
        short_description: 'Learning plans for service teams',
        employee_count: 185,
        work_modes: ['remote', 'hybrid'],
        company_type: 'private_company',
        offices: [
            { name: 'Design studio visitors', location_type: 'headquarters', country_code: 'LT', street: 'Katedros aikštė',
                building_number: '1', latitude: 54.6858, longitude: 25.2878, is_public: true, is_active: true, is_headquarters: true },
            { name: 'Restricted staff lab', location_type: 'laboratory', country_code: 'LT', is_public: false, is_active: true },
        ],
    });
    const visitor = await browser.newContext({ baseURL, viewport: { width: 320, height: 850 } });
    try {
        const directory = await visitor.newPage();
        await signIn(directory, 'seeker', '/companies');
        await directory.goto('/companies?q=Baltic+Prototype&size_group=medium&work_mode=remote');
        const company = directory.getByTestId('company-directory-card').filter({ hasText: 'Baltic Prototype Browser' });
        await expect(company).toBeVisible();
        expect(await horizontalOverflow(directory)).toBe(0);
        await directory.getByRole('button', { name: 'Saved company searches' }).click();
        const dialog = directory.getByRole('dialog', { name: 'Saved company searches' });
        await dialog.getByRole('textbox').fill('Baltic remote teams');
        await dialog.getByRole('button', { name: 'Save search', exact: true }).click();
        await expect(dialog.getByRole('button', { name: 'Baltic remote teams', exact: true })).toBeVisible();
        await directory.keyboard.press('Escape');
        await directory.goto('/companies');
        await directory.getByRole('button', { name: 'Saved company searches' }).click();
        await dialog.getByRole('button', { name: 'Baltic remote teams', exact: true }).click();
        await expect(directory).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('size_group') === 'medium'));
        await expect(company).toBeVisible();
        await company.getByRole('link', { name: /Company profile/ }).click();
        await expect(directory.getByText('Tools for public services')).toBeVisible();
        const companyUrl = directory.url();
        const noJs = await browser.newContext({ baseURL, javaScriptEnabled: false });
        try {
            const html = await noJs.newPage();
            await html.goto('/companies?q=Baltic+Prototype&size_group=medium&work_mode=remote');
            await expect(html.getByRole('link', { name: 'Baltic Prototype Browser', exact: true })).toBeVisible();
            await expect(html.getByRole('link', { name: 'Tech Corp', exact: true })).toHaveCount(0);
            await html.goto(companyUrl);
            await expect(html.getByText('Design studio visitors')).toBeVisible();
            await expect(html.getByText('Restricted staff lab')).toHaveCount(0);
            const canonical = html.locator('link[rel=canonical]');
            await expect(canonical).toHaveCount(1);
            await expect(canonical).toHaveAttribute('href', new URL(new URL(companyUrl).pathname, baseURL).href);
        } finally {
            await noJs.close();
        }
        await directory.getByRole('tab', { name: 'Offices and locations' }).click();
        const office = directory.getByRole('tabpanel', { name: 'Offices and locations' });
        await expect(office.getByText('Design studio visitors')).toBeVisible();
        await expect(office.getByText('Restricted staff lab')).toHaveCount(0);
        await expect(office.getByRole('link', { name: 'Open map' })).toHaveAttribute('href', /54\.6858/);
        await patchProfile(page, { profile_visibility: 'private' });
        expect((await directory.goto(companyUrl)).status()).toBe(404);
    } finally {
        await visitor.close();
    }
});
