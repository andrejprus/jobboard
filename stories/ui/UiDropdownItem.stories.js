import { expect, fn } from 'storybook/test';
import { UiDropdown, UiDropdownItem, UiIcon } from '@/components/ui';
import { slotStory } from './storyExamples';

export default {
    title: 'UI/Dropdown Item',
    component: UiDropdownItem,
    args: { label: 'Download résumé', onSelect: fn() },
    render: slotStory({ UiDropdown, UiDropdownItem, UiIcon }, `
        <UiDropdown label="Résumé actions" placement="bottom-start">
            <template #default="{ close }">
                <UiDropdownItem v-bind="args" @select="close">
                    <template #leading><UiIcon name="download" /></template>
                </UiDropdownItem>
                <UiDropdownItem label="Delete version" danger />
            </template>
        </UiDropdown>
    `),
};

export const Default = {
    play: async ({ args, canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Résumé actions' }));
        await userEvent.click(canvas.getByRole('menuitem', { name: 'Download résumé' }));
        await expect(args.onSelect).toHaveBeenCalledOnce();
    },
};
export const Disabled = { args: { disabled: true } };
export const Danger = { args: { label: 'Withdraw access', danger: true } };
