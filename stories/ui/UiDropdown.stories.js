import { expect, fn } from 'storybook/test';
import { UiDropdown } from '@/components/ui';
import { mobileViewport } from './storyExamples';

const items = [
    { id: 'edit', label: 'Edit vacancy' },
    { id: 'copy', label: 'Duplicate vacancy' },
    { id: 'publish', label: 'Publish vacancy', disabled: true },
    { id: 'archive', label: 'Archive vacancy', danger: true },
];

export default {
    title: 'UI/Dropdown',
    component: UiDropdown,
    args: { label: 'Vacancy actions', items, placement: 'bottom-start', onSelect: fn() },
};

export const Default = {};
export const Keyboard = {
    play: async ({ args, canvas, userEvent }) => {
        const trigger = canvas.getByRole('button', { name: 'Vacancy actions' });
        trigger.focus();
        await userEvent.keyboard('{ArrowDown}');
        await expect(await canvas.findByRole('menu')).toBeVisible();
        await expect(canvas.getByRole('menuitem', { name: 'Edit vacancy' })).toHaveFocus();
        await userEvent.keyboard('{End}');
        await expect(canvas.getByRole('menuitem', { name: 'Archive vacancy' })).toHaveFocus();
        await userEvent.keyboard('{ArrowUp}');
        await expect(canvas.getByRole('menuitem', { name: 'Duplicate vacancy' })).toHaveFocus();
        await userEvent.keyboard('{Enter}');
        await expect(args.onSelect).toHaveBeenCalledWith(items[1]);
        await expect(canvas.queryByRole('menu')).not.toBeInTheDocument();
        await expect(trigger).toHaveFocus();
    },
};
export const LockedActions = { args: { readonly: true } };
export const LongLocalizedActions = {
    args: {
        label: 'Bewerbung verwalten',
        items: [
            { id: 'interview', label: 'Bewerberin zum Vorstellungsgespräch einladen' },
            { id: 'copy', label: 'Bewerbungsunterlagen zur Prüfung weiterleiten' },
        ],
    },
    globals: mobileViewport,
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Bewerbung verwalten' }));
    },
};
