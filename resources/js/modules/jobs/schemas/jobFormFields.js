import { ApplicationMethod, JobContactVisibility, JobPriority, JobWorkMode, SalaryTaxType } from '@/generated/enums';
import { onSiteWorkFormatCode } from '../utils/jobPresentation';
import { isCalendarDate } from '../utils/jobDates';
import { richTextPlain, safeRichTextUrl } from '@/components/forms/richTextContent';
import { useLanguageStore } from '@/stores/language';

export const steps = [
    { value: 'basics', icon: 'jobs', labelKey: 'common.ui.vacancy-details' },
    { value: 'description', icon: 'document', labelKey: 'editor.referenceDescription' },
    { value: 'location', icon: 'location', labelKey: 'jobs.editor.locationAndPay' },
    { value: 'qualifications', icon: 'education', labelKey: 'jobForm.ui.qualifications' },
    { value: 'conditions', icon: 'settings', labelKey: 'company.public.field.work_conditions' },
    { value: 'application', icon: 'email', labelKey: 'navigation.admin.applications' },
    { value: 'preview', icon: 'view', labelKey: 'common.ui.preview' },
];

export const taskLists = {
    responsibilities: 'candidate.profile.responsibilities',
    requirements: 'jobs.editor.requirements',
    preferred_qualifications: 'jobs.editor.preferredQualifications',
    benefits: 'jobForm.benefits.additional',
};

export const jobDescriptionLimits = {
    summary: 500,
    descriptionMin: 50,
    descriptionMax: 30000,
    listCount: 50,
    listItem: 500,
    hiringProcess: 5000,
};

const workModes = Object.values(JobWorkMode);
export function canonicalWorkMode(value) {
    return value === onSiteWorkFormatCode ? JobWorkMode.Office : workModes.find((mode) => mode === value);
}

export function workModeRows(rows = [], current) {
    const accepted = new Map();
    for (const row of rows) {
        const code = canonicalWorkMode(row.code);
        if (code && !accepted.has(code)) accepted.set(code, { ...row, code });
    }
    const historical = rows.find((row) => row.code === current);
    if (historical && !canonicalWorkMode(current)) accepted.set(current, historical);
    return optionRows([...accepted.values()], 'code', canonicalWorkMode(current) ?? current);
}

export function draftPayload(form) {
    const workMode = canonicalWorkMode(form.work_format);
    if (!workMode) return form;
    const payload = { ...form, work_mode: workMode };
    delete payload.work_format;
    return payload;
}

