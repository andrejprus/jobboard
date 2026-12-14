import { richTextFromPlain, richTextPlain } from '@/components/forms/richTextContent';
import { draftPayload, hydrate } from '@/modules/jobs/schemas/jobFormFields';

export function initialValues(record) {
    const source = record?.form;
    const values = {
        company_id: record?.company_id ?? null,
        title: record?.title ?? '', description: record?.description ?? '', location: record?.location ?? '',
        category_id: record?.category_id ?? null, job_type_id: record?.job_type_id ?? null,
        salary_range: record?.salary_range ?? '', skills: record?.skills ?? [], source,
    };
    // Structured location and pay are projections. Only the full form may change them.
    return source && (source.salary || source.location?.country || source.application || source.company_office_id)
        ? completeValues(values) : values;
}

export function completeValues(values) {
    const { company_id, skills, title, description, category_id, job_type_id, salary_range, source } = values;
    const form = hydrate(JSON.parse(JSON.stringify(source ?? {})));
    if (category_id !== form.category_id) {
        Object.assign(form, { subcategory_id: null, profession_id: null, specialization_id: null, additional_category_ids: [] });
    }
    if (description.trim() !== richTextPlain(form.description).trim()) form.description = richTextFromPlain(description);
    Object.assign(form, { title, category_id, job_type_id });
    if (!form.location.country && !form.location.city_id && !form.location.city_name && values.location) {
        form.location.city_name = values.location;
    }
    const legacySalary = form.salary.min == null && form.salary.max == null ? salary_range : '';
    return { company_id, skills, form, salary_range: legacySalary, optionsReady: false };
}

export function jobPayload(fields, record) {
    const { form, title, description, location, category_id, job_type_id, salary_range } = fields;
    const company = record ? {} : { company_id: fields.company_id };
    if (!form) return { ...company, title, description, location, category_id, job_type_id, salary_range: salary_range || null };
    const manualSalary = form.salary.visible && form.salary.min == null && form.salary.max == null;
    return {
        ...company, form: draftPayload(form),
        ...(manualSalary && salary_range !== (record?.salary_range ?? '') ? { salary_range: salary_range || null } : {}),
    };
}
