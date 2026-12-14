import { createPinia } from 'pinia';
import { ref } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fixtureQueryPlugin } from '../../../../../../../tests/js/helpers';
import api from '@/api/client';
import { richTextFromPlain } from '@/components/forms/richTextContent';
import { completeValues, initialValues, jobPayload } from '../fields';
import JobFields from '../JobFields.vue';

vi.mock('@/api/client', async (original) => ({ ...await original(), default: { get: vi.fn() } }));

const basic = {
    title: 'Manager', description: 'Manage the company operations and coordinate improvements with our team.',
    category_id: 8, job_type_id: 2, location: 'Vilnius', salary_range: 'Negotiable',
};
const job = { ...basic, id: 33, company_id: 1, status: 'active' };
let wrapper;

afterEach(() => {
    wrapper?.unmount();
    wrapper = undefined;
});

describe('admin job editor', () => {
    it('sends only allowed fields and keeps quick changes when opening all vacancy sections', () => {
        const original = { ...job, form: { subcategory_id: 55, category_id: 8, description: richTextFromPlain(job.description) } };
        const fields = initialValues(original);
        expect(jobPayload(fields, original)).toEqual(basic);
        fields.description = 'Updated description';
        fields.category_id = 3;
        const full = completeValues(fields);
        const { form } = jobPayload(full, original);
        expect(form).toMatchObject({
            title: job.title, category_id: 3, subcategory_id: null,
            description: richTextFromPlain('Updated description'), location: { city_name: 'Vilnius' },
        });
        expect(form).not.toHaveProperty('company_id');
        expect(form).not.toHaveProperty('status');
        expect(original.form.subcategory_id).toBe(55);
        const draft = completeValues({ ...initialValues(null), ...basic, company_id: 1 });
        expect(jobPayload(draft)).toMatchObject({ company_id: 1, salary_range: basic.salary_range });
        draft.form.salary.visible = false;
        expect(jobPayload(draft)).not.toHaveProperty('salary_range');
    });

    it('opens the shared sections with admin-only options, maps nested validation and keeps the original untouched', async () => {
        const jobRecord = {
            ...job, form: { title: basic.title, description: richTextFromPlain(basic.description), summary: 'Original',
                salary: { min: '1300', period: 'monthly', currency: 'EUR' }, career_level: 'senior', work_format: 'remote' },
        };
        api.get.mockImplementation(async (path) => {
            if (path === '/v1/admin/jobs/form-options') return { data: { data: {
                company: { id: 1 }, can_manage_departments: true,
                references: {
                    categories: [], employment_types: [], countries: [], education_levels: [],
                    experience_levels: [], languages: [], work_formats: [], language_levels: [], currencies: [], contract_types: [],
                }, priorities: ['normal'], departments: [], recruiters: [], salary_periods: [], salary_bases: [],
                question_types: [], contact_visibilities: [], schedule_types: [],
            } } };
            return { data: { data: [], meta: { current_page: 1, last_page: 1, total: 0 } } };
        });
        const fields = ref(initialValues(jobRecord));
        expect(fields.value.optionsReady).toBe(false);
        wrapper = mount(JobFields, { attachTo: document.body, props: { modelValue: fields.value, errors: {} },
            global: { plugins: [createPinia(), fixtureQueryPlugin()] } });
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(fields.value.optionsReady).toBe(true);
        expect(jobPayload(fields.value, jobRecord)).not.toHaveProperty('optionsReady');
        expect(api.get).toHaveBeenCalledWith('/v1/admin/jobs/form-options', expect.objectContaining({ params: expect.objectContaining({ company_id: 1 }) }));
        expect(wrapper.findAll('.ui-accordion-trigger')).toHaveLength(6);
        expect(wrapper.find('[name=new_department]').exists()).toBe(false);
        await wrapper.setProps({ errors: { 'form.summary': ['Please review this field.'] } });
        expect(wrapper.findAll('.ui-accordion-trigger')[1].attributes('aria-expanded')).toBe('true');
        expect(wrapper.text()).toContain('Please review this field.');
        await wrapper.get('[name=summary]').setValue('Updated');
        expect(jobPayload(fields.value, jobRecord).form.summary).toBe('Updated');
        expect(jobRecord.form.summary).toBe('Original');
        expect(api.get.mock.calls.some(([path]) => path.includes('/employer/'))).toBe(false);
    });
});
