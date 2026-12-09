import { expect, within } from 'storybook/test';
import { h, useId } from 'vue';
import FormDescription from '@/components/forms/FormDescription.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { mobile } from './examples';

function renderDescription(args) {
    return {
        setup() {
            const helpId = useId();
            return () => h('div', { class: 'w-full max-w-xl' }, [
                h(FormField, { label: args.label }, {
                    default: () => [
                        h(FormDescription, { id: helpId }, { default: () => args.text }),
                        h(FormInput, { 'aria-describedby': helpId }),
                    ],
                }),
            ]);
        },
    };
}

export default {
    title: 'Forms/FormDescription',
    component: FormDescription,
    render: renderDescription,
    args: { label: 'Portfolio URL', text: 'Use a public HTTPS address that employers can open.' },
};

export const Default = {
    async play({ canvasElement }) {
        await expect(within(canvasElement).getByRole('textbox', { name: 'Portfolio URL' }))
            .toHaveAccessibleDescription('Use a public HTTPS address that employers can open.');
    },
};

export const LocalizedMobile = {
    globals: mobile,
    args: {
        label: 'Ссылка на профессиональное портфолио',
        text: 'Укажите общедоступный адрес страницы, которую работодатель сможет открыть без регистрации и запроса дополнительных прав.',
    },
};
