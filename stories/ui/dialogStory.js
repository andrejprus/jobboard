import { h, ref } from 'vue';
import { UiButton, UiStack } from '@/components/ui';

export function dialogStory(Dialog, { trigger, body, primary = 'Done' }) {
    return (args) => ({
        setup() {
            const open = ref(false);
            return () => h(UiStack, { align: 'flex-start' }, () => [
                h(UiButton, { onClick: () => { open.value = true; } }, () => trigger),
                h(Dialog, {
                    ...args,
                    open: open.value,
                    'onUpdate:open': (value) => { open.value = value; },
                }, {
                    default: body,
                    footer: ({ close }) => h(UiButton, {
                        'data-autofocus': '',
                        disabled: args.busy,
                        onClick: () => close('button'),
                    }, () => primary),
                }),
            ]);
        },
    });
}
