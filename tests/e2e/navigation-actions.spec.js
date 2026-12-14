import { expect, test } from '@playwright/test';
import { horizontalOverflow, selectInterfaceLanguage, signIn } from './helpers';

test.use({ serviceWorkers: 'block' });

async function expectAction(link, path) {
    await expect(link).toBeVisible();
    await expect(link).toHaveClass(/\bui-button\b/);
    await expect(link).toHaveAttribute('href', path);
    await expect(link.locator('svg.ui-icon[aria-hidden="true"]')).toBeVisible();
}

test('the Lithuanian job discovery actions keep keyboard access and native new-tab behavior', async ({ context, page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/?lang=lt');
    const main = page.locator('#main');
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');

    const categories = main.getByRole('link', { name: 'Darbo kategorijos', exact: true });
    await expectAction(categories, '/job-categories');
    const locations = main.getByRole('link', { name: 'Darbai pagal vietovę', exact: true });
    await expectAction(locations, '/job-locations');
    expect(await horizontalOverflow(page)).toBe(0);

    const opened = context.waitForEvent('page');
    await categories.click({ modifiers: ['ControlOrMeta'] });
    const related = await opened;
    await expect(related).toHaveURL(/\/job-categories(?:\/_\/|$)/);
    await related.close();
    await expect(page).toHaveURL('/_/lang/lt');

    await locations.focus();
    await expect(locations).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/job-locations(?:\/_\/|$)/);

    const changelog = page.getByRole('contentinfo').getByRole('link', { name: 'Pakeitimų istorija', exact: true });
    await expectAction(changelog, '/changelog');
    await expect(changelog).toHaveAttribute('lang', 'lt');
    await changelog.click();
    await expect(page).toHaveURL(/\/changelog$/);
    await expect(changelog).toHaveAttribute('aria-current', 'page');
});

test('candidate dashboard actions keep their accessible icon and destination', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate');
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'en');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    const dashboard = page.locator('#main');
    const applications = dashboard.getByRole('link', { name: 'All applications', exact: true });
    const searches = dashboard.getByRole('link', { name: 'Manage saved searches', exact: true });
    await expectAction(applications, '/candidate/applications');
    await expectAction(searches, '/candidate/saved-searches');
    await page.setViewportSize({ width: 320, height: 800 });
    await expect(page.getByTestId('back-to-site')).toBeHidden();
    expect(await horizontalOverflow(page)).toBe(0);
    await searches.focus();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/candidate\/saved-searches$/);
});
