import { basicFields, legalFields, privacyFields } from '@/modules/companies/components/manager/companyManagementFields';
import { richTextPlain } from '@/components/forms/richTextContent';

export const identity = {
    employee_count: ['number', null, 'company.editor.field.employee_count'],
    founded_year: ['number', null, 'company.editor.field.founded_year'],
    short_description: ['textarea', 500, 'company.editor.summary'],
};
export const registration = {
    legal_name: ['text', 250, 'company.editor.field.legal_name'],
    registration_number: ['text', 100, 'company.editor.field.registration_number'],
    vat_number: ['text', 100, 'company.editor.field.vat_number'],
    legal_address: ['text', 255, 'company.editor.field.legal_address'],
    office_address: ['text', 255, 'company.editor.field.office_address'],
    email: ['email', 255, 'common.ui.email'],
    phone: ['tel', 100, 'company.public.phone'],
};
export const contacts = {
    public_address: ['text', 255, 'company.editor.publicAddress'],
    postal_code: ['text', 20, 'company.editor.postalCode'],
    public_email: ['email', 255, 'company.editor.publicEmail'],
    public_phone: ['tel', 100, 'company.editor.publicPhone'],
    office_hours: ['text', 255, 'company.public.field.office_hours'],
    careers_url: ['url', 255, 'company.public.field.careers_url'],
    office_latitude: ['decimal', null, 'company.public.field.office_latitude'],
    office_longitude: ['decimal', null, 'company.public.field.office_longitude'],
    arrival_instructions: ['textarea', 2000, 'company.public.field.arrival_instructions'],
    accessibility_info: ['textarea', 2000, 'company.public.field.accessibility_info'],
};
export const links = {
    logo: ['url', 255, 'company.editor.field.logo'],
    cover_url: ['url', 255, 'company.editor.field.cover_url'],
    linkedin_url: ['url', 255, 'company.editor.linkedin'],
    facebook_url: ['url', 255, 'company.editor.facebook'],
};
export const narratives = {
    description: 'company.editor.field.description', history: 'company.editor.field.history',
    mission: 'company.public.field.mission', culture: 'company.editor.field.culture',
    work_conditions: 'company.public.field.work_conditions', benefits: 'company.public.field.benefits',
    development: 'company.public.field.development', hiring_process: 'editor.hiringProcess',
};
export const lists = { social_links: 'company.editor.field.social_links', office_photos: 'company.editor.field.office_photos' };
const fields = [
    ...Object.keys(identity), ...Object.keys(registration), ...Object.keys(contacts), ...Object.keys(links),
    'industry_id', 'country_code', 'region_id', 'city_id', 'company_size', 'products_services', 'company_languages',
];
const managementFields = [
    ...Object.keys(basicFields), ...Object.keys(legalFields),
    'profile_visibility', 'privacy', 'translations', 'work_modes', 'employment_types', 'workplace', 'career', 'compensation', 'settings',
];
const collections = ['offices', 'departments', 'contacts', 'company_social_links', 'catalog_selections', 'hiring_stages', 'certifications'];

function managementValues(editor, source) {
    const profile = Object.fromEntries(managementFields.map(key => [key, source[key] ?? null]));
    profile.profile_visibility ??= 'public';
    profile.privacy = Object.fromEntries(privacyFields.map(key => [key, source.privacy?.[key] ?? true]));
    for (const key of ['translations', 'workplace', 'career', 'compensation', 'settings']) {
        profile[key] = { ...profile[key] };
    }
    for (const key of ['notification_preferences', 'application_notification_preferences', 'candidate_message_preferences']) {
        profile.settings[key] = { ...profile.settings[key] };
    }
    profile.work_modes ??= [];
    profile.employment_types ??= [];
    const rows = Object.fromEntries(collections.map(key => [key, editor[key] ?? []]));
    rows.certifications = rows.certifications.map(({ verification_status: _status, ...row }) => row);
    rows.catalog_selections = rows.catalog_selections.map(row => ({ ...row, details: { ...row.details } }));
    // Editing nested collections must not change the source shown in the detail dialog.
    return JSON.parse(JSON.stringify({ profile, ...rows }));
}

export function initialValues(record) {
    const editor = record?.editor ?? {};
    const source = editor.profile ?? {};
    const form = Object.fromEntries(fields.map(key => [key, source[key] ?? null]));
    form.company_languages = [...(source.company_languages ?? [])];
    form.name = record?.name ?? '';
    form.website = record?.website ?? '';
    form.logo = editor.logo ?? null;
    if (!record) form.owner_id = null;
    for (const key of Object.keys(narratives)) {
        const values = key === 'description' ? editor : source;
        form[key] = values[key + '_document'] ?? values[key] ?? '';
    }
    for (const key of Object.keys(lists)) form[key] = source[key]?.join('\n') ?? '';
    form.management = managementValues(editor, source);
    form.options = Object.fromEntries(Object.entries(editor).filter(([key]) => key.endsWith('_options')));
    return form;
}

const changed = (a, b) => JSON.stringify(a) !== JSON.stringify(b);
const clean = value => typeof value === 'string' ? value.trim() || null : value;
const urls = value => (value ?? '').split(/\r?\n/).map(line => line.trim()).filter(Boolean);

export function companyPayload(form, record) {
    const original = initialValues(record);
    const data = { name: form.name.trim() };
    if (!record) data.owner_id = form.owner_id;
    if (record?.editor?.profile_revision != null) data.profile_revision = record.editor.profile_revision;
    for (const key of ['website', ...fields]) {
        if (changed(clean(form[key]), clean(original[key]))) data[key] = clean(form[key]);
    }
    for (const key of Object.keys(lists)) {
        if (changed(urls(form[key]), urls(original[key]))) data[key] = urls(form[key]);
    }
    for (const key of Object.keys(narratives)) {
        const value = form[key];
        if (!changed(value, original[key])) continue;
        if (typeof value !== 'string' && value && richTextPlain(value).trim()) data[key + '_document'] = value;
        else data[key] = typeof value === 'string' ? clean(value) : null;
    }
    for (const key of managementFields) {
        const value = form.management.profile[key];
        if (changed(value, original.management.profile[key])) data[key] = value;
    }
    for (const key of collections) {
        if (changed(form.management[key], original.management[key])) data[key] = form.management[key];
    }
    return data;
}
