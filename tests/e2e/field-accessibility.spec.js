import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, expectPageReadyForContrast, horizontalOverflow } from './helpers';

async function checkLinks(page) {
    const broken = await page.locator('main [data-form-field]').evaluateAll(fields => {
        const ids = new Map();
        for (const { id } of document.querySelectorAll('[id]')) ids.set(id, (ids.get(id) ?? 0) + 1);
        const failures = [];
        for (const field of fields) {
            for (const control of field.querySelectorAll('input:not([type=hidden]), textarea, select, [role=textbox], label[for]')) {
                for (const attr of ['for', 'aria-labelledby', 'aria-describedby', 'aria-errormessage']) {
                    const refs = control.getAttribute(attr)?.trim().split(/\s+/u) ?? [];
                    if (new Set(refs).size !== refs.length || refs.some(id => ids.get(id) !== 1)) {
                        failures.push([field.dataset.formField, attr, refs]);
                    }
                }
            }
        }
        return failures;
    });
    expect(broken).toEqual([]);
}

test('field feedback keeps the label, guidance, count and error in sync without losing focus', async ({ page, hasTouch, browserName }) => {
    if (hasTouch) await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/contact');
    const control = page.locator('#contact-message');
    const field = page.locator('[data-form-field="message"]');
    const label = field.locator('label[for="contact-message"]');
    if (hasTouch) await label.tap();
    else await label.click();
    await expect(control).toBeFocused();
    await expect(control).toHaveAccessibleName('Message');
    await expect(field).toHaveAttribute('data-focused', '');
    await expect(control).not.toHaveAttribute('aria-invalid', 'true');
    await control.fill('hi');
    await expect(control).toHaveAttribute('aria-errormessage', 'contact-message-error');
    await expect(field).toHaveAttribute('data-invalid', '');
    await expect(field).toHaveAttribute('data-dirty', '');
    await expect(control).toHaveAccessibleDescription(/If it concerns.*10.*2 \/ 10,000/u);
    await checkLinks(page);
    if (browserName === 'chromium') {
        await expectPageReadyForContrast(page);
        const result = await new AxeBuilder({ page }).include('main form').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(result.violations).toEqual([]);
    }
    await control.fill('Please help with the application.');
    await expect(control).toBeFocused();
    await expect(control).not.toHaveAttribute('aria-errormessage');
    await expect(control).toHaveAttribute('aria-describedby', 'contact-message-description contact-message-count');
    await control.press('Tab');
    await expect(field).toHaveAttribute('data-touched', '');
    await expect(field).not.toHaveAttribute('data-focused');
    await checkLinks(page);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('registration keeps a newer edit and associates a delayed regional error only with its own picker', async ({ page }) => {
    await page.goto('/register/candidate');
    const email = page.locator('#email');
    const region = page.locator('#region_id');
    await page.locator('#first_name').fill('Alex');
    await page.locator('#last_name').fill('Smith');
    await email.fill('first@example.test');
    await chooseCountry(page, 'Your country', 'Lithuania');
    await expect(region).toBeEnabled();
    await page.getByLabel('Preferred language').selectOption('en');
    await page.locator('#password').fill('Candidate browser verification fixture');
    await page.locator('#password_confirmation').fill('Candidate browser verification fixture');
    await page.getByRole('checkbox', { name: /accept the Portal Fixture terms/i }).check();
    await checkLinks(page);
    const url = '**/api/v1/auth/register/candidate';
    const { promise, resolve } = Promise.withResolvers();
    await page.route(url, async route => {
        await promise;
        await route.fulfill({ status: 422, json: { error: { code: 'validation_failed', message: 'Review the form.',
            details: { email: ['Previous email unavailable'], region_id: ['Select another region'] } } } });
    });
    const sending = page.waitForRequest(url);
    await page.getByRole('button', { name: /create account/i }).click();
    await sending;
    try {
        await email.fill('second@example.test');
    } finally {
        resolve();
    }
    await expect(region).toHaveAttribute('aria-errormessage', 'region_id-error');
    await expect(region).toHaveAccessibleDescription(/Select another region/);
    await expect(page.locator('#country_code')).not.toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#city_id')).not.toHaveAttribute('aria-invalid', 'true');
    await expect(email).toBeFocused();
    await expect(email).toHaveValue('second@example.test');
    await expect(email).not.toHaveAttribute('aria-invalid', 'true');
    await expect(page.getByText('Previous email unavailable')).toHaveCount(0);
    await checkLinks(page);
    expect(await horizontalOverflow(page)).toBe(0);
});
