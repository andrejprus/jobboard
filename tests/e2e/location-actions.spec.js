import { expect, test } from '@playwright/test';
import { chooseCountry, horizontalOverflow } from './helpers';

test.use({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });

test('location input actions clear the requested level on a phone without opening the list or submitting registration', async ({ page }, testInfo) => {
    const registrationRequests = [];
    page.on('request', (request) => {
        if (request.method() === 'POST' && /\/api\/v1\/auth\/register\/(candidate|employer)$/u.test(request.url())) {
            registrationRequests.push(request.url());
        }
    });
    await page.goto('/register/candidate?lang=en');
    const form = page.getByRole('main');
    const country = form.getByRole('combobox', { name: 'Your country', exact: true });
    const region = form.getByRole('combobox', { name: 'Region', exact: true });
    const city = form.getByRole('combobox', { name: 'City', exact: true });
    const clearCountry = form.getByRole('button', { name: 'Clear Your country', exact: true });
    const clearRegion = form.getByRole('button', { name: 'Clear Region', exact: true });
    const clearCity = form.getByRole('button', { name: 'Clear City', exact: true });
    const selectVilnius = async () => {
        await city.fill('Vilnius');
        await form.getByRole('listbox', { name: 'City', exact: true })
            .getByRole('option', { name: 'Vilnius City', exact: true }).click();
    };

    await expect(clearCountry).toHaveCount(0);
    await chooseCountry(page, 'Your country', 'Lithuania');
    await chooseCountry(page, 'Region', 'Vilnius County');
    await selectVilnius();
    await expect(clearCity).toHaveAttribute('type', 'button');
    await expect.poll(async () => (await clearCity.boundingBox()).height).toBeGreaterThanOrEqual(44);
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('location-actions-390.png') });

    await clearCity.press('Enter');
    await expect(city).toHaveValue('');
    await expect(city).toBeFocused();
    await expect(city).toHaveAttribute('aria-expanded', 'false');
    await expect(region).toHaveValue('Vilnius County');
    await expect(country).toHaveValue('Lithuania');

    await selectVilnius();
    await clearRegion.press('Space');
    await expect(region).toHaveValue('');
    await expect(region).toBeFocused();
    await expect(region).toHaveAttribute('aria-expanded', 'false');
    await expect(city).toHaveValue('');
    await expect(city).toBeDisabled();
    await expect(country).toHaveValue('Lithuania');

    await clearCountry.press('Enter');
    await expect(country).toHaveValue('');
    await expect(country).toBeFocused();
    await expect(country).toHaveAttribute('aria-expanded', 'false');
    await expect(region).toBeDisabled();
    await expect(city).toBeDisabled();
    await expect(clearCountry.or(clearRegion).or(clearCity)).toHaveCount(0);
    expect(await horizontalOverflow(page)).toBe(0);

    await page.goto('/register/employer?lang=en');
    await chooseCountry(page, 'Your country', 'Lithuania');
    await clearCountry.press('Enter');
    await expect(country).toBeFocused();
    expect(await country.evaluate((input) => input.validity.valueMissing)).toBe(true);
    expect(registrationRequests).toEqual([]);
});
