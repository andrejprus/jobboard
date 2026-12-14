import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow, waitForContentArrival } from './helpers';

test('candidate dashboard links real saved searches and private cabinet pages on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await signIn(page, 'seeker', '/candidate');
    const main = page.getByRole('main');
    const searches = main.getByRole('region', { name: 'Saved searches', exact: true });

    await expect(main.getByRole('progressbar', { name: 'Profile completeness' })).toBeVisible();
    const activeMetrics = main.getByTestId('candidate-active-metrics');
    await expect(activeMetrics.getByRole('link', { name: /unread messages/i })).toHaveAttribute('href', '/candidate/messages');
    await expect(activeMetrics.getByRole('link', { name: /open offers/i })).toHaveCount(0);
    const introduction = main.getByRole('link', { name: 'Write a short introduction' });
    await expect(introduction).toHaveAttribute('href', '/candidate/profile/_/section/professional');
    await introduction.click();
    await expect(main.getByLabel('Professional headline')).toBeVisible();
    await page.goto('/candidate');
    await expect(searches.getByRole('link', { name: 'Infrastructure watch' })).toHaveAttribute('href', /\/candidate\/jobs\/_\/q\/Infrastructure%20Specialist%20E2E\/saved_search_id\/\d+$/);
    await expect(main.getByText('Resume checklist')).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
    await waitForContentArrival(page);
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);

    await main.getByRole('link', { name: 'View new jobs' }).click();
    await expect(page).toHaveURL('/candidate/saved-searches/matches');
    await expect(main.getByRole('heading', { name: 'Infrastructure Specialist E2E' })).toBeVisible();
    await main.getByTestId('page-actions').getByRole('link', { name: 'Saved searches', exact: true }).click();
    await expect(main.getByRole('heading', { name: 'Saved searches', exact: true })).toBeVisible();
    await main.getByRole('link', { name: 'Infrastructure watch' }).click();
    await expect(main.getByRole('searchbox', { name: 'Profession or skill' })).toHaveValue('Infrastructure Specialist E2E');

    await page.goto('/candidate');
    await main.getByRole('link', { name: 'Edit profile', exact: true }).click();
    await expect(page).toHaveURL('/candidate/profile/_/focus/identity');
    await expect(main.getByLabel('First name')).toBeFocused();

    for (const [path, title] of [
        ['applications', 'My applications'], ['favorites', 'Favorites'], ['resumes', 'My resumes'],
        ['notifications', 'Notifications'], ['settings', 'Account settings'],
    ]) {
        await page.goto(`/candidate/${path}`);
        await expect(main.getByRole('heading', { level: 1, name: title })).toBeVisible();
    }
});
