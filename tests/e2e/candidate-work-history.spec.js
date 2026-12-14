import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, registerCandidate, horizontalOverflow, expectPageReadyForContrast } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

test('a candidate can manage overlapping roles in the mobile work timeline', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await registerCandidate(page, 'work-history@example.test');
    await page.goto('/candidate/profile?section=work');
    const main = page.getByRole('main');
    const timeline = main.getByRole('list', { name: 'Work history', exact: true });
    const add = main.getByRole('button', { name: 'Add position', exact: true });
    const save = main.getByRole('button', { name: 'Save position', exact: true });
    const entryApi = '/api/v1/candidate/profile/entries';

    async function openRole(title, company, start) {
        await add.click();
        await main.getByRole('textbox', { name: 'Company name', exact: true }).fill(company);
        await main.getByRole('combobox', { name: 'Job title', exact: true }).fill(title);
        await main.getByLabel(/^Start date/).fill(start);
    }

    async function saveRole() {
        const saved = responseFor(page, 'POST', entryApi);
        await save.click();
        return (await jsonFrom(await saved, 201)).data;
    }

    await openRole('Research engineer for hiring systems', 'North Studio', '2022-01-03');
    await expect(main.getByLabel(/^Start date/)).toHaveAttribute('required', '');
    await main.getByLabel('End date', { exact: true }).fill('2023-01-03');
    await main.getByRole('checkbox', { name: 'I currently work here', exact: true }).check();
    await expect(main.getByLabel('End date', { exact: true })).toHaveCount(0);
    await main.getByRole('combobox', { name: 'Employment type', exact: true }).selectOption({ label: 'Part-time' });
    await chooseCountry(main, 'Country', 'Lithuania');
    await chooseCountry(main, 'Region', 'Vilnius County');
    await chooseCountry(main, 'City', 'Vilnius');
    const description = main.getByRole('textbox', { name: 'Description', exact: true });
    await description.fill('a'.repeat(5001));
    await save.click();
    const errors = main.getByRole('alert', { name: 'Please check the form and try again.' });
    await expect(errors).toContainText('Use 5000 characters or fewer.');
    await errors.getByRole('button', { name: 'Use 5000 characters or fewer.' }).click();
    await expect(description).toBeFocused();
    await description.fill('Designed an accessible screening workflow.');
    await main.getByRole('textbox', { name: 'Responsibilities', exact: true }).fill('Facilitated research workshops.');
    await main.getByRole('textbox', { name: 'Achievements', exact: true }).fill('Reduced application errors.\n\n  Improved international registration.  ');
    const skills = main.getByRole('combobox', { name: 'Professional skills', exact: true });
    await skills.fill('Laravel');
    await page.getByRole('option', { name: 'Laravel', exact: true }).click();
    const first = await saveRole();
    expect(first.details).toMatchObject({
        currently_working: true, end_date: null, country_code: 'LT', city_id: expect.any(Number),
        employment_type: expect.any(Number), skills: [expect.any(Number)],
        achievement_items: ['Reduced application errors.', 'Improved international registration.'],
    });

    await openRole('Career systems engineer', 'River Studio', '2024-01-03');
    await main.getByRole('checkbox', { name: 'I currently work here', exact: true }).check();
    const second = await saveRole();
    const firstCard = timeline.locator(`#candidate-work-${first.id}`);
    const secondCard = timeline.locator(`#candidate-work-${second.id}`);
    await expect(firstCard).toContainText('Part-time');
    await expect(firstCard).toContainText('Vilnius');
    await expect(firstCard).toContainText('Laravel');
    await expect(firstCard.locator('.rich-text li')).toHaveText(['Reduced application errors.', 'Improved international registration.']);
    await expect(timeline.locator('.ui-timeline-marker svg.lucide-briefcase-business')).toHaveCount(2);
    await expect(firstCard).toContainText('Present');
    await expect(secondCard).toContainText('Present');
    const title = timeline.locator(`#candidate-work-${first.id}, #candidate-work-${second.id}`).getByRole('heading', { level: 3 });
    await expect(title).toHaveText(['Career systems engineer', 'Research engineer for hiring systems']);

    const reordered = responseFor(page, 'PUT', '/api/v1/candidate/profile/experience/order');
    await firstCard.getByRole('button', { name: 'Move up', exact: true }).focus();
    await page.keyboard.press('Enter');
    await jsonFrom(await reordered);
    await expect(title).toHaveText(['Research engineer for hiring systems', 'Career systems engineer']);
    await expect(firstCard).toBeFocused();
    await page.reload();
    await expect(title).toHaveText(['Research engineer for hiring systems', 'Career systems engineer']);

    await firstCard.getByRole('button', { name: 'Edit', exact: true }).click();
    const achievements = main.getByRole('textbox', { name: 'Achievements', exact: true });
    await expect(achievements).toHaveValue('Reduced application errors.\nImproved international registration.');
    await achievements.fill('Improved international registration.\nReduced duplicate submissions.');
    const revised = responseFor(page, 'PATCH', `${entryApi}/${first.id}`);
    await save.click();
    expect((await jsonFrom(await revised)).data.details.achievement_items).toEqual([
        'Improved international registration.', 'Reduced duplicate submissions.',
    ]);

    await secondCard.getByRole('button', { name: 'Edit', exact: true }).click();
    await main.getByRole('checkbox', { name: 'I currently work here', exact: true }).uncheck();
    const end = main.getByLabel('End date', { exact: true });
    await expect(end).toHaveAttribute('min', '2024-01-03');
    await end.fill('2025-01-04');
    const edited = responseFor(page, 'PATCH', `${entryApi}/${second.id}`);
    await save.click();
    expect((await jsonFrom(await edited)).data.details.end_date).toBe('2025-01-04');
    await expect(secondCard.getByRole('time').last()).toHaveAttribute('datetime', '2025-01-04');

    await page.setViewportSize({ width: 320, height: 844 });
    await expectPageReadyForContrast(page);
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);

    await secondCard.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(main.getByRole('combobox', { name: 'Job title', exact: true })).toBeVisible();
    await secondCard.getByRole('button', { name: 'Remove', exact: true }).click();
    const removed = responseFor(page, 'DELETE', `${entryApi}/${second.id}`);
    await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm removal', exact: true }).click();
    expect((await removed).status()).toBe(204);
    await expect(secondCard).toHaveCount(0);
    await expect(main.getByRole('combobox', { name: 'Job title', exact: true })).toHaveCount(0);
    await expect(firstCard).toBeVisible();
});
