import { expect } from 'storybook/test';
import { UiStack, UiStatusBadge } from '@/components/ui';
import { slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Status Badge',
    component: UiStatusBadge,
    args: { status: 'pending' },
};

export const Default = {};
export const ApplicationStatuses = {
    render: slotStory({ UiStack, UiStatusBadge }, `
        <UiStack direction="row" align="center" wrap>
            <UiStatusBadge status="sent" />
            <UiStatusBadge status="interview" />
            <UiStatusBadge status="hired" />
            <UiStatusBadge status="rejected" />
            <UiStatusBadge status="archived" :dot="false" />
        </UiStack>
    `),
    play: async ({ canvas }) => {
        await expect(canvas.getByText('Hired')).toHaveAttribute('data-tone', 'success');
        await expect(canvas.getByText('Rejected')).toHaveAttribute('data-tone', 'danger');
    },
};
export const LocalizedLabel = {
    args: { status: 'reschedule_requested', label: 'Prašoma pakeisti darbo pokalbio laiką' },
    globals: narrowViewport,
};
