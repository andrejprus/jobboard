import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';

test.use({ serviceWorkers: 'block' });

const policies = [
    ['privacy', 'Privacy policy', 'privacy'],
    ['terms', 'Portal Fixture terms of use', 'general'],
    ['cookies', 'Cookie settings', 'privacy'],
    ['accessibility', 'Accessibility statement', 'accessibility'],
];
const desktop = { width: 1440, height: 900 };
const phone = { width: 320, height: 800 };
const privacyEndpoint = '**/api/v1/public/content/privacy?*';

// A direct document contains its published revision. In-app navigation exercises the API.
async function openPrivacyFromDirectory(page) {
    await page.goto('/terms');
    await page.locator('main#main .policy-directory a[href="/privacy"]').click();
    await expect(page).toHaveURL('/privacy');
}

async function checkReadingLayout(page) {
    expect(await horizontalOverflow(page)).toBe(0);
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
}

test('policy directory opens each publication with its own sections and contact category', async ({ page }) => {
    await page.setViewportSize(desktop);
    await page.goto('/privacy');
    const main = page.getByRole('main');
    const directory = main.locator('.policy-directory');
    for (const [slug, title, category] of policies) {
        if (slug !== 'privacy') await directory.locator(`a[href="/${slug}"]`).press('Enter');
        await expect(page).toHaveURL('/' + slug);
        await expect(main.locator('h1#legal-document-title')).toHaveText(title);
        await expect(directory.locator('a[aria-current="page"]')).toHaveAttribute('href', '/' + slug);
        for (const [destination] of policies) {
            await expect(directory.locator(`a[href="/${destination}"]`)).toBeVisible();
        }
        await expect(main.getByRole('link', { name: 'Contact us' })).toHaveAttribute('href', '/contact/_/category/' + category);
        const response = await page.request.get('/api/v1/public/content/' + slug + '?locale=en');
        expect(response.ok()).toBe(true);
        const { data } = await response.json();
        const sections = data.body_document.content.filter(node => node.type === 'heading')
            .map(node => node.content.map(part => part.text).join(''));
        expect(sections.length).toBeGreaterThan(0);
        await expect(main.locator('.policy-reader .rich-text :is(h2,h3)')).toHaveText(sections);
        await expect(main.locator('.policy-contents').getByRole('button')).toContainText(sections);
        await checkReadingLayout(page);
        await page.setViewportSize(phone);
        await expect(directory.locator('a[aria-current="page"]')).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);
        await page.setViewportSize(desktop);
    }
    await main.getByRole('link', { name: 'Contact us' }).press('Enter');
    await expect(page.getByRole('combobox', { name: 'Category' })).toContainText('Accessibility');
});

test('keyboard navigation focuses the chosen heading after resizing between desktop and phone', async ({ page }) => {
    const heading = (level, text) => ({ type: 'heading', attrs: { level }, content: [{ type: 'text', text }] });
    const paragraph = { type: 'paragraph', content: [{ type: 'text', text: 'Privacy controls for job seekers. '.repeat(24) }] };
    await page.route(privacyEndpoint, route => route.fulfill({ json: { data: {
        title: 'Privacy controls', locale: 'en',
        body_document: { type: 'doc', content: [
            heading(2, 'Profile settings'), paragraph, heading(3, 'Visibility'), paragraph,
            heading(2, 'Application settings'), paragraph, heading(3, 'Visibility'), paragraph,
        ] },
    } } }));
    await page.setViewportSize(desktop);
    await openPrivacyFromDirectory(page);
    const main = page.getByRole('main');
    const contents = main.locator('.policy-contents');
    const reader = main.locator('.policy-reader .rich-text');
    await contents.getByRole('button', { name: /Application settings/ }).press('Enter');
    await expect(reader.getByRole('heading', { name: 'Application settings', level: 2 })).toBeFocused();
    await page.setViewportSize(phone);
    await expect(contents.getByRole('button')).toHaveCount(0);
    await contents.locator('summary').press('Enter');
    const duplicates = contents.getByRole('button', { name: /Visibility/ });
    await expect(duplicates).toHaveCount(2);
    await checkReadingLayout(page);
    await duplicates.nth(1).press('Space');
    const target = reader.getByRole('heading', { name: 'Visibility', level: 3 }).nth(1);
    await expect(target).toBeFocused();
    await expect(target).toBeInViewport();
    await expect(contents.getByRole('button')).toHaveCount(0);
    await main.getByRole('button', { name: 'Back to top' }).press('Enter');
    await expect(main.locator('#legal-document-title')).toBeFocused();
    await page.setViewportSize(desktop);
    await contents.getByRole('button', { name: /Profile settings/ }).press('Enter');
    await expect(reader.getByRole('heading', { name: 'Profile settings', level: 2 })).toBeFocused();
});

test('cookies preferences persist after keyboard submission, resizing and reload', async ({ page }) => {
    await page.setViewportSize(phone);
    await page.goto('/cookies');
    const remember = page.getByRole('checkbox', { name: 'Remember my language on this device' });
    const save = page.getByRole('button', { name: 'Save preferences' });
    await expect(remember).toBeChecked();
    await remember.press('Space');
    await page.setViewportSize(desktop);
    await expect(remember).not.toBeChecked();
    await save.press('Enter');
    await expect(page.getByText('Preferences saved.', { exact: true })).toBeVisible();
    await page.reload();
    await expect(remember).not.toBeChecked();
    await page.setViewportSize(phone);
    await remember.press('Space');
    await save.press('Enter');
    await expect(page.getByText('Preferences saved.', { exact: true })).toBeVisible();
    await page.reload();
    await expect(remember).toBeChecked();
    await checkReadingLayout(page);
});

test('an unpublished or empty policy explains the fallback and keeps contact available', async ({ page }) => {
    await page.setViewportSize(phone);
    const main = page.getByRole('main');
    for (const response of [
        { status: 404, json: { message: 'Unavailable' } },
        { json: { data: { title: 'Empty', locale: 'en', body_document: { type: 'doc', content: [{ type: 'paragraph' }] } } } },
    ]) {
        await page.route(privacyEndpoint, route => route.fulfill(response));
        await openPrivacyFromDirectory(page);
        await expect(main.getByText(/The published document is unavailable/)).toBeVisible();
        await expect(main.getByText(/The platform uses account and profile information/)).toBeVisible();
        await expect(main.locator('.policy-contents')).toHaveCount(0);
        await expect(main.locator('a[href="/contact/_/category/privacy"]')).toBeVisible();
        await page.unroute(privacyEndpoint);
    }
});

test('retry replaces a failed request with the published document and its contents', async ({ page }) => {
    await page.setViewportSize(desktop);
    await page.route(privacyEndpoint, route => route.fulfill({ status: 503, json: { message: 'Unavailable' } }));
    await openPrivacyFromDirectory(page);
    const main = page.getByRole('main');
    const retry = main.getByRole('button', { name: 'Try again' });
    await expect(retry).toBeVisible();
    await expect(main.locator('.policy-contents')).toHaveCount(0);
    await page.unroute(privacyEndpoint);
    await retry.press('Enter');
    await expect(main.locator('.policy-reader .rich-text h2').first()).toBeVisible();
    await expect(main.locator('.policy-contents').getByRole('button').first()).toBeVisible();
    await expect(retry).toHaveCount(0);
});
