import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { DOMWrapper, flushPromises, mount } from '@vue/test-utils';
import api from '@/api/client';
import AdminCompanyReview from '@/modules/admin/components/AdminCompanyReview.vue';
import AdminCatalogEditor from '@/modules/admin/components/AdminCatalogEditor.vue';
import AdminRecordDetail from '@/modules/admin/components/AdminRecordDetail.vue';
import TaxonomyExchange from '@/modules/admin/components/TaxonomyExchange.vue';
import GeographyEditor from '@/modules/geography/components/GeographyEditor.vue';
import { admin, freshApp } from './audiences/helpers';

vi.mock('@/api/client', async (original) => ({
    ...await original(),
    default: { getUri: ({ url }) => url, get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

const manager = { ...admin, abilities: [...admin.abilities, 'admin.users.roles'] };
const employer = {
    id: 64, role: 'employer', status: 'active', first_name: 'Nina', last_name: 'Test',
    name: 'Nina Test', email: 'old@example.org',
};
const company = {
    id: 7, name: 'Agency', verification_status: 'pending', publishing_restricted: false, has_verification_review: true,
};
const respond = data => ({ data: { data } });
const dialog = () => new DOMWrapper(document.body).get('[role="dialog"]');
const prompt = () => new DOMWrapper(document.body).get('[role="alertdialog"]');
let wrapper;

async function show(component, props) {
    const { plugins, auth } = freshApp(manager);
    wrapper = mount(component, { props, attachTo: document.body, global: { plugins } });
    await flushPromises();
    return auth;
}
async function submit(form) {
    await form.trigger('submit');
    await vi.dynamicImportSettled();
    await flushPromises();
}
async function decide(accept) {
    await prompt().get(accept ? 'footer button:last-child' : '[data-autofocus]').trigger('click');
    await flushPromises();
}

beforeEach(() => {
    vi.resetAllMocks();
    api.get.mockImplementation(async url => respond(url.endsWith('/users/64') ? employer : []));
});
afterEach(() => wrapper?.unmount());

describe('admin confirmations', () => {
    it('confirms a real address change, preserves form edits on cancellation and reuses the write key on retry', async () => {
        await show(AdminCatalogEditor, { kind: 'users', record: employer });
        const form = dialog().get('form');
        await form.get('[name=email]').setValue('new@example.org');
        await submit(form);
        expect(prompt().text()).toContain('new@example.org');
        expect(api.put).not.toHaveBeenCalled();
        await decide(false);
        expect(form.get('[name=email]').element.value).toBe('new@example.org');
        expect(api.put).not.toHaveBeenCalled();
        await submit(form);
        api.put.mockRejectedValueOnce({ response: { data: { message: 'Temporary interruption' } } })
            .mockResolvedValueOnce(respond({ ...employer, email: 'new@example.org' }));
        await decide(true);
        expect(prompt().text()).toContain('Temporary interruption');
        expect(wrapper.emitted('saved')).toBeUndefined();
        await decide(true);
        expect(api.put).toHaveBeenCalledTimes(2);
        expect(api.put.mock.calls[0][2].headers['Idempotency-Key']).toBe(api.put.mock.calls[1][2].headers['Idempotency-Key']);
        expect(wrapper.emitted('saved')[0][0].email).toBe('new@example.org');
        expect(document.querySelector('[role=alertdialog]')).toBeNull();
    });

    it('does not request confirmation when the normalized login address is unchanged', async () => {
        api.put.mockResolvedValueOnce(respond(employer));
        await show(AdminCatalogEditor, { kind: 'users', record: employer });
        const form = dialog().get('form');
        await form.get('[name=email]').setValue('OLD@example.org');
        await form.get('[name=first_name]').setValue('Anna');
        await submit(form);
        expect(api.put).toHaveBeenCalledOnce();
        expect(document.querySelector('[role=alertdialog]')).toBeNull();
    });

    it('rechecks the role permission before submitting the selected change', async () => {
        const auth = await show(AdminRecordDetail, { row: employer, path: '/users' });
        await dialog().get('select[name=action]').setValue('role');
        await submit(dialog().get('form'));
        expect(prompt().text()).toContain(employer.name);
        expect(prompt().text()).toContain('→');
        auth.setUser(structuredClone(admin));
        await decide(true);
        expect(api.patch).not.toHaveBeenCalled();
    });

    it('retains the verification decision until a successful request and keeps the original company on cancellation', async () => {
        await show(AdminCompanyReview, { record: company });
        await wrapper.get('summary').trigger('click');
        await wrapper.get('select[name=verification_status]').setValue('verified');
        await submit(wrapper.get('form'));
        expect(prompt().text()).toContain(company.name);
        await decide(false);
        expect(api.patch).not.toHaveBeenCalled();
        expect(wrapper.get('select[name=verification_status]').element.value).toBe('verified');
        await submit(wrapper.get('form'));
        api.patch.mockResolvedValueOnce(respond(company));
        await decide(true);
        expect(api.patch).toHaveBeenCalledWith('/v1/admin/companies/7',
            expect.objectContaining({ action: 'review', verification_status: 'verified' }), expect.anything());
        expect(wrapper.emitted('saved')).toHaveLength(1);
    });

    it('does not clear a verification decision without confirmation and keeps a failed reset open', async () => {
        await show(AdminCompanyReview, { record: company });
        await wrapper.get('summary').trigger('click');
        await wrapper.get('button[data-variant=danger]').trigger('click');
        await flushPromises();
        expect(api.delete).not.toHaveBeenCalled();
        api.delete.mockRejectedValueOnce({ response: { data: { message: 'Not available' } } });
        await decide(true);
        expect(prompt().text()).toContain('Not available');
        expect(wrapper.emitted('saved')).toBeUndefined();
        await decide(false);
        expect(api.delete).toHaveBeenCalledOnce();
    });

    it('shows the reviewed package version, keeps private integrity values out of the prompt and submits only the checked package', async () => {
        const release = {
            version: 'v1.2', installed: false, concepts: { skills: 5, professions: 11 },
            checksum: 'package-integrity', editorial_checksum: 'editorial-integrity',
        };
        api.get.mockResolvedValueOnce(respond(release));
        api.post.mockResolvedValueOnce(respond({ ...release, installed: true }));
        await show(TaxonomyExchange, {});
        await wrapper.get('button').trigger('click');
        await vi.waitFor(() => expect(wrapper.find('form').exists()).toBe(true));
        await submit(wrapper.get('form'));
        expect(prompt().text()).toContain('v1.2');
        expect(prompt().text()).toContain('11');
        expect(prompt().text()).not.toContain('integrity');
        await decide(false);
        expect(api.post).not.toHaveBeenCalled();
        await submit(wrapper.get('form'));
        await decide(true);
        await vi.waitFor(() => expect(api.post).toHaveBeenCalledWith('/v1/admin/taxonomy/import', {
            checksum: release.checksum, editorial_checksum: release.editorial_checksum,
        }, expect.anything()));
        await vi.waitFor(() => expect(wrapper.find('form').exists()).toBe(false));
    });

    it('protects unsaved geographic names and allows cancellation without dismissing the drawer', async () => {
        await show(GeographyEditor, { kind: 'country', record: { id: 14, code: 'LT', name: 'Lithuania' } });
        await dialog().get('[name=name]').setValue('Lietuva');
        await dialog().get('footer button').trigger('click');
        await flushPromises();
        await decide(false);
        expect(wrapper.emitted('close')).toBeUndefined();
        expect(dialog().get('[name=name]').element.value).toBe('Lietuva');
        await dialog().get('footer button').trigger('click');
        await flushPromises();
        await decide(true);
        expect(wrapper.emitted('close')).toHaveLength(1);
        expect(api.patch).not.toHaveBeenCalled();
    });
});
