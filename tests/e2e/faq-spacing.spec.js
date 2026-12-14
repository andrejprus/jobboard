import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';

test.use({ reducedMotion: 'reduce' });

function expectEvenSpacing(values, context) {
    expect(Math.min(...values), context).toBeGreaterThan(0);
    expect(Math.max(...values) - Math.min(...values), context).toBeLessThanOrEqual(1);
}

async function openAndMeasure(group) {
    const trigger = group.locator('.faq-accordion .ui-accordion-trigger').first();
    await trigger.click();
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await expect(group.locator('.ui-accordion-content').first()).toBeVisible();
    await expect(group.locator('.faq-group-title svg').first()).toBeVisible();

    return group.evaluate(async card => {
        await document.fonts.ready;
        const edge = card.getBoundingClientRect().left;
        const textInset = selector => {
            const range = document.createRange();
            range.selectNodeContents(card.querySelector(selector));
            return range.getBoundingClientRect().left - edge;
        };
        return [
            card.querySelector('.faq-group-title').firstElementChild.getBoundingClientRect().left - edge,
            textInset('.ui-accordion-label'),
            textInset('.ui-accordion-content'),
        ];
    });
}

for (const width of [320, 1280]) {
    test(`FAQ cards share consistent spacing on the help and registration pages at ${width}px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/faq');
        const faq = page.locator('#app[data-v-app] .faq-page');
        const groups = faq.locator('.faq-copy .faq-group');
        const insets = await openAndMeasure(groups.first());
        insets.push(...await openAndMeasure(groups.nth(1)));
        expectEvenSpacing(insets, 'Topic icons, questions and answers in separate groups');
        await expect(faq.locator('.faq-topics')).toBeVisible({ visible: width === 1280 });
        const gaps = await faq.evaluate(section => {
            const box = selector => section.querySelector(selector).getBoundingClientRect();
            const groups = Array.from(section.querySelectorAll('.faq-copy .faq-group'), el => el.getBoundingClientRect());
            const distances = [box('.faq-layout').top - box('.faq-intro').bottom];
            for (let i = 1; i < groups.length; i++) distances.push(groups[i].top - groups[i - 1].bottom);
            const topics = box('.faq-topics');
            if (topics.width) distances.push(box('.faq-copy').left - topics.right);
            return distances;
        });
        expectEvenSpacing(gaps, 'Intro, topic list and adjacent groups');
        expect(await horizontalOverflow(page)).toBe(0);

        for (const role of ['candidate', 'employer']) {
            await page.goto('/register/' + role);
            const card = page.locator('#app[data-v-app] .registration-details .faq-group');
            await expect(card.locator('a[href="/faq"]')).toBeVisible();
            expectEvenSpacing([...insets, ...await openAndMeasure(card)], role + ' registration and full FAQ');
            expect(await horizontalOverflow(page)).toBe(0);
        }
    });
}
