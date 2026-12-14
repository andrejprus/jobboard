import { computed, onScopeDispose, ref, shallowRef } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';

type Prompt = () => {
    title: string;
    description: string;
    confirmLabel?: string;
    cancelLabel?: string;
    confirmIcon?: string;
    variant?: string;
    disabled?: boolean;
};
type Outcome = void | boolean | string;
type Operation = () => Outcome | Promise<Outcome>;
type Request = { prompt: Prompt; execute?: Operation; resolve: (accepted: boolean) => void };

// Each editor owns its decision and the operation it describes. A second trigger
// must never replace a pending decision or borrow the first one's consent.
export function useConfirmation() {
    const { text: t } = useLanguageStore();
    const current = shallowRef<Request>();
    const loading = ref(false);
    const error = ref('');

    function finish(accepted: boolean) {
        const pending = current.value;
        current.value = undefined;
        loading.value = false;
        error.value = '';
        pending?.resolve(accepted);
    }

    function cancel() {
        if (!loading.value) finish(false);
    }

    async function confirm() {
        const pending = current.value;
        if (!pending || loading.value || pending.prompt().disabled) return;
        if (!pending.execute) return finish(true);
        loading.value = true;
        error.value = '';
        try {
            const result = await pending.execute();
            if (current.value !== pending) return;
            if (result === false || typeof result === 'string') {
                error.value = result || t('errors.genericFailure');
            } else {
                finish(true);
            }
        } catch (reason) {
            if (current.value === pending) error.value = errorMessage(reason, t('errors.genericFailure'));
        } finally {
            if (current.value === pending) loading.value = false;
        }
    }

    function request(prompt: Prompt, execute?: Operation): Promise<boolean> {
        if (current.value) return Promise.resolve(false);
        return new Promise(resolve => { current.value = { prompt, execute, resolve }; });
    }

    const confirmation = computed(() => ({
        ...(current.value?.prompt() ?? { title: '', description: '' }),
        open: !!current.value,
        closeOnConfirm: false,
        loading: loading.value,
        error: error.value,
        onCancel: cancel,
        onConfirm: confirm,
    }));

    onScopeDispose(() => finish(false));
    return {
        confirmation, cancel,
        // Form validation may require returning to a field behind this dialog.
        dismiss: () => finish(false),
        ask: (prompt: Prompt) => request(prompt),
        runConfirmed: (prompt: Prompt, execute: Operation) => request(prompt, execute),
    };
}
