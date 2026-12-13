import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

test.use({ viewport: { width: 390, height: 844 } });

async function choose(page, field, term, choice, multi = false) {
    const input = page.getByRole('combobox', { name: field, exact: true });
    await expect(input).toHaveAttribute('aria-autocomplete', 'list');
    await input.fill(term);
    const option = page.getByRole('option', { name: choice }).first();
    const flag = option.locator('img.ui-country-flag');
    await expect(flag).toHaveAttribute('src', /\/lt\.svg$/u);
    await expect.poll(() => flag.evaluate((img) => img.naturalWidth)).toBeGreaterThan(0);
    const label = (await option.innerText()).trim();
    if (field === 'Region') {
        await input.press('ArrowDown');
        await input.press('Enter');
    } else await option.click();
    if (multi) {
        const chip = page.locator('.form-chip').filter({ has: page.getByRole('button', { name: `Remove ${label}`, exact: true }) });
        await expect(chip.locator('img.ui-country-flag')).toHaveAttribute('src', /\/lt\.svg$/u);
        await expect(input).toHaveValue('');
    } else {
        const row = page.locator('.form-input-layout').filter({ has: input });
        await expect(row.locator('img.ui-country-flag')).toHaveAttribute('src', /\/lt\.svg$/u);
    }
}

test('country, region and city autocomplete render flags in results and selections', async ({ page }) => {
    await page.goto('/register/candidate?lang=en');
    await choose(page, 'Your country', 'Lith', /^Lithuania$/u);
    await choose(page, 'Region', 'Vilni', /^Vilnius County$/u);
    await choose(page, 'City', 'Vilni', /^Vilnius City$/u);
    await page.getByRole('button', { name: 'Clear Your country', exact: true }).click();
    await expect(page.getByRole('combobox', { name: 'City', exact: true })).toBeDisabled();
    const locations = page.locator('.form-input-layout').filter({ has: page.getByRole('combobox', { name: /^(Your country|Region|City)$/u }) });
    await expect(locations).toHaveCount(3);
    await expect(locations.locator('img.ui-country-flag')).toHaveCount(0);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('company city multiselect queries its region and keeps flags on selected chips during new searches', async ({ page }) => {
    await page.goto('/companies?lang=en');
    await choose(page, 'Country', 'Lith', /^Lithuania$/u);
    await choose(page, 'Region', 'Vilni', /^Vilnius County$/u);
    await page.getByRole('button', { name: 'More filters', exact: true }).click();
    const result = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return /\/regions\/\d+\/cities$/u.test(url.pathname) && url.searchParams.get('q') === 'Viln';
    });
    await choose(page, 'Settlements', 'Viln', /^Vilnius$/u, true);
    const response = await result;
    expect(response.ok()).toBe(true);
    const { data: [city] } = await response.json();
    await page.locator('#company-filter-cities').fill('other');
    await expect(page.locator('.form-chip').filter({ hasText: 'Vilnius' }).locator('img.ui-country-flag')).toBeVisible();
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Clear Region', exact: true }).click();
    await expect(page.locator('.form-chip').filter({ hasText: 'Vilnius' })).toHaveCount(0);
    expect(await horizontalOverflow(page)).toBe(0);

    await page.goto(`/companies?lang=en&region_id=${city.region_id}&city_ids=${city.id}`);
    await page.getByRole('button', { name: 'More filters', exact: true }).click();
    await expect(page.locator('.form-chip').filter({ hasText: 'Vilnius' }).locator('img.ui-country-flag')).toHaveAttribute('src', /\/lt\.svg$/u);
});

test('company registration and remote workplace fields support autocomplete with flags', async ({ page }) => {
    await signIn(page, 'employer', '/employer/company');
    await choose(page, 'Registration country', 'Lith', /^Lithuania$/u);
    await choose(page, 'Remote work countries', 'Lith', /^Lithuania$/u, true);
    await choose(page, 'Remote work regions', 'Vilni', /^Vilnius County$/u, true);
    expect(await horizontalOverflow(page)).toBe(0);
});
