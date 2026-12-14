import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow, waitForContentArrival } from './helpers';
import { matchesPage } from './page-address';

test('a candidate filters unread notices by URL and clears their unread count on mobile', async ({ page, browser, baseURL }) => {
    const subjects = ['Review the candidate account', 'Prepare for your next application'];
    await signIn(page, 'admin', '/admin/users');
    const filters = page.getByTestId('data-table');
    await filters.getByRole('searchbox', { name: 'Search', exact: true }).fill('seeker@example.com');
    await filters.getByRole('button', { name: 'Apply filters', exact: true }).click();
    const account = page.getByRole('row').filter({ has: page.getByRole('cell', { name: 'seeker@example.com', exact: true }) });
    await account.getByRole('button', { name: 'Open', exact: true }).click();
    const details = page.getByRole('dialog', { name: 'Test Seeker' });
    for (const [index, subject] of subjects.entries()) {
        await details.getByRole('combobox', { name: 'Action', exact: true }).selectOption('notify');
        await details.getByRole('combobox', { name: 'Category', exact: true }).selectOption(index ? 'security' : 'system');
        await details.getByRole('textbox', { name: 'Title', exact: true }).fill(subject);
        await details.getByRole('textbox', { name: 'Message', exact: true }).fill('Open your Portal Fixture workspace to review this notice.');
        const sent = page.waitForResponse(response => response.request().method() === 'PATCH' && /\/api\/v1\/admin\/users\/\d+$/.test(response.url()));
        await details.getByRole('button', { name: 'Apply action' }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Send notification', exact: true }).click();
        expect((await sent).status()).toBe(200);
        await expect(details.getByText('Change saved.', { exact: true })).toBeVisible();
    }

    const candidate = await browser.newContext({ baseURL, viewport: { width: 320, height: 800 } });
    try {
        const inbox = await candidate.newPage();
        await signIn(inbox, 'seeker', '/candidate/notifications');
        const bell = inbox.getByTestId('notification-bell');
        await expect(bell).toHaveAccessibleName('Unread notifications: 2');
        await bell.press('Enter');
        const dropdown = inbox.getByTestId('notification-dropdown');
        await expect(dropdown.getByRole('heading', { name: subjects[0], exact: true })).toBeVisible();
        const placement = await dropdown.boundingBox();
        expect(placement.x).toBeGreaterThanOrEqual(0);
        expect(placement.x + placement.width).toBeLessThanOrEqual(320);
        await inbox.keyboard.press('Escape');
        await expect(dropdown).toHaveCount(0);
        await expect(bell).toBeFocused();
        const category = inbox.getByRole('combobox', { name: 'Category' });
        await category.selectOption('messages');
        await expect(inbox).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('category') === 'messages'));
        await expect(inbox.getByText('No notifications', { exact: true })).toBeVisible();
        const allCategories = inbox.getByRole('button', { name: 'Mark all as read', exact: true });
        await allCategories.click();
        const warning = inbox.getByRole('alertdialog');
        await expect(warning).toHaveAccessibleDescription(/all categories and on all pages/);
        await expect(warning.getByRole('button', { name: 'Cancel' })).toBeFocused();
        await inbox.keyboard.press('Escape');
        await expect(allCategories).toBeFocused();
        await expect(bell).toHaveAccessibleName('Unread notifications: 2');
        await category.selectOption('');
        const unread = inbox.getByRole('link', { name: 'Unread notifications', exact: true });
        await unread.click();
        await expect(inbox).toHaveURL('/candidate/notifications/_/unread/1');
        await inbox.reload();
        await expect(unread).toHaveAttribute('aria-current', 'page');
        const item = (subject) => inbox.getByRole('listitem').filter({ has: inbox.getByRole('heading', { name: subject, exact: true }) });
        await item(subjects[0]).getByRole('button', { name: 'Mark as read', exact: true }).click();
        await expect(item(subjects[0])).toHaveCount(0);
        await expect(inbox.getByRole('navigation', { name: 'Notifications', exact: true })).toBeFocused();
        await expect(item(subjects[1])).toBeVisible();

        const markAll = inbox.getByRole('button', { name: 'Mark all as read', exact: true });
        const readAllPath = '**/api/v1/candidate/notifications/read-all';
        await inbox.route(readAllPath, route => route.fulfill({ status: 503, json: {} }));
        await markAll.click();
        await expect(inbox.getByRole('alert').getByText('The change could not be saved.', { exact: true })).toBeVisible();
        await expect(item(subjects[1])).toBeVisible();
        await inbox.unroute(readAllPath);

        const updated = inbox.waitForResponse(response => response.request().method() === 'PATCH' && response.url().endsWith('/api/v1/candidate/notifications/read-all'));
        await markAll.click();
        expect(await (await updated).json()).toEqual({ data: { read: true } });
        await expect(inbox.getByText('No unread notifications', { exact: true })).toBeVisible();
        await expect(inbox.getByText('All notifications marked as read.', { exact: true })).toBeVisible();
        await expect(inbox.getByRole('button', { name: 'Unread notifications: 0', exact: true })).toBeVisible();
        await inbox.getByRole('button', { name: 'All notifications', exact: true }).click();
        await expect(inbox).toHaveURL(/\/candidate\/notifications$/);
        await expect(item(subjects[0])).toBeVisible();
        await expect(item(subjects[1]).getByRole('button', { name: 'Mark as read', exact: true })).toHaveCount(0);
        await expect(item(subjects[1]).getByRole('link', { name: subjects[1], exact: true })).toHaveAttribute('href', '/account/security');

        expect(await horizontalOverflow(inbox)).toBe(0);
        await waitForContentArrival(inbox);
        const accessibility = await new AxeBuilder({ page: inbox }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(accessibility.violations).toEqual([]);
        await inbox.getByRole('main').getByRole('link', { name: 'Notification settings' }).click();
        const inApp = inbox.getByRole('group', { name: 'In-app notifications' });
        const digest = inbox.getByRole('combobox', { name: 'Saved search emails', exact: true });
        await expect(digest).toHaveValue('off');
        await digest.selectOption('daily');
        await inApp.getByRole('checkbox', { name: 'System', exact: true }).uncheck();
        await inbox.getByRole('button', { name: 'Save notifications', exact: true }).click();
        await expect(inbox.getByText('Notification settings saved.', { exact: true })).toBeVisible();
        await inbox.reload();
        await expect(digest).toHaveValue('daily');
        await expect(inApp.getByRole('checkbox', { name: 'System', exact: true })).not.toBeChecked();
        await inbox.goto('/candidate/notifications');
        await expect(item(subjects[1])).toBeVisible();
        await expect(item(subjects[0])).toHaveCount(0);

    } finally {
        await candidate.close();
    }
});
