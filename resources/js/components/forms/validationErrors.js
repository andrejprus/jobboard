import { toValue, useId } from 'vue';

export { apiValidationErrors as validationErrors } from '@/api/errors';

export function useFieldValidation(errors) {
    const prefix = useId();
    const id = (field) => `${prefix}-${field}-error`;
    const pick = (...fields) => Object.fromEntries(Object.entries(toValue(errors) ?? {}).filter(([path]) =>
        fields.some((field) => path === field || path.startsWith(`${field}.`))));
    const messages = (field) => Object.values(pick(field)).flat();
    const attrs = (field) => messages(field).length
        ? { 'aria-invalid': 'true', 'aria-describedby': id(field), 'aria-errormessage': id(field) }
        : {};

    return { id, messages, attrs, pick };
}

export function validationFieldId(path, fields) {
    let candidate = String(path ?? '');
    while (candidate) {
        if (Object.hasOwn(fields, candidate)) return fields[candidate];
        const separator = candidate.lastIndexOf('.');
        if (separator < 0) break;
        candidate = candidate.slice(0, separator);
    }
    return path;
}

const fieldSelector = 'input, select, textarea, [contenteditable="true"], [role="combobox"], button[id], fieldset[id][tabindex], [role="group"][id][tabindex]';
export const normalizeFieldPath = (field) => typeof field === 'string' ? field.replace(/\[([^\]]*)\]/g, (_, key) => key ? `.${key}` : '') : '';

export function availableControl(element) {
    if (element.matches(':disabled, [type="hidden"], [readonly], [aria-disabled="true"], [aria-readonly="true"]')
        || element.closest('[hidden], [inert], [aria-hidden="true"]')) return false;
    return typeof element.checkVisibility !== 'function' || element.checkVisibility({ visibilityProperty: true });
}

export function validationControl(scope, entries) {
    if (!scope) return null;
    const controls = [...scope.querySelectorAll(fieldSelector)].filter(availableControl);
    return controls.find((control) => entries.some((entry) => {
        if (entry.id && control.id === entry.id) return true;
        const path = normalizeFieldPath(entry.field);
        const name = normalizeFieldPath(control.getAttribute('name') || control.dataset.validationField || control.id);
        return Boolean(path && name && (path === name || path.startsWith(`${name}.`)));
    })) ?? null;
}
