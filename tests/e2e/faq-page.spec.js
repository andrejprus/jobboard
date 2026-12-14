import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow, selectInterfaceLanguage, openInterfaceLanguages } from './helpers';

const topics = JSON.parse(readFileSync(new URL('../../resources/js/modules/public/content/faq-topics.json', import.meta.url), 'utf8'));
const total = Object.values(topics).flat().length;

test('registration summaries end with the full FAQ link for each role', async ({ page }) => {
    for (const role of ['candidate', 'employer']) {
        await page.goto('/register/' + role);
        const summary = page.locator('.registration-details .faq-accordion');
        const link = page.getByRole('main').getByRole('link', { name: 'View all questions and answers' });
        await expect(link).toHaveAttribute('href', '/faq');
        expect(await summary.evaluate((node) => node.nextElementSibling?.closest('a')?.pathname)).toBe('/faq');
        await link.click();
        await expect(page.getByRole('main').locator('.faq-accordion')).toHaveCount(Object.keys(topics).length);
    }
});

test('Reka keeps open answers across categories, filtering and keyboard navigation', async ({ page }) => {
    await page.goto('/faq?lang=en');
    const groups = page.locator('main .faq-accordion');
    const buttons = groups.first().getByRole('button');
    const first = buttons.first();
    const next = buttons.nth(1);
    const other = groups.nth(1).getByRole('button').first();
    await expect(first).toHaveAttribute('data-orientation', 'vertical');
    await first.press('Enter');
    await expect(first).toHaveAttribute('data-state', 'open');
    await expect(groups.first().getByRole('region').first()).toHaveAttribute('aria-labelledby', await first.getAttribute('id'));
    await first.press('ArrowDown');
    await expect(next).toBeFocused();
    await next.press('Space');
    await expect(next).toHaveAttribute('aria-expanded', 'true');
    await next.press('End');
    await expect(buttons.last()).toBeFocused();
    await buttons.last().press('Home');
    await expect(first).toBeFocused();
    await other.click();
    await expect(first).toHaveAttribute('aria-expanded', 'true');
    await expect(next).toHaveAttribute('aria-expanded', 'true');
    const query = page.getByRole('main').getByRole('searchbox');
    await query.fill('title or a skill');
    await expect(groups).toHaveCount(1);
    await query.clear();
    await expect(other).toHaveAttribute('aria-expanded', 'true');
    await first.click();
    await expect(first).toHaveAttribute('data-state', 'closed');
    await expect(next).toHaveAttribute('aria-expanded', 'true');
    await expect(other).toHaveAttribute('aria-expanded', 'true');
});

test('FAQ animates open and close only when motion is enabled', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.goto('/faq?lang=en');
    const group = page.locator('main .faq-accordion').first();
    const question = group.getByRole('button').first();
    const panel = group.locator('.ui-accordion-panel').first();
    await expect(question).toHaveAttribute('data-state', 'closed');
    await group.evaluate(element => {
        element.addEventListener('animationstart', event => {
            if (event.target.matches('.ui-accordion-panel')) element.dataset.lastMotion = event.animationName;
        });
    });
    await question.click();
    await expect(group).toHaveAttribute('data-last-motion', 'ui-accordion-open');
    await expect(panel).toBeVisible();
    await question.click();
    await expect(group).toHaveAttribute('data-last-motion', 'ui-accordion-close');
    await expect(panel).toBeHidden();
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await question.click();
    await expect(panel).toBeVisible();
    await expect(panel).toHaveCSS('animation-name', 'none');
    await question.click();
    await expect(panel).toBeHidden();
    await expect(group).toHaveAttribute('data-last-motion', 'ui-accordion-close');
});

test('FAQ navigation counts matches and keeps a logical keyboard order on phones', async ({ page, browserName }) => {
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/faq?lang=en');
    const main = page.getByRole('main');
    const nav = main.getByRole('navigation', { name: 'Category' });
    const category = nav.getByRole('button', { name: /Finding jobs/ });
    await expect(category).toHaveText('Finding jobs' + topics.search.length);
    await category.click();
    await expect(category).toHaveAttribute('aria-pressed', 'true');
    await expect(main.locator('.faq-group')).toHaveCount(1);
    await main.getByRole('searchbox').fill('title or a skill');
    await expect(category.locator('.faq-count')).toHaveText('1');
    await nav.getByRole('button', { name: /Privacy and support/ }).click();
    await expect(main.getByRole('status')).toBeVisible();
    await main.getByRole('button', { name: 'Clear all selections' }).click();
    await expect(main.getByRole('searchbox')).toBeFocused();
    await expect(main.locator('.ui-accordion-trigger')).toHaveCount(total);
    await page.setViewportSize({ width: 320, height: 700 });
    await expect(nav).toBeHidden();
    await page.keyboard.press('Tab');
    await expect(main.getByRole('combobox', { name: 'Category' })).toBeFocused();
    // On macOS, WebKit uses Option+Tab to reach buttons when full keyboard access is off.
    await page.keyboard.press(browserName === 'webkit' && process.platform === 'darwin' ? 'Alt+Tab' : 'Tab');
    await expect(main.locator('.ui-accordion-trigger').first()).toBeFocused();
});

