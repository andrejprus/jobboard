import { expect } from 'storybook/test';
import { UiLink, UiStack } from '@/components/ui';
import { slotStory } from './storyExamples';

export default {
    title: 'UI/Link',
    component: UiLink,
    args: { label: 'View vacancy description', href: '#vacancy-description' },
    render: slotStory({ UiLink }, '<UiLink v-bind="args">{{ args.label }}</UiLink>'),
};

export const Default = {};
export const Variants = {
    render: slotStory({ UiLink, UiStack }, `
        <UiStack align="flex-start">
            <UiLink href="#candidate-profile" variant="muted">Candidate profile</UiLink>
            <UiLink href="#recruiting-policy" variant="plain">Recruiting policy</UiLink>
            <UiLink href="https://example.com/careers" external>Company careers site</UiLink>
            <UiLink href="#archived-vacancy" disabled>Archived vacancy unavailable</UiLink>
        </UiStack>
    `),
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('link', { name: 'Company careers site' })).toHaveAttribute('rel', 'noopener noreferrer');
        await expect(canvas.getByRole('link', { name: 'Archived vacancy unavailable' })).toHaveAttribute('aria-disabled', 'true');
    },
};
