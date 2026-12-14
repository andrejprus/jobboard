import { readdirSync, readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, signIn, horizontalOverflow, selectInterfaceLanguage } from './helpers';

const catalogs = new URL('../../resources/js/localization/locales/', import.meta.url);

test('contact offers actionable help and counts the message at 320 pixels', async ({ page, browserName }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/contact');
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { name: 'Write to us' })).toBeVisible();
    await expect(main.getByRole('heading', { name: 'Find help faster' })).toBeVisible();
    const message = main.getByRole('textbox', { name: 'Message', exact: true });
    await expect(message).toHaveAccessibleDescription(/If it concerns a vacancy, include its link/);
    await expect(message).toHaveAttribute('maxlength', '10000');
    await expect(main.getByText('0 / 10,000 characters')).toBeVisible();
    await message.fill('Test message');
    await expect(main.getByText('12 / 10,000 characters')).toBeVisible();
    await expect(main.getByRole('link', { name: 'Frequently asked questions' })).toHaveAttribute('href', '/faq');
    await expect(main.getByRole('link', { name: 'Forgot password?' })).toHaveAttribute('href', '/forgot-password');
    await expect(main.getByRole('link', { name: 'Find Jobs' })).toHaveAttribute('href', '/jobs');
    await expect(main.getByRole('link', { name: 'Privacy policy' })).toHaveAttribute('href', '/privacy');
    const axe = new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']);
    if (browserName === 'firefox') axe.setLegacyMode();
    const audit = await axe.analyze();
    expect(audit.violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('contact pre-fills editable reply details for a signed-in visitor', async ({ page }) => {
    await signIn(page, 'seeker', '/contact');
    const account = await currentAccount(page);
    const main = page.getByRole('main');
    await expect(main.getByRole('textbox', { name: 'Name', exact: true })).toHaveValue(account.name);
    const email = main.getByRole('textbox', { name: 'Email address', exact: true });
    await expect(email).toHaveValue(account.email);
    await email.fill('different-reply@example.test');
    await expect(email).toHaveValue('different-reply@example.test');
    await expect(main.getByRole('link', { name: 'Account security' })).toHaveAttribute('href', '/account/security');
});

test('contact uses the selected language without clearing the draft', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/contact');
    const main = page.getByRole('main');
    const switcher = page.getByRole('banner').getByTestId('interface-language');
    const message = main.locator('#contact-message');
    await message.fill('Contact fixture draft');
    for (const file of readdirSync(catalogs).filter((entry) => entry.endsWith('.json'))) {
        const locale = file.slice(0, -5);
        const copy = JSON.parse(readFileSync(new URL(file, catalogs), 'utf8'));
        await selectInterfaceLanguage(switcher, locale);
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
        await expect(main.getByRole('heading', { name: copy['public.contact.formTitle'], exact: true })).toBeVisible();
        await expect(main.getByRole('heading', { name: copy['public.contact.quickHelp'], exact: true })).toBeVisible();
        await expect(main.getByText(copy['public.contact.replyEmail'], { exact: true })).toBeVisible();
        await expect(message).toHaveValue('Contact fixture draft');
        expect(await horizontalOverflow(page), locale).toBe(0);
    }
});

test('the help directory connects support, accessible contact guidance and documents', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/contact?category=accessibility');
    const main = page.getByRole('main');
    await expect(main.getByRole('combobox', { name: 'Category' })).toContainText('Accessibility');
    await expect(main.getByRole('textbox', { name: 'Message', exact: true })).toHaveAccessibleDescription(/assistive technology/);
    await main.getByRole('link', { name: 'Help center' }).press('Enter');
    await expect(main.getByRole('heading', { name: 'Help center', level: 1 })).toBeVisible();
    for (const [label, href] of [
        ['Frequently asked questions', '/faq'], ['Contact Us', '/contact'], ['Report content', '/report-content'],
        ['Accessibility statement', '/accessibility'], ['Privacy policy', '/privacy'], ['Terms of use', '/terms'],
        ['Cookie settings', '/cookies'],
    ]) {
        const action = main.getByRole('link', { name: label, exact: true });
        await expect(action).toHaveAttribute('href', href);
        await expect(action.locator('svg').first()).toBeVisible();
    }
    for (const width of [1440, 768, 320]) {
        await page.setViewportSize({ width, height: 900 });
        expect(await horizontalOverflow(page)).toBe(0);
    }
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    await main.getByRole('link', { name: 'Report content' }).press('Enter');
    await expect(main.getByRole('combobox', { name: 'Category' })).toContainText('Report content');
    await expect(main.locator('header').getByRole('link', { name: 'Help center' })).toHaveAttribute('href', '/help');
    expect(await horizontalOverflow(page)).toBe(0);
});
