import type { ComputedRef, InjectionKey } from 'vue';
import type { JobFieldActions } from '@/types/openapi.generated';
import { resolveFieldActionAppearance } from '@/components/forms/fieldActionAppearance';
import registry from '../../../../../database/data/forms/job-field-actions.json';

export const jobFieldActionsKey: InjectionKey<ComputedRef<JobFieldActions | undefined>> = Symbol('jobFieldActions');
export const jobActionFields = registry.fields;

const fields = new Map(jobActionFields.map((field) => [field.key, field]));

export function resolveJobFieldActions(name: string, settings?: JobFieldActions) {
    const field = fields.get(name);
    if (!settings || !field) return;

    return {
        clearable: !settings.hide_clear.some((key) => key === name),
        copyable: field.copy === true && settings.enable_copy.some((key) => key === name),
        reset: settings.enable_reset.some((key) => key === name) ? field.reset : undefined,
        ...resolveFieldActionAppearance(name, settings),
    };
}
