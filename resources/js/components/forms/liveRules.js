import { availableControl, normalizeFieldPath } from './validationErrors';

const fieldsSelector = 'input, select, textarea, [contenteditable="true"], button[data-picker-control]';
const controlSelector = 'input:not([type="hidden"]):not([type="submit"]):not([type="reset"]):not([type="button"]):not([type="image"]), select, textarea, [contenteditable="true"][role="textbox"], button[data-picker-control]';

export const isFormControl = (element) => element.matches?.(fieldsSelector);

export function fieldPath(element) {
    const name = element.dataset.validationField || element.name || element.closest('[data-form-field]')?.dataset.formField || element.id;
    return normalizeFieldPath(name);
}

const empty = (value) => value == null || (typeof value === 'string' && !value.trim()) || (Array.isArray(value) && !value.length);
const rule = (key, values) => ({ key: 'components.validation.' + key, values });
const choice = (element) => element.hasAttribute('data-picker-control') || element.tagName === 'SELECT' || element.type === 'radio' || element.getAttribute('role') === 'combobox';
const requiredRule = (element) => rule(element.type === 'checkbox' ? 'checkRequired' : choice(element) ? 'selectRequired' : 'required');
const dateControl = (element) => ['date', 'month', 'week', 'datetime-local', 'time'].includes(element.type);

export function validationValues(root, model, include = () => true) {
    const fields = root?.querySelectorAll(fieldsSelector) ?? [];
    const named = new Map();
    for (const element of fields) {
        const path = fieldPath(element);
        // The select-all checkbox participates in required validation, but has no submitted value.
        if (!path || element.matches(':disabled, [data-checkbox-parent], [type="submit"], [type="button"]:not([data-picker-control])')) continue;
        if (!named.has(path)) named.set(path, []);
        named.get(path).push(element);
    }

    function modelValue(path) {
        let value = model;
        for (const segment of path.split('.')) {
            if (value == null || !Object.hasOwn(value, segment)) return undefined;
            value = value[segment];
        }
        return value;
    }

    function get(path, element, type) {
        if (!path) return element?.value;
        const value = modelValue(path);
        if (value !== undefined) return value;
        const related = named.get(path) ?? [];
        const input = element ?? related[0];
        if (!input) return undefined;
        if (input.type === 'file') return Array.from(input.files ?? []);
        if (input.type === 'radio') return related.find((item) => item.checked)?.value;
        if (input.type === 'checkbox') return type === 'array' ? related.filter((item) => item.checked).map((item) => item.value) : input.checked;
        if (input.multiple && input.selectedOptions) return [...input.selectedOptions].map((option) => option.value);
        // With a null Vue option value, browsers expose the placeholder text as the native value.
        if (input.tagName === 'SELECT' && input.selectedOptions[0]?.hasAttribute('data-empty-option')) return '';
        if (input.hasAttribute('contenteditable')) return input.textContent;
        const hidden = related.filter((item) => item.type === 'hidden');
        if (type === 'array') return hidden.map((item) => item.value);
        if (input.getAttribute('role') === 'combobox') return hidden[0]?.value ?? '';
        return input.value;
    }

    get.modelValue = modelValue;
    return {
        get controls() { return [...fields].filter((element) => include(element) && element.matches(controlSelector) && availableControl(element)); },
        get,
    };
}

function conditionalRequired(rules, get) {
    const matches = (condition) => {
        if (!condition) return undefined;
        const value = get(condition.field);
        if (value === undefined) return undefined;
        return condition.values.some((option) => String(option) === String(value)
            || (typeof value === 'boolean' && String(option) === (value ? '1' : '0')));
    };
    return rules.required || matches(rules.requiredIf) === true || matches(rules.requiredUnless) === false
        || rules.requiredWith?.some((path) => !empty(get(path)))
        || rules.requiredWithout?.some((path) => empty(get(path)));
}

