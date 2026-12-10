import { toValue, useId } from 'vue';

export { apiValidationErrors as validationErrors } from '@/api/errors';

export function useFieldValidation(errors) {
    const prefix = useId();
    const id = (field) => `${prefix}-${field}-error`;
    const messages = (field) => Object.entries(toValue(errors) ?? {}).flatMap(([path, notes]) =>
        path === field || path.startsWith(`${field}.`) ? notes : []);
    const attrs = (field) => messages(field).length ? { 'aria-invalid': 'true', 'aria-describedby': id(field) } : {};

    return { id, messages, attrs };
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
