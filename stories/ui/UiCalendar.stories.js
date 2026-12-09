import { expect, fn } from 'storybook/test';
import { ref } from 'vue';
import { UiCalendar, UiStack, UiText } from '@/components/ui';
import { mobileViewport } from './storyExamples';

const events = [
    { id: 'screening', date: '2026-05-18', label: 'Recruiter screening' },
    { id: 'design', date: '2026-05-19', label: 'System design interview' },
];

export default {
    title: 'UI/Calendar',
    component: UiCalendar,
    args: { label: 'Interview calendar', locale: 'en-GB', initialMonth: '2026-05-18', events, onEventClick: fn() },
    render: (args) => ({
        components: { UiCalendar, UiStack, UiText },
        setup() { return { args, selected: ref(args.modelValue) }; },
        template: `
            <UiStack>
                <UiCalendar v-bind="args" v-model="selected" />
                <UiText v-if="selected" role="status">Selected date {{ selected }}</UiText>
            </UiStack>
        `,
    }),
};

export const Default = { args: { modelValue: '2026-05-18' } };
export const Keyboard = {
    args: { modelValue: '2026-05-18' },
    play: async ({ args, canvas, userEvent }) => {
        const monday = canvas.getByRole('button', { name: /^Monday.*18 May 2026$/ });
        const tuesday = canvas.getByRole('button', { name: /^Tuesday.*19 May 2026$/ });
        monday.focus();
        await userEvent.keyboard('{ArrowRight}');
        await expect(tuesday).toHaveFocus();
        await userEvent.keyboard('{Enter}');
        await expect(canvas.getByRole('status')).toHaveTextContent('2026-05-19');
        await userEvent.click(canvas.getByRole('button', { name: 'System design interview' }));
        await expect(args.onEventClick).toHaveBeenCalledWith(events[1]);
    },
};
export const ReadOnlyWithLimits = { args: { readonly: true, modelValue: '2026-05-18', min: '2026-05-12', max: '2026-05-25' } };
export const LocalizedMobile = {
    args: {
        modelValue: '2026-05-19', locale: 'lt-LT', label: 'Darbo pokalbių kalendorius',
        previousLabel: 'Ankstesnis mėnuo', nextLabel: 'Kitas mėnuo', events: [
            { id: 'design', date: '2026-05-19', label: 'Nuotolinis pokalbis su programinės įrangos komanda' },
        ],
    },
    globals: mobileViewport,
};
