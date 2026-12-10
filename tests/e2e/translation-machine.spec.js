import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn } from './helpers';

test('runs a reviewed memory task from the translation workspace and resumes it after a reload', async ({ page }) => {
    await signIn(page, 'admin', '/admin/translations');
    const cookie = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const headers = { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(cookie.value) };
    const saveLanguage = await page.request.put('/api/v1/admin/languages/nl', { headers, data: { name: 'Nederlands', active: false } });
    expect(saveLanguage.ok()).toBe(true);

    const workspace = '/api/v1/admin/translation-workspace';
    const source = 'navigation.admin.applications';
    const target = 'navigation.employer.candidates';
    const payload = { locale: 'nl', key: source };
    const draft = await page.request.put(`${workspace}/drafts`, { headers, data: { ...payload, text: 'Sollicitaties', expected_revision: 0 } });
    expect(draft.ok()).toBe(true);
    for (const [action, expectedRevision] of [['review', 1], ['approve', 2]]) {
        const transition = await page.request.post(`${workspace}/${action}`, { headers, data: { ...payload, expected_revision: expectedRevision } });
        expect(transition.ok()).toBe(true);
    }

    await page.reload();
    await page.locator('#translation-language').selectOption('nl');
    await page.locator('#translation-search').fill(target);
    await page.getByRole('button', { name: 'Search', exact: true }).click();
    await page.getByRole('checkbox', { name: `Select translation for ${target}` }).check();
    await page.getByRole('button', { name: 'Translation tasks', exact: true }).click();
    let panel = page.getByRole('dialog', { name: 'Translation tasks' });
    await expect(panel.getByLabel('Provider')).toHaveValue('memory');
    await panel.getByRole('button', { name: 'Preview task' }).click();
    await expect(panel.getByRole('button', { name: 'Run next batch' })).toHaveCount(0);
    await panel.getByRole('button', { name: 'Confirm', exact: true }).click();
    await panel.getByRole('button', { name: 'Pause', exact: true }).click();
    await expect(panel.getByRole('button', { name: 'Resume', exact: true })).toBeVisible();

    await page.reload();
    await page.locator('#translation-language').selectOption('nl');
    await page.getByRole('button', { name: 'Translation tasks', exact: true }).click();
    panel = page.getByRole('dialog', { name: 'Translation tasks' });
    await panel.getByRole('button', { name: /Translation memory.+Paused/ }).click();
    await panel.getByRole('button', { name: 'Resume', exact: true }).click();
    await panel.getByRole('button', { name: 'Run next batch' }).click();
    await expect(panel.getByRole('button', { name: /Translation memory.+Completed/ })).toBeVisible();

    const rows = await page.request.get(`${workspace}?locale=nl&q=${target}`, { headers });
    const row = (await rows.json()).data.find(({ key }) => key === target);
    expect(row).toMatchObject({ status: 'machine_translated', source: 'translation_memory', text: 'Sollicitaties', published_text: null });
});
