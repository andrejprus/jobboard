import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';

const paragraph = (text) => ({ type: 'paragraph', content: [{ type: 'text', text }] });
const listItem = (text) => ({ type: 'listItem', content: [paragraph(text)] });
const userTextSpacing = `
    * { line-height: 1.5 !important; letter-spacing: .12em !important; word-spacing: .16em !important; }
    p { margin-block-end: 2em !important; }
`;

function typography(locator) {
    return locator.evaluate((element) => {
        const style = getComputedStyle(element);
        const rectangle = element.getBoundingClientRect();
        return {
            ratio: parseFloat(style.lineHeight) / parseFloat(style.fontSize),
            top: rectangle.top,
            bottom: rectangle.bottom,
        };
    });
}

test('reading text and lists have consistent spacing on narrow and wide pages', async ({ page }) => {
    await page.route('**/api/v1/public/content/privacy?*', (route) => route.fulfill({ json: { data: {
        title: 'Privacy spacing fixture',
        body_document: {
            type: 'doc',
            content: [
                paragraph('The first paragraph contains a sentence long enough to wrap on a narrow phone.'),
                paragraph('The second paragraph explains where people can change their privacy settings.'),
                { type: 'bulletList', content: [listItem('First privacy setting'), listItem('Second privacy setting')] },
            ],
        },
    } } }));

    for (const width of [320, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/changelog');
        const journal = page.getByRole('main');
        const entries = journal.locator('ol ul li');
        await expect(entries.first()).toBeVisible();
        const firstEntry = await typography(entries.nth(0));
        const secondEntry = await typography(entries.nth(1));
        expect(firstEntry.ratio).toBeGreaterThanOrEqual(1.64);
        expect(secondEntry.top - firstEntry.bottom).toBeGreaterThanOrEqual(12);
        expect((await typography(journal.getByRole('status'))).ratio).toBeGreaterThanOrEqual(1.5);

        const group = page.locator('footer .footer-group:has(a[href="/privacy"])');
        if (width === 320) await group.getByTestId('footer-group').click();
        await group.locator('a[href="/privacy"]').click();
        await expect(page.getByRole('heading', { name: 'Privacy spacing fixture' })).toBeVisible();
        const firstParagraph = await typography(page.getByText(/^The first paragraph/));
        const secondParagraph = await typography(page.getByText(/^The second paragraph/));
        expect(firstParagraph.ratio).toBeGreaterThanOrEqual(1.64);
        expect(secondParagraph.top - firstParagraph.bottom).toBeGreaterThanOrEqual(16);
        const firstItem = await typography(page.getByText('First privacy setting'));
        const secondItem = await typography(page.getByText('Second privacy setting'));
        expect(secondItem.top - firstItem.bottom).toBeGreaterThanOrEqual(8);
        expect(await horizontalOverflow(page)).toBe(0);

        await page.addStyleTag({ content: userTextSpacing });
        const spacedFirst = await typography(page.getByText(/^The first paragraph/));
        const spacedSecond = await typography(page.getByText(/^The second paragraph/));
        expect(spacedFirst.ratio).toBe(1.5);
        expect(spacedSecond.top - spacedFirst.bottom).toBeGreaterThanOrEqual(32);
        expect(await horizontalOverflow(page)).toBe(0);
    }
});

test('WCAG text spacing overrides preserve mobile changelog filtering and reflow', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/changelog');
    await page.addStyleTag({ content: userTextSpacing });

    const main = page.getByRole('main');
    const query = main.getByRole('searchbox', { name: 'Paieškos žodžiai' });
    await expect(main.getByRole('heading', { level: 1 })).toBeVisible();
    await query.fill('zzzz-spacing-fixture');
    await query.press('Enter');
    await expect(main.getByRole('status')).toHaveText('Pakeitimų nerasta.');
    await main.getByRole('button', { name: 'Išvalyti filtrus' }).click();
    await expect(query).toBeFocused();
    await expect(main.locator('ol ul li').first()).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});
