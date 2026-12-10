import { expect, test } from '@playwright/test';
import { signIn } from './helpers';

test('employer previews selected metrics and downloads a private recruitment report', async ({ page }) => {
    await signIn(page, 'employer', '/employer/reports');
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { name: 'Report builder' })).toBeVisible();
    await main.getByRole('combobox', { name: 'Group by' }).selectOption('job');
    const metrics = main.getByRole('group', { name: 'Metrics' });
    await expect(metrics.getByRole('checkbox', { name: 'Applications' })).toBeChecked();
    await metrics.getByRole('checkbox', { name: 'Hires', exact: true }).uncheck();
    await metrics.getByRole('checkbox', { name: 'Rejections', exact: true }).uncheck();
    await main.getByRole('combobox', { name: 'Group by' }).selectOption('summary');

    const requestedReport = (url) => new URL(url).pathname === '/api/v1/employer/reports';
    const [preview] = await Promise.all([
        page.waitForResponse(response => requestedReport(response.url())),
        main.getByRole('button', { name: 'Preview', exact: true }).click(),
    ]);
    expect(preview.ok()).toBe(true);
    expect(preview.headers()['cache-control']).toBe('no-store, private');
    const reportQuery = new URL(preview.url()).searchParams;
    expect(reportQuery.getAll('metrics[]')).toEqual(['applications']);
    await expect(main.getByRole('table').getByRole('cell', { name: 'Applications', exact: true })).toBeVisible();
    await expect(main.getByRole('table').getByRole('cell', { name: 'Hires', exact: true })).toHaveCount(0);

    const csv = main.getByRole('link', { name: 'Export CSV', exact: true });
    const [download] = await Promise.all([page.waitForEvent('download'), csv.click()]);
    expect(download.suggestedFilename()).toBe('recruitment-report.csv');
});
