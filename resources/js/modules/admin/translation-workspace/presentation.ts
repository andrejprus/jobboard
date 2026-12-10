import { TranslationSource, TranslationStatus, TranslationTransition, translationTransitions } from '@/generated/enums';
import type { BulkTransition, TranslationRow } from './api';

const statusTones = {
    [TranslationStatus.Missing]: 'warning',
    [TranslationStatus.Draft]: 'neutral',
    [TranslationStatus.MachineTranslated]: 'info',
    [TranslationStatus.NeedsReview]: 'warning',
    [TranslationStatus.Approved]: 'success',
    [TranslationStatus.Published]: 'success',
    [TranslationStatus.Outdated]: 'warning',
    [TranslationStatus.Rejected]: 'danger',
} satisfies Record<TranslationStatus, string>;

export const statusCodes = Object.values(TranslationStatus);
export const statusTone = (value: TranslationStatus) => statusTones[value] ?? 'neutral';

export const batchLabels = {
    [TranslationTransition.Review]: 'admin.translations.requestReview',
    [TranslationTransition.Approve]: 'admin.ui.approve',
    [TranslationTransition.Reject]: 'admin.ui.reject',
    [TranslationTransition.Publish]: 'admin.translations.publish',
    [TranslationTransition.Reset]: 'admin.translations.reset',
} satisfies Record<BulkTransition, string>;

export function eligible(row: TranslationRow, action: BulkTransition): boolean {
    if (action === TranslationTransition.Reset) return row.published_text !== null && row.source !== TranslationSource.LanguageFile;
    const statuses: readonly TranslationStatus[] = translationTransitions[action].statuses;
    return statuses.includes(row.status);
}
