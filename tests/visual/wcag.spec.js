import { expect, test } from '@playwright/test';

test('a tooltip near the top edge fits at 320 pixels and can be hovered and dismissed', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 600 });
    await page.goto('/iframe.html?id=ui-tooltip--default&viewMode=story');
    const trigger = page.getByRole('button', { name: 'About recruiter notes' });
    await trigger.hover();
    const tooltip = page.getByRole('tooltip');
    await expect(tooltip).toBeVisible();
    await expect.poll(async () => {
        const { x, y, width, height } = await tooltip.boundingBox();
        return x >= 0 && y >= 0 && x + width <= 320 && y + height <= 600;
    }).toBe(true);
    await tooltip.hover();
    await expect(tooltip).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(tooltip).toBeHidden();

    await trigger.focus();
    await expect(trigger).toHaveAccessibleDescription('Only authorized members can see recruiter notes.');
    await page.keyboard.press('Escape');
    await expect(tooltip).toBeHidden();
    await expect(trigger).toBeFocused();
});