function nativeIssue(element, showEmpty) {
    if (element.hasAttribute('data-picker-control')) {
        return showEmpty && element.hasAttribute('required') && !element.value ? requiredRule(element) : null;
    }
    const validity = element.validity;
    if (!validity) {
        if (showEmpty && element.getAttribute('aria-required') === 'true' && empty(element.textContent)) return requiredRule(element);
        return null;
    }
    if (validity.badInput) return rule(dateControl(element) ? 'date' : 'number');
    if (validity.customError) {
        if (!showEmpty && empty(element.value)) return null;
        return { message: element.validationMessage };
    }
    if (validity.valueMissing) return showEmpty ? requiredRule(element) : null;
    if (showEmpty && element.required && typeof element.value === 'string' && element.value && !element.value.trim()) return requiredRule(element);
    if (validity.typeMismatch) return rule(element.type === 'email' ? 'email' : 'url');
    if (validity.rangeUnderflow) return rule(dateControl(element) ? 'earliestDate' : 'minimum', { min: element.min });
    if (validity.rangeOverflow) return rule(dateControl(element) ? 'latestDate' : 'maximum', { max: element.max });
    if (validity.stepMismatch) return rule('step', { step: element.step || 1 });
    if (validity.patternMismatch) return rule('pattern');
    if (element.value && element.minLength >= 0 && element.value.length < element.minLength) return rule('minLength', { min: element.minLength });
    if (element.value && element.maxLength >= 0 && element.value.length > element.maxLength) return rule('maxLength', { max: element.maxLength });
    return null;
}

function schemaFor(schema, path, get) {
    if (Object.hasOwn(schema, path)) return schema[path];
    const segments = path.split('.');
    let best;
    let specificity = -1;
    for (const pattern of Object.keys(schema)) {
        if (!pattern.includes('*')) continue;
        const parts = pattern.split('.');
        if (parts.length !== segments.length || !parts.every((part, index) => part === '*' || part === segments[index])) continue;
        const literals = parts.filter((part) => part !== '*').length;
        if (literals > specificity) { best = pattern; specificity = literals; }
    }
    if (get && best?.endsWith('.*')) {
        const parent = get(segments.slice(0, -1).join('.'));
        if (parent && typeof parent === 'object' && !Object.hasOwn(parent, segments.at(-1))) return undefined;
    }
    return schema[best];
}

export function fieldIssue(element, schema, get, showEmpty) {
    const native = nativeIssue(element, showEmpty);
    if (native) return native;
    const path = fieldPath(element);
    const rules = schemaFor(schema, path, get);
    return modelIssue(element, schema, get, showEmpty, path, rules, get(path, element, rules?.type));
}

