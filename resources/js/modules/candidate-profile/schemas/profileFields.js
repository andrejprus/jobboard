const field = (key, label, type, extra = {}) => ({ key, label, type, ...extra });

export const contacts = [
    field('phone', 'Phone', 'tel'),
    field('website', 'Personal website', 'url'),
    field('portfolio', 'Portfolio', 'url'),
    field('github', 'GitHub', 'url'),
    field('gitlab', 'GitLab', 'url'),
    field('linkedin', 'LinkedIn', 'url'),
    field('behance', 'Behance', 'url'),
    field('dribbble', 'Dribbble', 'url'),
    field('other_links', 'Other professional links', 'list'),
];

export const localization = [
    field('locale', 'Preferred language code', 'text', { maxlength: 8 }),
];

export function formValues(data, fields) {
    return Object.fromEntries(fields.map(({ key, type }) => [key, type === 'list' ? (data?.[key] ?? []).join(', ') : data?.[key]]));
}

export function fieldPayload(form, fields) {
    return Object.fromEntries(fields.filter(({ key }) => form[key] !== undefined).map(({ key, type }) => {
        if (type === 'list') return [key, String(form[key] ?? '').split(',').map((part) => part.trim()).filter(Boolean)];
        return [key, form[key] === '' ? null : form[key]];
    }));
}
