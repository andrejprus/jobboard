import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

const path = '/api/v1/admin/translation-workspace/provider-settings/deepl';
const key = 'synthetic-browser-credential:fx';
const replacement = 'synthetic-browser-replacement:fx';

function settingsResponse(page, method, suffix = '') {
    return page.waitForResponse((response) => new URL(response.url()).pathname === path + suffix && response.request().method() === method);
}

async function state(response) {
    expect(response.ok()).toBe(true);
    expect(await response.text()).not.toContain(key);
    expect(await response.text()).not.toContain(replacement);
    return (await response.json()).data;
}

test('stores, replaces, disables, removes and restores a masked DeepL credential from the settings dialog', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', '/admin/translations');
    const initialRequest = settingsResponse(page, 'GET');
    await page.getByRole('button', { name: 'Translation provider settings', exact: true }).click();
    const initial = await state(await initialRequest);
    const settings = page.getByRole('dialog', { name: 'Translation provider settings' });
    const secret = settings.getByLabel('DeepL authentication key', { exact: true });
    const enabled = settings.getByRole('checkbox', { name: 'Enable DeepL' });
    const save = settings.getByRole('button', { name: 'Save settings', exact: true });
    await expect(secret).toHaveAttribute('type', 'password');
    await expect(secret).toHaveValue('');
    await enabled.check();
    await secret.fill(key);
    let next = settingsResponse(page, 'PUT');
    await save.click();
    expect(await state(await next)).toMatchObject({ enabled: true, configured: true, has_stored_key: true, uses_environment: false });
    await expect(secret).toHaveValue('');
    await expect(settings.getByText('Stored credential')).toBeVisible();

    await secret.fill(replacement);
    await enabled.uncheck();
    next = settingsResponse(page, 'PUT');
    await save.click();
    expect(await state(await next)).toMatchObject({ enabled: false, configured: true, has_stored_key: true });
    await expect(secret).toHaveValue('');

    await settings.getByRole('button', { name: 'Remove stored key', exact: true }).click();
    let confirm = page.getByRole('alertdialog', { name: 'Remove stored key' });
    next = settingsResponse(page, 'DELETE');
    await confirm.getByRole('button', { name: 'Confirm', exact: true }).click();
    expect(await state(await next)).toMatchObject({ enabled: false, configured: false, has_stored_key: false, uses_environment: false });
    await expect(settings.getByText('No credential')).toBeVisible();
    await expect(settings.getByRole('button', { name: 'Remove stored key', exact: true })).not.toBeVisible();

    await settings.getByRole('button', { name: 'Restore environment settings', exact: true }).click();
    confirm = page.getByRole('alertdialog', { name: 'Restore environment settings' });
    next = settingsResponse(page, 'POST', '/restore-environment');
    await confirm.getByRole('button', { name: 'Confirm', exact: true }).click();
    expect(await state(await next)).toMatchObject({ enabled: initial.enabled, configured: initial.configured, has_stored_key: false, uses_environment: true });
    await expect(secret).toHaveValue('');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
    const audit = await new AxeBuilder({ page }).include('#translation-provider-settings')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(audit.violations).toEqual([]);
});
