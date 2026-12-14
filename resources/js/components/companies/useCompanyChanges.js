import { watch } from 'vue';
import { useOperation, useCompanyContext } from '@/composables/employerWorkspace';
import { useConfirmation } from '@/composables/useConfirmation';

// Keep field errors in the editor and show the request failure in the active alert.
export function useCompanyChanges() {
    const operation = useOperation();
    const dialog = useConfirmation();
    const { companyId } = useCompanyContext();
    watch(companyId, dialog.cancel, { flush: 'sync' });

    function submitChange(prompt, action, success) {
        if (operation.saving.value) return;
        if (!prompt) return operation.submit(action, success);
        const company = companyId.value;
        return dialog.runConfirmed(prompt, async () => {
            if (operation.saving.value || companyId.value !== company) return false;
            await operation.submit(action, success);
            return operation.problem.value || true;
        });
    }

    return { ...operation, dialog, confirmation: dialog.confirmation, submitChange };
}
