import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow, selectInterfaceLanguage, openInterfaceLanguages } from './helpers';

test('FAQ has a dedicated localized page reached from the footer and old links', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/contact');
    await expect(page.getByRole('main').getByRole('link', { name: 'Frequently asked questions' })).toHaveAttribute('href', '/faq');
    await page.getByRole('contentinfo').getByRole('link', { name: 'Frequently asked questions' }).click();
    await expect(page).toHaveURL('/faq');
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { level: 1, name: 'Frequently asked questions' })).toBeVisible();
    await expect(main.locator('.ui-accordion-trigger')).toHaveCount(30);
    const question = main.getByRole('button', { name: 'Can I browse without an account?' });
    await expect(question).toHaveCSS('text-align', 'start');
    await expect(question.locator('.faq-accordion__title')).toHaveCSS('text-align', 'start');
    await question.press('Enter');
    await expect(question).toHaveAttribute('aria-expanded', 'true');
    const answer = main.getByText('Public vacancies and company pages are available without signing in.');
    await expect(answer).toBeVisible();
    await expect(answer).toHaveCSS('text-align', 'start');
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
    const language = page.getByRole('banner').getByTestId('interface-language');
    const menu = await openInterfaceLanguages(language);
    for (const locale of await menu.getByRole('menuitemradio').evaluateAll((options) => options.map((option) => option.dataset.locale))) {
        const copy = JSON.parse(readFileSync(new URL(`../../resources/js/localization/locales/${locale}.json`, import.meta.url), 'utf8'));
        await selectInterfaceLanguage(language, locale);
        await expect(main.getByRole('heading', { level: 1, name: copy['navigation.footer.help'] })).toBeVisible();
        await expect(main.getByRole('button', { name: copy['home.faq.browseTitle'] })).toBeVisible();
        await expect(main.locator('.ui-accordion-trigger')).toHaveCount(30);
        await expect(main.getByRole('button', { name: copy['faq.entries.password.question'], exact: true })).toBeVisible();
    }
    await selectInterfaceLanguage(language, 'lt');
    await expect(main.getByRole('heading', { level: 1, name: 'Dažniausiai užduodami klausimai' })).toBeVisible();
    await page.goto('/?section=faq');
    await expect(page).toHaveURL('/faq');
    await expect(main.getByRole('button', { name: 'Ar galiu naršyti be paskyros?' })).toBeVisible();
    const search = main.getByRole('searchbox', { name: 'Ieškoti klausimų' });
    await search.fill('slaptazodi');
    await expect(main.getByRole('button', { name: 'Kaip atkurti slaptažodį?', exact: true })).toBeVisible();
    await expect(main.getByRole('button', { name: 'Ar galiu naršyti be paskyros?' })).toHaveCount(0);
    await search.fill('zzzzzz');
    await expect(main.getByRole('status')).toContainText('Klausimų nerasta');
    await search.clear();
    await expect(main.locator('.ui-accordion-trigger')).toHaveCount(30);
});

test('admin edits and publishes FAQ questions in one language without exposing drafts', async ({ page, browser, baseURL }) => {
    await signIn(page, 'admin', '/admin/faq');
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { level: 1, name: 'Frequently asked questions' })).toBeVisible();
    await main.getByRole('button', { name: 'Edit questions' }).click();
    const editor = page.getByRole('dialog', { name: 'Frequently asked questions' });
    await expect(editor.getByRole('textbox', { name: 'Question', exact: true }).first()).toHaveValue('Can I browse without an account?');
    await editor.getByRole('button', { name: 'Add question' }).click();
    await editor.getByRole('textbox', { name: 'Question', exact: true }).last().fill('Where can I see my applications?');
    await editor.getByRole('textbox', { name: 'Answer', exact: true }).last().fill('Open your candidate workspace.\nChoose Applications.');
    await editor.getByRole('group', { name: 'Question 31', exact: true }).getByRole('button', { name: 'Move up', exact: true }).click();
    await expect(editor.getByRole('group', { name: 'Question 30', exact: true }).getByRole('textbox', { name: 'Question', exact: true })).toHaveValue('Where can I see my applications?');
    await editor.getByRole('group', { name: 'Question 31', exact: true }).getByRole('button', { name: 'Remove', exact: true }).click();
    await expect(editor.getByRole('textbox', { name: 'Question', exact: true })).toHaveCount(30);
    await editor.getByRole('button', { name: 'Save content', exact: true }).click();
    await expect(editor.getByRole('button', { name: 'Request review', exact: true })).toBeVisible();

    const guest = await browser.newPage({ baseURL });
    try {
        await guest.goto('/faq');
        await expect(guest.getByRole('button', { name: 'Where can I see my applications?' })).toHaveCount(0);
        await editor.getByRole('button', { name: 'Request review', exact: true }).click();
        await editor.getByRole('button', { name: 'Approve', exact: true }).click();
        await editor.getByRole('button', { name: 'Publish', exact: true }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Publish', exact: true }).click();
        await expect(editor.getByText('Published', { exact: true }).first()).toBeVisible();
        await guest.reload();
        await guest.getByRole('button', { name: 'Where can I see my applications?' }).click();
        await expect(guest.getByText(/Open your candidate workspace/)).toBeVisible();
        await selectInterfaceLanguage(guest.getByRole('banner').getByTestId('interface-language'), 'lt');
        await expect(guest.getByRole('button', { name: 'Ar galiu naršyti be paskyros?' })).toBeVisible();
        await expect(guest.getByRole('button', { name: 'Where can I see my applications?' })).toHaveCount(0);
        await editor.getByRole('button', { name: 'Close', exact: true }).click();
        await main.getByRole('combobox', { name: 'Language' }).selectOption('lt');
        await main.getByRole('button', { name: 'Edit questions' }).click();
        await expect(editor.getByRole('textbox', { name: 'Question', exact: true }).first()).toHaveValue('Ar galiu naršyti be paskyros?');
    } finally {
        await guest.close();
    }
});
