const field = (key, label, type, extra = {}) => ({ key, label, type, ...extra });
const proficiency = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2', 'native']
    .map((value) => ({ value, label: value === 'native' ? 'Native speaker' : value }));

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

export const personal = [
    field('first_name', 'First name'),
    field('last_name', 'Last name'),
    field('headline', 'Professional headline', 'text', { maxlength: 150 }),
    field('avatar', 'Avatar URL', 'url'),
    field('country', 'Country'),
    field('city', 'City'),
    field('about', 'About you', 'textarea', { maxlength: 4000 }),
    ...contacts,
];

export const professional = [
    field('profession', 'Main profession'),
    field('specialization', 'Specialization'),
    field('additional_professions', 'Additional professions', 'list'),
    field('qualification', 'Qualification level'),
    field('experience_years', 'Years of professional experience', 'number', { min: 0, max: 100 }),
    field('technologies', 'Technologies', 'list'),
    field('industries', 'Industries', 'list'),
    field('achievements', 'Achievements', 'textarea', { maxlength: 4000 }),
    field('recommendations', 'Professional recommendations', 'textarea', { maxlength: 4000 }),
];

export const preferences = [
    field('desired_positions', 'Desired positions', 'list'),
    field('category_ids', 'Job categories', 'multi'),
    field('industries', 'Industries', 'list'),
    field('countries', 'Preferred countries', 'list'),
    field('cities', 'Preferred cities', 'list'),
    field('radius_km', 'Search radius (km)', 'number', { min: 0, max: 1000, step: 1 }),
    field('job_type_ids', 'Employment types', 'multi'),
    field('work_formats', 'Work formats', 'list'),
    field('schedule', 'Working schedule'),
    field('minimum_salary', 'Minimum salary', 'number', { min: 0 }),
    field('desired_salary', 'Desired salary', 'number', { min: 0 }),
    field('currency', 'Currency code', 'text', { maxlength: 3 }),
    field('salary_period', 'Salary period', 'select', { options: ['hour', 'month', 'year'].map((value) => ({ value, label: `Per ${value}` })) }),
    field('available_from', 'Available from', 'date'),
    field('travel', 'Open to business travel', 'checkbox'),
    field('relocate', 'Open to relocation', 'checkbox'),
];

export const localization = [
    field('locale', 'Preferred language code', 'text', { maxlength: 8 }),
    field('timezone', 'Time zone (e.g. Europe/Vilnius)'),
];

const place = [field('country', 'Country'), field('city', 'City')];
const period = [field('starts_at', 'Start date', 'date'), field('ends_at', 'End date', 'date')];
const proficiencies = ['speaking', 'writing', 'reading', 'listening'].map((key) => field(key, key.charAt(0).toUpperCase() + key.slice(1), 'select', { options: proficiency }));

export const entryFields = {
    work: [
        field('position', 'Position', 'text', { required: true }),
        field('company', 'Company', 'text', { required: true }),
        field('job_type_id', 'Employment type', 'select'),
        field('current', 'Current position', 'checkbox'),
        ...place,
        ...period,
        field('duties', 'Responsibilities', 'textarea', { maxlength: 4000 }),
        field('achievements', 'Achievements', 'textarea', { maxlength: 4000 }),
        field('technologies', 'Technologies', 'list'),
        field('skill_ids', 'Professional skills', 'multi'),
    ],
    education: [
        field('institution', 'Institution', 'text', { required: true }),
        field('specialty', 'Specialty'),
        field('education_level', 'Education level'),
        field('qualification', 'Qualification'),
        ...place,
        ...period,
        field('description', 'Description', 'textarea', { maxlength: 4000 }),
    ],
    certificate: [
        field('name', 'Certificate', 'text', { required: true }),
        field('issuer', 'Issuing organization', 'text', { required: true }),
        field('issued_at', 'Issued on', 'date'),
        field('expires_at', 'Expires on', 'date'),
        field('credential_id', 'Credential ID'),
        field('verification_url', 'Verification URL', 'url'),
        field('document', 'Certificate document', 'file', { accept: '.pdf,application/pdf' }),
    ],
    language: [
        field('language', 'Language', 'text', { required: true }),
        field('proficiency', 'Overall level', 'select', { required: true, options: proficiency }),
        ...proficiencies,
        field('certified', 'Language certificate available', 'checkbox'),
    ],
    skill: [
        field('skill_id', 'Professional skill', 'select', { required: true }),
        field('proficiency', 'Proficiency'),
        field('years', 'Years of experience', 'number', { min: 0, max: 100 }),
        field('last_used_at', 'Last used', 'date'),
        field('proof_url', 'Certificate or portfolio URL', 'url'),
    ],
};

export function formValues(data, fields) {
    return Object.fromEntries(fields.map(({ key, type }) => [key, type === 'list' ? (data?.[key] ?? []).join(', ') : data?.[key]]));
}

export function fieldPayload(form, fields) {
    return Object.fromEntries(fields.filter(({ key }) => form[key] !== undefined).map(({ key, type }) => {
        if (type === 'list') return [key, String(form[key] ?? '').split(',').map((part) => part.trim()).filter(Boolean)];
        return [key, form[key] === '' ? null : form[key]];
    }));
}
