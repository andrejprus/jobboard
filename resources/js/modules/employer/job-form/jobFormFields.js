export const steps = [
    { value: 'basics', label: 'Vacancy details' },
    { value: 'description', label: 'Description' },
    { value: 'location', label: 'Location and pay' },
    { value: 'qualifications', label: 'Qualifications' },
    { value: 'conditions', label: 'Working conditions' },
    { value: 'application', label: 'Applications' },
    { value: 'preview', label: 'Preview' },
];

export const taskLists = {
    responsibilities: 'Responsibilities',
    requirements: 'Requirements',
    preferred_qualifications: 'Preferred qualifications',
    benefits: 'Benefits',
};

export function defaults() {
    return {
        title: '', category_id: null, subcategory_id: null, job_type_id: null, language: 'en', work_format: 'onsite',
        career_level: null, department_id: null, recruiter_id: null, priority: 'normal', openings: 1,
        summary: '', description: { type: 'doc', content: [{ type: 'paragraph' }] }, responsibilities: [],
        requirements: [], preferred_qualifications: [], benefits: [], hiring_process: '', education_level: null,
        salary: { min: null, max: null, currency: null, period: null, basis: 'unknown', negotiable: false, visible: true },
        location: { country: null, region_id: null, city_id: null, city_name: '', postal_code: '', latitude: null, longitude: null,
            remote_countries: [], relocation: false, visa_sponsorship: false },
        required_skill_ids: [], preferred_skill_ids: [], languages: [], experience_min: null, experience_max: null, certificates: [],
        conditions: { weekly_hours: null, schedule: '', contract_type: null, starts_on: null, application_deadline: null,
            probation_months: null, travel_percent: null },
        application: { method: 'internal', external_url: '', resume_required: true, cover_letter_required: false },
        contact: { visibility: 'hidden', name: '', email: '', phone: '' },
        screening_questions: [],
    };
}

export function hydrate(form = {}) {
    const initial = defaults();
    const values = {
        ...initial,
        ...form,
        salary: { ...initial.salary, ...form.salary },
        location: { ...initial.location, ...form.location },
        conditions: { ...initial.conditions, ...form.conditions },
        application: { ...initial.application, ...form.application },
        contact: { ...initial.contact, ...form.contact },
    };
    for (const name of ['title', 'summary', 'hiring_process']) values[name] ??= '';
    for (const name of [...Object.keys(taskLists), 'required_skill_ids', 'preferred_skill_ids', 'languages', 'certificates', 'screening_questions']) {
        if (!Array.isArray(values[name])) values[name] = [];
    }
    values.description ??= initial.description;
    values.location.remote_countries ??= [];

    return values;
}

const stages = {
    title: 'basics', category_id: 'basics', subcategory_id: 'basics', job_type_id: 'basics',
    language: 'basics', work_format: 'basics', career_level: 'basics', department_id: 'basics',
    recruiter_id: 'basics', priority: 'basics', openings: 'basics',
    summary: 'description', description: 'description', hiring_process: 'description',
    ...Object.fromEntries(Object.keys(taskLists).map((field) => [field, 'description'])),
    salary: 'location', location: 'location',
    education_level: 'qualifications', required_skill_ids: 'qualifications', preferred_skill_ids: 'qualifications',
    experience_min: 'qualifications', experience_max: 'qualifications', languages: 'qualifications', certificates: 'qualifications',
    conditions: 'conditions', application: 'application', contact: 'application', screening_questions: 'application',
};

export const fieldStage = (field) => stages[field.split('.')[0]] ?? 'preview';
export const fieldId = (field) => 'job-form-' + field.replaceAll('.', '-');

export function lines(value) {
    return String(value ?? '').split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
}

export function documentText(node) {
    if (!node) return '';
    if (node.type === 'text') return node.text ?? '';
    if (node.type === 'hardBreak') return '\n';
    const separator = ['paragraph', 'heading'].includes(node.type) ? '' : '\n';
    return (node.content ?? []).map(documentText).join(separator);
}

export function validateStep(step, form) {
    const messages = {};
    if (step === 'basics') {
        if (form.title.trim().length < 3) messages.title = ['Enter a title of at least 3 characters.'];
        for (const [field, label] of Object.entries({
            category_id: 'category', job_type_id: 'employment type', language: 'vacancy language',
            work_format: 'work format', career_level: 'career level', priority: 'priority',
        })) {
            if (!form[field]) messages[field] = [`Choose a ${label}.`];
        }
        if (!form.openings || form.openings < 1 || form.openings > 1000) messages.openings = ['Enter between 1 and 1,000 openings.'];
    }
    if (step === 'description' && documentText(form.description).trim().length < 50) {
        messages.description = ['Enter at least 50 characters in the description.'];
    }
    if (step === 'location') {
        if (form.work_format !== 'remote' && !form.location.country) messages['location.country'] = ['Choose the workplace country.'];
        if (form.salary.min != null && form.salary.max != null && Number(form.salary.min) > Number(form.salary.max)) {
            messages['salary.max'] = ['The maximum must be at least the minimum salary.'];
        }
    }
    return messages;
}

export function optionRows(rows = [], key = 'id') {
    return rows.map((row) => ({ value: row[key], label: row.name }));
}

export function enumRows(items = []) {
    const words = { onsite: 'On-site', mid: 'Mid-level', internal: 'Apply on JobBoard', external: 'External application page' };
    return items.map((value) => ({ value, label: words[value] ?? value.replaceAll('_', ' ').replace(/^./u, (character) => character.toUpperCase()) }));
}
