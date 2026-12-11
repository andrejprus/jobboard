import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

test.use({ hasTouch: true });

test('administrator previews missing system settings and restores only the displayed records', async ({ page }, testInfo) => {
    await signIn(page, 'admin', '/admin/settings');
    const section = page.getByRole('region', { name: 'System data' });
    const check = section.getByRole('button', { name: 'Check installed records' });
    const preview = section.getByRole('button', { name: 'Preview missing settings' });
    const dialog = page.getByRole('alertdialog', { name: 'Restore missing system settings?' });
    const checkStatus = page.waitForResponse('**/api/v1/admin/system-data');
    await check.click();
    expect((await checkStatus).status()).toBe(200);

    const missingFixture = process.env.JOBBOARD_E2E_DATASET_SYNC === '1';
    const missing = missingFixture ? ['ui_home_companies'] : [];
    const previewResponse = page.waitForResponse('**/api/v1/admin/system-data/settings/preview');
    await preview.focus();
    await page.keyboard.press('Enter');
    const firstPreview = await previewResponse;
    expect(firstPreview.status()).toBe(200);
    expect((await firstPreview.json()).data).toMatchObject({ missing, inserted: [] });

    if (!missingFixture) {
        await expect(section.getByRole('status').filter({ hasText: 'All system settings are already installed.' })).toBeVisible();
        await expect(dialog).toHaveCount(0);
        return;
    }

    await expect(dialog.getByRole('listitem')).toHaveText('ui_home_companies');
    await expect(dialog.getByRole('button', { name: 'Cancel' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(preview).toBeFocused();

    await page.setViewportSize({ width: 320, height: 900 });
    await preview.tap();
    await expect(dialog.getByRole('listitem')).toHaveText('ui_home_companies');
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('preview-mobile.png'), fullPage: true });

    const sync = page.waitForResponse('**/api/v1/admin/system-data/settings/sync');
    await dialog.getByRole('button', { name: 'Restore settings' }).tap();
    const applied = await sync;
    expect(applied.status()).toBe(200);
    expect((await applied.json()).data).toMatchObject({ missing: [], inserted: ['ui_home_companies'] });
    await expect(section.getByRole('status').filter({ hasText: 'System settings restored (1).' })).toBeVisible();
    await expect(section.getByRole('status').filter({ hasText: 'All checked records are present.' })).toBeVisible();

    await page.reload();
    await expect(page.getByLabel('Maintenance banner')).toHaveValue('Dataset repair fixture');
    await check.tap();
    await expect(section.getByRole('status').filter({ hasText: 'All checked records are present.' })).toBeVisible();
    await preview.tap();
    await expect(section.getByRole('status').filter({ hasText: 'All system settings are already installed.' })).toBeVisible();
});
