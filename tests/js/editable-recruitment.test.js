import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { ApiError } from '@/api/errors';
import FormEditable from '@/components/forms/FormEditable.vue';
import RecruitmentDocuments from '@/modules/media/components/RecruitmentDocuments.vue';
import { useLanguageStore } from '@/stores/language';
import { deferred, employer, flushPromises, mountPage } from './helpers';

vi.mock('@/api/client', async original => ({
    ...await original(),
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

const owner = { subject: 'job', owner: 42, companyId: 11 };
const path = '/v1/auth/recruitment-documents/job/42';
const item = {
    id: 8, name: 'Exercise', purpose: 'test_assignment', mime: 'application/pdf', size_bytes: 4096,
    can_update: true, can_delete: true, download_url: '/api' + path + '/8/download',
};
const edit = '[data-test="editable-edit"]';
const save = '[data-test="editable-save"]';
const cancel = '[data-test="editable-cancel"]';
const input = 'li input[name="name"]';

async function click(button) {
    await button.trigger('click');
    await flushPromises();
}

async function panel(rows = [item], props = owner) {
    api.get.mockResolvedValue({ data: { data: rows, meta: { purposes: ['test_assignment'], last_page: 1 } } });
    const { wrapper } = await mountPage(RecruitmentDocuments, {
        props, user: employer, attachTo: document.body,
    });
    if (!props.public) await click(wrapper.get('button[aria-expanded]'));
    return wrapper;
}

describe('inline recruitment document names', () => {
    it('keeps downloads available, blocks competing changes and cancels without writing', async () => {
        const wrapper = await panel([item, { ...item, id: 9, name: 'Brief' }]);
        const row = wrapper.get('li[data-document="8"]');
        expect(row.getComponent(FormEditable).props()).toMatchObject({
            name: 'name', label: 'Document name', icon: 'document', required: true,
            validationRoute: 'auth.recruitment-documents.update',
            validationRouteParams: { subject: 'job', owner: 42, document: 8 },
        });
        expect(row.get(edit).attributes('aria-label')).toBe('Rename document · Exercise');
        await click(row.get(edit));
        expect(wrapper.get(input).element.value).toBe(item.name);
        expect(wrapper.get(input).attributes('maxlength')).toBe('120');
        expect(row.get('a').attributes('href')).toBe(item.download_url);
        expect(row.get('button[aria-haspopup="dialog"]').element.disabled).toBe(true);
        expect(wrapper.get('li[data-document="9"]').getComponent(FormEditable).props('disabled')).toBe(true);
        expect(wrapper.get('button[aria-expanded]').element.disabled).toBe(true);
        await wrapper.get(input).setValue('Discard');
        await click(row.get(cancel));
        expect(wrapper.find(input).exists()).toBe(false);
        expect(row.text()).toContain(item.name);
        expect(row.get('button[aria-haspopup="dialog"]').element.disabled).toBe(false);
        expect(wrapper.get('button[aria-expanded]').element.disabled).toBe(false);
        expect(api.patch).not.toHaveBeenCalled();
    });

    it('preserves a rejected name for retry and uses only the confirmed server value', async () => {
        const wrapper = await panel();
        const pending = deferred();
        api.patch.mockRejectedValueOnce(new ApiError('http', 422, undefined, undefined, undefined, { name: ['Check this name'] }))
            .mockReturnValueOnce(pending.promise);
        await click(wrapper.get(edit));
        await wrapper.get(input).setValue('New name');
        await click(wrapper.get(save));
        expect(wrapper.get(input).element.value).toBe('New name');
        expect(wrapper.text()).toContain('Check this name');
        expect(wrapper.get(save).text()).toBe('Retry');
        expect(wrapper.text()).not.toContain('Document saved.');
        expect(api.patch).toHaveBeenCalledWith(path + '/8', { name: 'New name' }, { params: { company_id: 11 } });
        await click(wrapper.get(save));
        await wrapper.get(input).trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(api.patch).toHaveBeenCalledTimes(2);
        expect(wrapper.text()).not.toContain('Document saved.');
        expect(wrapper.get('li a').attributes('aria-label')).toBe('Download · Exercise');
        pending.resolve({ data: { data: { ...item, name: 'Canonical name' } } });
        await flushPromises();
        expect(wrapper.find(input).exists()).toBe(false);
        expect(wrapper.get('li a').attributes('aria-label')).toBe('Download · Canonical name');
        expect(wrapper.text()).toContain('Document saved.');
        expect(document.activeElement).toBe(wrapper.get(edit).element);
    });

    it('never applies a response for another document', async () => {
        const wrapper = await panel();
        api.patch.mockResolvedValueOnce({ data: { data: { ...item, id: 99, name: 'Wrong record' } } });
        await click(wrapper.get(edit));
        await wrapper.get(input).setValue('New name');
        await click(wrapper.get(save));
        expect(api.patch).toHaveBeenCalledOnce();
        expect(wrapper.get(input).element.value).toBe('New name');
        expect(wrapper.text()).not.toContain('Document saved.');
        expect(wrapper.get('li a').attributes('aria-label')).toBe('Download · Exercise');
        await click(wrapper.get(cancel));
        expect(wrapper.get('li').text()).toContain(item.name);
    });

    it('retains the input on a locale change and ignores a late response from another company', async () => {
        const wrapper = await panel();
        const pending = deferred();
        api.patch.mockReturnValueOnce(pending.promise);
        await click(wrapper.get(edit));
        await wrapper.get(input).setValue('Personal draft');
        useLanguageStore().current = 'lt';
        await flushPromises();
        expect(wrapper.get(input).element.value).toBe('Personal draft');
        await click(wrapper.get(save));
        expect(api.patch).toHaveBeenCalledOnce();
        await wrapper.setProps({ companyId: 12 });
        api.get.mockResolvedValue({ data: { data: [{ ...item, name: 'Second company' }], meta: { purposes: [], last_page: 1 } } });
        await click(wrapper.get('button[aria-expanded]'));
        pending.resolve({ data: { data: { ...item, name: 'Personal draft' } } });
        await flushPromises();
        expect(wrapper.text()).toContain('Second company');
        expect(wrapper.text()).not.toContain('Personal draft');
        expect(wrapper.text()).not.toContain('Document saved.');
        expect(wrapper.find(input).exists()).toBe(false);
    });

    it.each([true, false])('hides editing for public or read-only records (public = %s)', async guest => {
        const wrapper = await panel([{ ...item, can_update: guest, can_delete: guest }], { ...owner, public: guest });
        expect(wrapper.get('li').text()).toContain(item.name);
        expect(wrapper.get('li a').attributes('href')).toBe(item.download_url);
        expect(wrapper.find('li button').exists()).toBe(false);
    });
});
