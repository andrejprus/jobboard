import { useConfirmation } from '@/composables/useConfirmation';
import { useDraftGuard } from '@/composables/useDraftGuard';
import { useLanguageStore } from '@/stores/language';

type EditorState = {
    dirty: () => boolean;
    busy: () => boolean;
    subject: () => string;
    error: () => string;
    discardHint: string;
};

export function useRevisionEditor(state: EditorState) {
    const { text: t } = useLanguageStore();
    const dialog = useConfirmation();
    const { canLeave } = useDraftGuard(state.dirty, state.busy, dialog, () => ({
        title: t('admin.translations.discard'),
        description: [state.subject(), t(state.discardHint)].filter(Boolean).join(' · '),
        confirmLabel: t('admin.translations.discard'), confirmIcon: 'delete',
    }));

    function restore(version: number, save: () => Promise<void>) {
        const subject = state.subject();
        return dialog.runConfirmed(() => ({
            title: t('admin.translations.restoreDraft'),
            description: [subject, t('confirmation.admin.restoreRevision', undefined, { version })].filter(Boolean).join(' · '),
            variant: 'primary', confirmLabel: t('admin.translations.restoreDraft'), confirmIcon: 'restore',
        }), async () => {
            if (state.busy() || subject !== state.subject()) return false;
            await save();
            return state.error() || true;
        });
    }

    return { ...dialog, canLeave, restore };
}
