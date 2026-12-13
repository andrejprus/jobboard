import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import FormReferenceLookup from '@/components/forms/FormReferenceLookup.vue';
import FormLanguageSelect from '@/components/forms/FormLanguageSelect.vue';
import ResumeCard from '@/modules/resumes/components/ResumeCard.vue';
import JobFilterChips from '../components/JobFilterChips.vue';
import JobFilters from '../components/JobFilters.vue';
import { optionRows } from '../schemas/jobFormFields';
import { deferred, flushPromises, mountPage, respondByUrl } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn() },
}));

describe('reference names and stored values', () => {
    it('shows names in resume history and never substitutes unavailable branch codes', async () => {
        const resume = {
            id: 1, title: 'Portfolio', visibility: 'private', language: 'en', updated_at: '2026-01-10',
            versions: [
                { id: 7, version: 2, profession_code: '251203', occupation_label: 'Software developer' },
                { id: 6, version: 1, category_key: 'engineering-key', subcategory_code: '0110', occupation_label: null },
            ].map(version => ({ ...version, language: 'lt', format: 'html', size_bytes: 4200, created_at: '2026-01-09' })),
        };
        const { wrapper } = await mountPage(ResumeCard, { props: { resume } });
        expect(wrapper.text()).toContain('English');
        expect(wrapper.text()).toContain('Lithuanian');
        expect(wrapper.text()).toContain('Software developer');
        expect(wrapper.text()).not.toMatch(/251203|0110|engineering-key|\bLT\b|\bEN\b/);
        wrapper.unmount();
    });

    it('never displays legacy profession codes before resolution, after errors or once restored', async () => {
        const request = deferred();
        api.get.mockImplementationOnce(() => request.promise);
        const { wrapper } = await mountPage(FormReferenceLookup, {
            props: { kind: 'professions', name: 'profession_code', valueKey: 'code', preserveLegacy: true, modelValue: '251203' },
        });
        const visible = () => wrapper.get('[role="combobox"]').element.value;
        const submitted = () => wrapper.get('input[type="hidden"][name="profession_code"]').element.value;
        expect(visible()).toBe('Loading...');
        expect(submitted()).toBe('251203');
        request.reject(new Error('offline'));
        await flushPromises();
        expect(visible()).toBe('Could not load catalog options.');
        expect(submitted()).toBe('251203');
        api.get.mockResolvedValueOnce({ data: {
            data: [{ id: 33, code: '251203', name: 'Software developer' }], meta: { last_page: 1 },
        } });
        await vi.dynamicImportSettled();
        await wrapper.get('button[data-input-action="refresh"]').trigger('click');
        await flushPromises();
        expect(visible()).toBe('Software developer');
        expect(submitted()).toBe('251203');
        wrapper.unmount();
    });

    it('keeps reference chips removable while protecting labels and retaining free text and currency', async () => {
        const filters = {
            q: 'Engineer 435', profession_code: '251203', country_code: 'LT', languages: ['lv'],
            category_ids: ['47236'], subcategory_ids: ['21001'], salary_currency: 'EUR', salary_min: '1750',
        };
        const { wrapper } = await mountPage(JobFilterChips, { props: { filters, labels: { 'category_ids:47236': '47236' } } });
        expect(wrapper.text()).not.toMatch(/251203|47236|21001|\bLT\b|\blv\b/);
        for (const name of ['Engineer 435', 'Lithuania', 'Latvian', 'EUR', '1750']) expect(wrapper.text()).toContain(name);
        await wrapper.setProps({ labels: { 'category_ids:47236': 'Engineering' } });
        await wrapper.findAll('li button').find(button => button.text().includes('Engineering')).trigger('click');
        expect(wrapper.emitted('remove')).toEqual([['category_ids', '47236']]);
        wrapper.unmount();
    });

    it('labels older language and job choices without changing their stored values', async () => {
        respondByUrl(api.get, { '/v1/public/references/languages': { data: [] } });
        const { wrapper } = await mountPage(FormLanguageSelect, { props: { modelValue: 'lt' } });
        expect(wrapper.get('option[value="lt"]').text()).toBe('Lithuanian');
        await wrapper.setProps({ modelValue: 'invalid_key' });
        expect(wrapper.get('option[value="invalid_key"]').text()).toBe('Could not load catalog options.');
        expect(optionRows([], 'code', 'retired_value')).toEqual([{ value: 'retired_value', label: 'Could not load catalog options.' }]);
        wrapper.unmount();
    });

    it('retries the currency catalog without a second lookup of other filters or losing the selected amount', async () => {
        let attempts = 0;
        respondByUrl(api.get, {
            '/v1/public/references/currencies': () => {
                if (!attempts++) throw new Error('offline');
                return { data: [{ id: 1, code: 'eur', name: 'Euro' }] };
            },
            '/v1/public/references/work_formats': { data: [] },
            '/v1/public/references/employment_types': { data: [] },
        });
        const filters = { salary_currency: 'EUR', salary_period: 'monthly', salary_min: '1250' };
        const { wrapper } = await mountPage(JobFilters, { props: { filters } });
        const field = wrapper.get('[data-form-field="salary_currency"]');
        expect(field.text()).toContain('Could not load catalog options.');
        const before = api.get.mock.calls.length;
        await field.findAll('button').find(button => button.text() === 'Retry').trigger('click');
        await flushPromises();
        expect(api.get.mock.calls).toHaveLength(before + 1);
        expect(field.find('[role="alert"]').exists()).toBe(false);
        expect(field.get('select').element.value).toBe('EUR');
        await wrapper.get('form').trigger('submit');
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(wrapper.emitted('apply')[0][0]).toEqual(filters);
        wrapper.unmount();
    });
});
