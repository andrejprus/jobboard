import type { CandidateFieldActions, JobFieldActions } from '@/types/openapi.generated';

type Settings = CandidateFieldActions | JobFieldActions;

export function resolveFieldActionAppearance(field: string, settings: Settings) {
    const override = settings.overrides?.find((entry) => entry.field === field);

    return {
        actionVariant: override?.variant ?? settings.variant,
        clearIcon: override?.clear_icon ?? settings.clear_icon,
        clearTooltip: override?.clear_tooltip,
        copyFirst: override?.copy_first ?? settings.copy_first,
    };
}