// Keep axe in its own page. Firefox on macOS can crash on a subsequent language switch after axe injects its scripts.
test('expanded FAQ answers meet accessibility requirements on phones', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/faq?lang=en');
    const main = page.getByRole('main');
    const question = main.getByRole('button', { name: 'Can I browse without an account?' });
    await question.press('Enter');
    await expect(question).toHaveAttribute('aria-expanded', 'true');
    await expect(main.getByText('Public vacancies and company pages are available without signing in.')).toBeVisible();
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('FAQ has a dedicated localized page reached from the footer and old links', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/contact');
    await expect(page.getByRole('main').getByRole('link', { name: 'Frequently asked questions' })).toHaveAttribute('href', '/faq');
    await page.getByRole('contentinfo').getByRole('button', { name: 'Help', exact: true }).click();
    await page.getByRole('contentinfo').getByRole('link', { name: 'Frequently asked questions' }).click();
    await expect(page).toHaveURL('/faq');
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { level: 1, name: 'Frequently asked questions' })).toBeVisible();
    await expect(main.locator('.ui-accordion-trigger')).toHaveCount(total);
    const category = main.getByRole('combobox', { name: 'Category' });
    await category.selectOption({ label: 'Finding jobs' });
    await expect(main.locator('.ui-accordion-trigger')).toHaveCount(topics.search.length);
    await main.getByRole('searchbox').fill('title or a skill');
    await expect(main.locator('.ui-accordion-trigger')).toHaveCount(1);
    await main.getByRole('searchbox').clear();
    await category.selectOption('');
    const question = main.getByRole('button', { name: 'Can I browse without an account?' });
    await expect(question).toHaveCSS('text-align', 'start');
    await expect(question.locator('.ui-accordion-label')).toHaveCSS('text-align', 'start');
    await question.press('Enter');
    await expect(question).toHaveAttribute('aria-expanded', 'true');
    const answer = main.getByText('Public vacancies and company pages are available without signing in.');
    await expect(answer).toBeVisible();
    await expect(answer).toHaveCSS('text-align', 'start');
    expect(await horizontalOverflow(page)).toBe(0);
    const language = page.getByRole('banner').getByTestId('interface-language');
    const menu = await openInterfaceLanguages(language);
    for (const locale of await menu.getByRole('menuitemradio').evaluateAll((options) => options.map((option) => option.dataset.locale))) {
        const copy = JSON.parse(readFileSync(new URL(`../../resources/js/localization/locales/${locale}.json`, import.meta.url), 'utf8'));
        await selectInterfaceLanguage(language, locale);
        await expect(main.getByRole('heading', { level: 1, name: copy['navigation.footer.help'] })).toBeVisible();
        for (const topic of Object.keys(topics)) {
            await expect(main.getByRole('heading', { name: copy['faq.categories.' + topic], exact: true })).toBeVisible();
        }
        await expect(main.getByRole('button', { name: copy['home.faq.browseTitle'] })).toBeVisible();
        await expect(main.locator('.ui-accordion-trigger')).toHaveCount(total);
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
    await expect(main.locator('.ui-accordion-trigger')).toHaveCount(total);
});

test('admin edits and publishes FAQ questions in one language without exposing drafts', async ({ page, browser, baseURL }) => {
    await signIn(page, 'admin', '/admin/faq');
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { level: 1, name: 'Frequently asked questions' })).toBeVisible();
    await main.getByRole('button', { name: 'Edit questions' }).click();
    const editor = page.getByRole('dialog', { name: 'Frequently asked questions' });
    await expect(editor.getByRole('textbox', { name: 'Question', exact: true }).first()).toHaveValue('Can I browse without an account?');
    await editor.getByText('Translation reference', { exact: true }).click();
    await editor.getByRole('combobox', { name: 'Reference language' }).selectOption('lt');
    await expect(editor.locator('[lang=lt] p').filter({ hasText: 'Ar galiu naršyti be paskyros?' })).toBeVisible();
    await expect(editor.getByRole('textbox', { name: 'Question', exact: true })).toHaveValue('Can I browse without an account?');
    await editor.getByRole('button', { name: 'Add question' }).click();
    await editor.locator('#faq-current-category').fill('Custom topic');
    await editor.getByRole('textbox', { name: 'Question', exact: true }).fill('Where can I see my applications?');
    await editor.getByRole('textbox', { name: 'Answer', exact: true }).fill('Open your candidate workspace.\nChoose Applications.');
    await editor.getByText('Rename category', { exact: true }).click();
    await editor.getByRole('textbox', { name: 'New category name' }).fill('My activity');
    await editor.getByRole('button', { name: 'Apply to all questions in this category' }).click();
    await expect(editor.locator('#faq-current-category')).toHaveValue('My activity');
    await editor.getByRole('button', { name: 'Move up', exact: true }).click();
    await expect(editor.getByRole('group', { name: 'Question 1', exact: true }).getByRole('textbox', { name: 'Question', exact: true })).toHaveValue('Where can I see my applications?');
    await editor.getByRole('button', { name: 'Add question' }).click();
    await editor.getByRole('button', { name: 'Remove', exact: true }).click();
    await expect(editor.getByText('2 / ' + (total + 1), { exact: true })).toBeVisible();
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
        await expect(guest.getByRole('heading', { name: 'My activity' })).toBeVisible();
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
