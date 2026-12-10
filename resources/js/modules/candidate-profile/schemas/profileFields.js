const field = (key, labelKey, type, extra = {}) => ({ key, labelKey, type, ...extra });

export const contacts = [
    field('phone', 'candidate.profile.phone', 'tel'),
    field('website', 'candidate.profile.website', 'url'),
    field('portfolio', 'candidate.ui.portfolio', 'url'),
    field('github', 'candidate.profile.github', 'url'),
    field('gitlab', 'candidate.profile.gitlab', 'url'),
    field('linkedin', 'candidate.profile.linkedin', 'url'),
    field('behance', 'candidate.profile.behance', 'url'),
    field('dribbble', 'candidate.profile.dribbble', 'url'),
    field('other_links', 'candidate.profile.additionalLinks', 'list'),
];

export const localization = [
    field('locale', 'candidate.settings.preferredLanguageCode', 'text', { maxlength: 8 }),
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