function modelIssue(element, schema, get, showEmpty, path, rules, value) {
    const source = path.endsWith('_confirmation') ? path.slice(0, -'_confirmation'.length) : '';
    const same = rules?.same ?? (source && schemaFor(schema, source)?.confirmed ? source : undefined);
    if (!rules && !same) return null;
    const relative = (other) => {
        const segments = path.split('.');
        return get(other.split('.').map((part, index) => part === '*' ? segments[index] : part).join('.'));
    };
    if (same && relative(same) !== undefined && String(value ?? '') !== String(relative(same) ?? '') && (showEmpty || !empty(value))) {
        return same.split('.').at(-1) === 'password' ? { key: 'auth.password.confirmationMismatch' } : rule('same');
    }
    if (!rules) return null;
    if (rules.accepted && ![true, 1, '1', 'true', 'on', 'yes'].includes(value)) return showEmpty ? rule('checkRequired') : null;
    if (empty(value)) {
        if (showEmpty && conditionalRequired(rules, relative)) return requiredRule(element);
        if (Array.isArray(value) && rules.minItems > 0 && get.modelValue?.(path) !== undefined) return rule('minItems', { min: rules.minItems });
        return null;
    }
    if (rules.minFileKiB != null || rules.maxFileKiB != null) {
        const files = Array.isArray(value) ? value : [value];
        if (rules.minFileKiB != null && files.some((file) => file?.size < 1024 * rules.minFileKiB)) return rule('minFileKiB', { min: rules.minFileKiB });
        if (rules.maxFileKiB != null && files.some((file) => file?.size > 1024 * rules.maxFileKiB)) return rule('maxFileKiB', { max: rules.maxFileKiB });
    }
    if (typeof value === 'object' && rules.type === 'array') {
        const size = Object.keys(value).length;
        if (!size && showEmpty && conditionalRequired(rules, relative)) return requiredRule(element);
        if (rules.minItems != null && size < rules.minItems) return rule('minItems', { min: rules.minItems });
        if (rules.maxItems != null && size > rules.maxItems) return rule('maxItems', { max: rules.maxItems });
        for (const [key, member] of Object.entries(value)) {
            const child = path + '.' + key;
            const childRules = schemaFor(schema, child);
            if (!childRules) continue;
            const issue = modelIssue(element, schema, get, showEmpty, child, childRules, member);
            if (issue) return issue;
        }
        return null;
    }
    if (typeof value === 'object') return null;
    const text = String(value);
    if (rules.type === 'boolean' && ![true, false, 1, 0, '1', '0'].includes(value)) return rule('option');
    if (rules.enum && !rules.enum.some((option) => String(option) === text)) return rule('option');
    if (rules.type === 'integer' && !/^[+-]?\d+$/u.test(text)) return rule('integer');
    if (rules.type === 'numeric' || rules.type === 'integer') {
        const number = Number(text);
        if (!Number.isFinite(number) || !/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?$/iu.test(text)) return rule('number');
        if (rules.min != null && number < rules.min) return rule('minimum', { min: rules.min });
        if (rules.max != null && number > rules.max) return rule('maximum', { max: rules.max });
    }
    if (rules.type === 'email' || rules.type === 'url') {
        const probe = element.ownerDocument.createElement('input');
        probe.type = rules.type;
        probe.value = text;
        if (probe.validity.typeMismatch) return rule(rules.type);
    }
    if (rules.type === 'date' && !Number.isFinite(Date.parse(text))) return rule('date');
    const length = Array.from(text).length;
    if (rules.minLength != null && length < rules.minLength) return rule('minLength', { min: rules.minLength });
    if (rules.maxLength != null && length > rules.maxLength) return rule('maxLength', { max: rules.maxLength });
    return null;
}

export function fieldGuidance(element, schema, get) {
    // A lookup query filters choices. Its length and the stored ID do not describe the user's input.
    if (choice(element) || ['checkbox', 'search', 'range', 'color'].includes(element.type)
        || element.hasAttribute('list') || element.hasAttribute('data-tag-input')) return null;
    const rules = schemaFor(schema, fieldPath(element), get) ?? {};
    const type = element.type;
    if (type === 'email' || type === 'url') return rule(type);
    if (rules.type === 'email' || rules.type === 'url') return rule(rules.type);
    const minLength = rules.minLength ?? element.minLength;
    const maxLength = rules.maxLength ?? element.maxLength;
    if (minLength > 0) return rule('minLength', { min: minLength });
    if (maxLength > 0) return rule('maxLength', { max: maxLength });
    if (element.min || rules.min != null) return rule(dateControl(element) ? 'earliestDate' : 'minimum', { min: element.min || rules.min });
    if (element.max || rules.max != null) return rule(dateControl(element) ? 'latestDate' : 'maximum', { max: element.max || rules.max });
    if (rules.maxFileKiB != null) return rule('maxFileKiB', { max: rules.maxFileKiB });
    if (rules.minItems > 0) return rule('minItems', { min: rules.minItems });
    if (rules.maxItems != null) return rule('maxItems', { max: rules.maxItems });
    const path = fieldPath(element);
    if (rules.same || (path.endsWith('_confirmation') && schemaFor(schema, path.slice(0, -'_confirmation'.length))?.confirmed)) return rule('same');
    if (dateControl(element) || rules.type === 'date') return rule('date');
    if (rules.type === 'integer') return rule('integer');
    if (type === 'number' || rules.type === 'numeric') return rule('number');
    if (element.pattern) return rule('pattern');
    return null;
}