export function defaults() {
    return {
        title: '', category_id: null, subcategory_id: null, profession_id: null, specialization_id: null, additional_category_ids: [],
        job_type_id: null, language: 'en', work_format: onSiteWorkFormatCode, expires_on: null,
        career_level: null, department_id: null, company_office_id: null, recruiter_id: null, priority: JobPriority.Normal, openings: 1,
        summary: '', description: { type: 'doc', content: [{ type: 'paragraph' }] }, responsibilities: [],
        requirements: [], preferred_qualifications: [], benefits: [], benefit_codes: [], hiring_process: '', hiring_process_document: null, education_level: null,
        salary: { min: null, max: null, currency: null, period: null, basis: SalaryTaxType.Unknown, negotiable: false, visible: true },
        location: { country: null, region_id: null, city_id: null, city_name: '', address: '', postal_code: '', latitude: null, longitude: null,
            remote_countries: [], relocation: false, visa_sponsorship: false },
        additional_locations: [],
        required_skill_ids: [], preferred_skill_ids: [], languages: [], experience_min: null, experience_max: null, certificates: [],
        required_certification_ids: [], preferred_certification_ids: [],
        conditions: { weekly_hours: null, schedule: '', schedule_type: null, contract_type: null, starts_on: null, application_deadline: null,
            probation_months: null, probation_period: null, probation_period_unit: null, business_travel_required: null, travel_percent: null },
        application: { method: ApplicationMethod.Internal, external_url: '', resume_required: true, resume_upload_allowed: true, cover_letter_required: false },
        contact: { visibility: JobContactVisibility.Hidden, name: '', email: '', phone: '' },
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
    for (const name of [...Object.keys(taskLists), 'benefit_codes', 'additional_locations', 'additional_category_ids', 'required_skill_ids',
        'preferred_skill_ids', 'languages', 'certificates', 'required_certification_ids', 'preferred_certification_ids', 'screening_questions']) {
        if (!Array.isArray(values[name])) values[name] = [];
    }
    values.description ??= initial.description;
    values.location.remote_countries ??= [];
    for (const setting of ['resume_required', 'resume_upload_allowed', 'cover_letter_required']) {
        values.application[setting] = [true, 1, '1'].includes(values.application[setting] ?? initial.application[setting]);
    }
    if (!Object.hasOwn(form, 'expires_on') && isCalendarDate(values.conditions.application_deadline)) {
        values.expires_on = values.conditions.application_deadline;
    }
    if (values.conditions.probation_period == null && values.conditions.probation_months != null) {
        values.conditions.probation_period = values.conditions.probation_months;
        values.conditions.probation_period_unit = 'months';
    }
    values.conditions.probation_months = null;
    if (values.conditions.business_travel_required == null && values.conditions.travel_percent > 0) {
        values.conditions.business_travel_required = true;
    }

    return values;
}

const descriptiveFields = ['summary', 'description', 'hiring_process', 'hiring_process_document', ...Object.keys(taskLists), 'benefit_codes'];
const fieldsByStage = {
    basics: ['title', 'category_id', 'subcategory_id', 'profession_id', 'specialization_id', 'additional_category_ids',
        'job_type_id', 'language', 'work_format', 'career_level', 'department_id', 'recruiter_id', 'priority', 'openings'],
    description: descriptiveFields,
    location: ['salary', 'location', 'additional_locations', 'company_office_id'],
    qualifications: ['education_level', 'required_skill_ids', 'preferred_skill_ids', 'experience_min', 'experience_max', 'languages', 'certificates',
        'required_certification_ids', 'preferred_certification_ids'],
    conditions: ['conditions', 'expires_on'],
    application: ['application', 'contact', 'screening_questions'],
};
const stages = new Map(Object.entries(fieldsByStage).flatMap(([stage, fields]) => fields.map((field) => [field, stage])));

export const fieldStage = (field) => stages.get(field.split('.')[0]) ?? 'preview';
export const fieldId = (field) => 'job-form-' + field.replaceAll('.', '-');

export function sectionSnapshots(form) {
    return Object.fromEntries(Object.entries(fieldsByStage)
        .map(([stage, fields]) => [stage, JSON.stringify(fields.map((field) => form[field]))]));
}

export function fieldSnapshot(form, field) {
    return JSON.stringify(field.split('.').reduce((value, part) => value?.[part], form));
}

export const documentText = richTextPlain;

function validateDescription(form, text) {
    const limits = jobDescriptionLimits;
    const errors = {};
    const length = (value) => [...value.trim()].length;
    if (length(form.summary) > limits.summary) errors.summary = [text('jobForm.errors.summaryMax')];
    const description = length(documentText(form.description));
    if (description < limits.descriptionMin) errors.description = [text('jobs.editor.validation.description')];
    if (description > limits.descriptionMax) errors.description = [text('jobForm.errors.descriptionMax')];
    for (const field of Object.keys(taskLists)) {
        const entries = form[field];
        if (entries.length > limits.listCount) {
            errors[field] = [text('jobForm.errors.listCount')];
            continue;
        }
        entries.forEach((value, index) => {
            if (length(value) > limits.listItem) errors[`${field}.${index}`] = [text('jobForm.errors.listItemMax')];
        });
    }
    if (length(documentText(form.hiring_process_document ?? form.hiring_process)) > limits.hiringProcess) {
        errors.hiring_process_document = [text('jobForm.errors.hiringMax')];
    }
    return errors;
}

function comparableSalary(value) {
    const match = /^(\d{1,10})(?:\.(\d{1,4}))?$/.exec(String(value ?? ''));
    return match ? BigInt(match[1] + (match[2] ?? '').padEnd(4, '0')) : null;
}

export function validateStep(step, form, text) {
    if (step === 'description') return validateDescription(form, text);
    const messages = {};
    if (step === 'basics') {
        const titleLength = [...form.title.trim()].length;
        if (titleLength < 3) messages.title = [text('jobs.editor.validation.title')];
        else if (titleLength > 150) messages.title = [text('jobForm.errors.titleMax')];
        for (const [field, key] of Object.entries({
            category_id: 'category', job_type_id: 'employmentType', language: 'language',
            work_format: 'format', career_level: 'level', priority: 'priority',
        })) {
            if (!form[field]) messages[field] = [text('jobs.editor.validation.' + key)];
        }
        if (!Number.isInteger(Number(form.openings)) || form.openings < 1 || form.openings > 1000) {
            messages.openings = [text('jobs.editor.validation.openings')];
        }
    }
    if (step === 'location') {
        if (form.work_format !== JobWorkMode.Remote && !form.location.country) {
            messages['location.country'] = [text('jobs.editor.validation.country')];
        }
        form.additional_locations.forEach((place, index) => {
            if (!place.country) messages[`additional_locations.${index}.country`] = [text('jobs.editor.validation.country')];
            else if (!place.city_id) messages[`additional_locations.${index}.city_id`] = [text('geography.chooseCity')];
        });
        const minimum = comparableSalary(form.salary.min);
        const maximum = comparableSalary(form.salary.max);
        for (const [name, value] of [['min', minimum], ['max', maximum]]) {
            if (form.salary[name] != null && form.salary[name] !== '' && (value === null || value > 10000000000000n)) {
                messages['salary.' + name] = [text('jobForm.errors.salaryAmount')];
            }
        }
        if (minimum !== null && maximum !== null && minimum > maximum) {
            messages['salary.max'] = [text('jobs.editor.validation.salary')];
        }
        if (minimum !== null || maximum !== null) {
            if (!form.salary.currency) messages['salary.currency'] = [text('jobForm.errors.salaryCurrency')];
            if (!form.salary.period) messages['salary.period'] = [text('jobForm.errors.salaryPeriod')];
        }
    }
    if (step === 'conditions') {
        const conditions = form.conditions;
        const deadline = conditions.application_deadline;
        if (isCalendarDate(deadline) && form.expires_on && form.expires_on < deadline) messages.expires_on = [text('jobForm.errors.expiryOrder')];
        if (isCalendarDate(deadline) && conditions.starts_on && conditions.starts_on < deadline) {
            messages['conditions.starts_on'] = [text('jobForm.errors.startOrder')];
        }
        if (conditions.probation_period != null && conditions.probation_period !== '' && !conditions.probation_period_unit) {
            messages['conditions.probation_period_unit'] = [text('jobForm.errors.probationUnit')];
        }
    }
    if (step === 'application' && form.application.method === ApplicationMethod.External && !safeRichTextUrl(form.application.external_url)) {
        messages['application.external_url'] = [text('editor.invalidUrl')];
    }
    return messages;
}

export function optionRows(rows = [], key = 'id', selected = []) {
    const options = rows.map((row) => ({ value: row[key], label: row.name }));
    const values = new Set(options.map(({ value }) => String(value)));
    for (const value of [selected].flat()) {
        if (value != null && value !== '' && !values.has(String(value))) {
            options.push({ value, label: useLanguageStore().text('common.reference.unavailable') });
        }
    }
    return options;
}

export function enumRows(items, text, prefix = 'jobForm.choice.') {
    return (items ?? []).map((value) => ({ value, label: text(prefix + value) }));
}
