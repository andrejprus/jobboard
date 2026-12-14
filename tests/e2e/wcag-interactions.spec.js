import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow } from './helpers';

test('skip navigation and the mobile dialog keep logical focus order and visible destinations', async ({ page, browserName }) => {
    await page.setViewportSize({ width: 390, height: 720 });
    await page.goto('/login');
    const skip = page.getByRole('link', { name: 'Skip to main content' });
    await expect(skip).toBeAttached();
    await page.keyboard.press(browserName === 'webkit' && process.platform === 'darwin' ? 'Alt+Tab' : 'Tab');
    await expect(skip).toBeFocused();
    await expect(skip).toHaveCSS('outline-style', 'solid');
    await page.keyboard.press('Enter');
    const main = page.getByRole('main');
    await expect(main).toBeFocused();
    for (const link of await main.locator('.ui-breadcrumbs a').all()) {
        await page.keyboard.press(browserName === 'webkit' && process.platform === 'darwin' ? 'Alt+Tab' : 'Tab');
        await expect(link).toBeFocused();
    }
    await page.keyboard.press('Tab');
    await expect(page.getByLabel('Email address')).toBeFocused();

    const opener = page.getByRole('button', { name: 'Open main menu' });
    await opener.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Main menu' });
    const close = dialog.getByRole('button', { name: 'Close menu' });
    await expect(close).toBeFocused();
    await page.keyboard.press('Shift+Tab');
    await expect.poll(() => dialog.evaluate((element) => element.contains(document.activeElement))).toBe(true);
    await page.keyboard.press('Tab');
    await expect(close).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(opener).toBeFocused();
});

test('server errors keep the field, hint, name and entered value together', async ({ page }) => {
    await page.goto('/contact');
    const email = page.getByRole('textbox', { name: 'Email address' });
    const name = page.getByRole('textbox', { name: 'Name', exact: true });
    await name.fill('Accessible fixture');
    await email.fill('fixture@example.test');
    await page.getByRole('combobox', { name: 'Category', exact: true }).selectOption('general');
    await page.getByRole('textbox', { name: 'Subject', exact: true }).fill('Accessibility feedback');
    await page.getByRole('textbox', { name: 'Message', exact: true }).fill('Synthetic feedback about the hiring workflow.');
    await page.locator('input[name="privacy_accepted"]').check();
    await page.route('**/api/v1/public/contact', (route) => route.fulfill({ status: 422, json: {
        message: 'Please check the form.',
        errors: { email: ['Check this email address.'] },
    } }));
    await page.getByRole('button', { name: 'Send Message', exact: true }).press('Enter');
    await expect(email).toBeFocused();
    await expect(email).toHaveAttribute('aria-invalid', 'true');
    await expect(email).toHaveAccessibleName('Email address');
    await expect(email).toHaveValue('fixture@example.test');
    await expect(email).toHaveAccessibleDescription(/Check this email address.*reply/i);
    await expect(page.getByRole('alert').filter({ hasText: 'Please check the form.' })).toBeVisible();
});

test('a keyboard page transition moves focus to the new main region', async ({ page }) => {
    await page.goto('/');
    const navigation = page.getByRole('navigation', { name: 'Global' });
    await navigation.getByRole('link', { name: 'Find Jobs', exact: true }).press('Enter');
    await expect(page).toHaveURL('/jobs');
    const main = page.getByRole('main');
    await expect(main).toBeFocused();
    await page.keyboard.press('Tab');
    await expect.poll(() => main.evaluate((element) => element.contains(document.activeElement))).toBe(true);
});

test('the mobile dock leaves keyboard-focused form controls exposed', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 440 });
    await signIn(page, 'seeker', '/candidate/profile');
    const main = page.getByRole('main');
    const dock = page.getByTestId('bottom-bar');
    await expect(dock).toBeVisible();
    await expect(main.locator('#candidate-profile-first_name')).toBeVisible();
    await main.focus();

    let visited = 0;
    for (let index = 0; index < 20; index++) {
        await page.keyboard.press('Tab');
        const measure = () => main.evaluate((element) => {
            const focus = document.activeElement;
            if (!element.contains(focus)) return null;
            const rect = focus.getBoundingClientRect();
            const top = Math.max(0, rect.top);
            const bottom = Math.min(innerHeight, rect.bottom);
            const left = Math.max(0, rect.left);
            const right = Math.min(innerWidth, rect.right);
            const exposed = bottom > top && right > left && [top + 1, (top + bottom) / 2, bottom - 1]
                .some((y) => focus.contains(document.elementFromPoint((left + right) / 2, y)));
            return { exposed, control: focus.getAttribute('aria-label') ?? (focus.textContent.trim() || focus.id) };
        });
        const result = await measure();
        if (result) {
            visited++;
            await expect.soft.poll(async () => (await measure())?.exposed, {
                message: result.control || `Tab ${index + 1}`, timeout: 600,
            }).toBe(true);
        }
    }
    expect(visited).toBeGreaterThan(5);
});

test('calendar, charts and forms remain readable with text enlargement and reduced motion', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.route(/\/api\/v1\/employer\/analytics(?:\?|$)/u, async (route) => {
        const response = await route.fetch();
        const body = await response.json();
        body.data.trend = [{ label: 'December 2026', applications: 8 }];
        await route.fulfill({ response, json: body });
    });
    await signIn(page, 'employer', '/employer/analytics');
    const chart = page.getByTestId('bar-chart').first();
    await expect(chart).toBeVisible();
    const alternative = chart.getByText('Show data table', { exact: true });
    await expect(alternative).toBeVisible();
    await alternative.press('Enter');
    await expect(chart.getByRole('table')).toBeVisible();
    await expect(chart.getByRole('table')).toHaveAccessibleName(/data table/i);
    await expect(chart.getByRole('cell', { name: '8' })).toBeVisible();

    await page.goto('/employer/calendar');
    await expect(page.getByRole('grid')).toBeVisible();
    const heading = page.getByRole('main').getByRole('heading', { level: 1 });
    const font = await heading.evaluate((element) => parseFloat(getComputedStyle(element).fontSize));
    await page.setViewportSize({ width: 640, height: 760 });
    await page.addStyleTag({ content: 'html { font-size: 200%; }' });
    expect(await heading.evaluate((element) => parseFloat(getComputedStyle(element).fontSize))).toBeGreaterThanOrEqual(font * 1.65);
    expect(await horizontalOverflow(page)).toBe(0);
    await expect(page.getByRole('grid')).toBeVisible();
});
