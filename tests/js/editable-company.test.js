import { describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/api/errors';
import { employerApi } from '@/api/employer';
import CompanyDocuments from '@/modules/companies/components/documents/CompanyDocuments.vue';
import { useLanguageStore } from '@/stores/language';
import { deferred, employer, flushPromises, mountPage } from './helpers';

vi.mock('@/api/employer', () => ({ employerApi: { get: vi.fn(), patch: vi.fn() } }));

const endpoint = '/v1/employer/company/documents';
const record = {
    id: 8, title: 'Certificate', type: 'registration_document', visibility: 'authorized_administrators',
    translations: { lt: 'Registracija' }, download_url: `/api${endpoint}/8/download?company_id=11`,
};
const edit = '[data-test="editable-edit"]';
const input = 'li input[name="title"]';
const submit = '[data-test="editable-save"]';

async function click(button) {
    await button.trigger('click');
    await flushPromises();
}

async function documents(props = {}, rows = [record]) {
    employerApi.get.mockResolvedValue({ data: structuredClone(rows), meta: { last_page: 2 } });
    const { wrapper } = await mountPage(CompanyDocuments, {
        user: employer, props: { companyId: 11, ...props }, attachTo: document.body,
    });
    return wrapper;
}

describe('company document titles', () => {
    it('keeps the existing download and cancels without changing the record or losing page position', async () => {
        const wrapper = await documents();
        expect(wrapper.get('li a').attributes('href')).toBe(record.download_url);
        expect(wrapper.get(edit).attributes('aria-label')).toBe('Rename document · Certificate');
        await click(wrapper.get(edit));
        expect(wrapper.get(input).element.value).toBe(record.title);
        expect(wrapper.get(input).attributes('maxlength')).toBe('200');
        await wrapper.get(input).setValue('Draft');
        expect(wrapper.get('li button[aria-haspopup="dialog"]').element.disabled).toBe(true);
        expect(wrapper.findAll('nav button').at(-1).element.disabled).toBe(true);
        await click(wrapper.get('[data-test="editable-cancel"]'));
        expect(wrapper.get('li a').text()).toBe(record.title);
        expect(wrapper.findAll('nav button').at(-1).element.disabled).toBe(false);
        expect(employerApi.patch).not.toHaveBeenCalled();
    });

    it('validates a keyboard submission and releases other rows after Escape', async () => {
        const wrapper = await documents({}, [record, { ...record, id: 9, title: 'Annex' }]);
        const [first, second] = wrapper.findAll('li');
        await click(first.get(edit));
        expect(second.get(edit).element.disabled).toBe(true);
        await wrapper.get(input).setValue('   ');
        await wrapper.get(input).trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(wrapper.get(input).attributes('aria-invalid')).toBe('true');
        expect(employerApi.patch).not.toHaveBeenCalled();
        await wrapper.get(input).trigger('keydown', { key: 'Escape' });
        await flushPromises();
        expect(first.get('a').text()).toBe(record.title);
        expect(second.get(edit).element.disabled).toBe(false);
    });

    it('keeps the draft on rejection, retries only the title and uses the returned document in the full editor', async () => {
        const wrapper = await documents();
        const pending = deferred();
        employerApi.patch.mockRejectedValueOnce(new ApiError('http', 422, undefined, undefined, undefined, { title: ['Check this title'] }))
            .mockReturnValueOnce(pending.promise);
        await click(wrapper.get(edit));
        await wrapper.get(input).setValue('New title');
        await click(wrapper.get(submit));
        expect(wrapper.get(input).element.value).toBe('New title');
        expect(wrapper.text()).toContain('Check this title');
        await wrapper.get(input).trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(employerApi.patch).toHaveBeenCalledTimes(2);
        for (const call of employerApi.patch.mock.calls) {
            expect(call).toEqual([`${endpoint}/8`, { title: 'New title' }, { params: { company_id: 11 } }]);
        }
        expect(wrapper.get('li button[aria-haspopup="dialog"]').element.disabled).toBe(true);
        pending.resolve({ data: { ...record, title: 'Confirmed', visibility: 'private' } });
        await flushPromises();
        expect(wrapper.get('li a').text()).toBe('Confirmed');
        expect(wrapper.get('li a').attributes('href')).toBe(record.download_url);

        useLanguageStore().languages = [{ code: 'lt', name: 'Lithuanian' }];
        await click(wrapper.findAll('li button').find(button => button.text() === 'Edit'));
        const form = wrapper.get('form.ui-editor-grid');
        expect(form.get('input[name="title"]').element.value).toBe('Confirmed');
        expect(wrapper.get(edit).element.disabled).toBe(true);
        await form.get('input[name="title"]').setValue('Complete');
        employerApi.patch.mockResolvedValueOnce({ data: { ...record, title: 'Complete' } });
        employerApi.get.mockResolvedValueOnce({ data: [{ ...record, title: 'Complete' }] });
        await form.trigger('submit');
        await flushPromises();
        expect(employerApi.patch).toHaveBeenLastCalledWith(`${endpoint}/8`, {
            title: 'Complete', type: record.type, visibility: 'private', translations: record.translations,
        }, { params: { company_id: 11 } });
        expect(wrapper.get('li a').text()).toBe('Complete');
    });

    it('ignores a late response from the previous company', async () => {
        const wrapper = await documents();
        const pending = deferred();
        employerApi.patch.mockReturnValueOnce(pending.promise);
        await click(wrapper.get(edit));
        await wrapper.get(input).setValue('Previous');
        await click(wrapper.get(submit));
        expect(employerApi.patch).toHaveBeenCalledOnce();
        employerApi.get.mockResolvedValueOnce({ data: [{ ...record, title: 'Current' }] });
        await wrapper.setProps({ companyId: 12 });
        await flushPromises();
        pending.resolve({ data: { ...record, title: 'Previous' } });
        await flushPromises();
        expect(wrapper.get('li a').text()).toBe('Current');
        expect(wrapper.get(edit).element.disabled).toBe(false);
    });

    it('preserves the download without editing controls for read-only access', async () => {
        const wrapper = await documents({ readOnly: true });
        expect(wrapper.get('li a').attributes('href')).toBe(record.download_url);
        expect(wrapper.find('li button').exists()).toBe(false);
        expect(employerApi.patch).not.toHaveBeenCalled();
    });
});
