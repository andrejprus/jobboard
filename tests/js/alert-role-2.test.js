import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { removedCompanyRows } from '@/components/companies/removedCompanyRows';
import CompanyMediaEditor from '@/components/companies/CompanyMediaEditor.vue';
import FormImageUpload from '@/components/forms/FormImageUpload.vue';
import CandidateListsView from '@/modules/recruitment/pages/CandidateListsView.vue';
import TeamActivityPanels from '@/modules/companies/components/TeamActivityPanels.vue';
import JobManagementDialog from '@/modules/jobs/components/JobManagementDialog.vue';
import PipelineView from '@/modules/recruitment/pages/PipelineView.vue';
import PipelineResults from '@/modules/recruitment/components/PipelineResults.vue';
import { employer, flushPromises, httpError, makeJob, mountPage, respondByUrl } from './helpers';

vi.mock('@/api/client', async original => ({
    ...await original(),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}));

const alert = () => document.querySelector('[role="alertdialog"]');
const scope = { params: { company_id: '11' } };
let wrapper;

async function show(component, path, props) {
    const page = await mountPage(component, {
        user: employer, attachTo: document.body, path: '/employer/' + path + '?company_id=11', props,
    });
    wrapper = page.wrapper;
    await flushPromises();
    return page.router;
}

async function press(label, root = alert()) {
    const button = [...root.querySelectorAll('button')].find(item => item.textContent.trim() === label);
    expect(button).toBeTruthy();
    button.click();
    await flushPromises();
}

beforeEach(() => {
    vi.resetAllMocks();
    api.get.mockResolvedValue({ data: { data: [] } });
});

afterEach(async () => {
    wrapper?.unmount();
    await flushPromises();
});

describe('employer action confirmation', () => {
    it('replaces the action menu with a single alert and cancels without closing the vacancy', async () => {
        await show(JobManagementDialog, 'jobs', { job: makeJob({ actions: ['close'] }) });
        await press('Close', document.querySelector('.ui-dialog-body'));
        expect(document.querySelectorAll('dialog[open]')).toHaveLength(1);
        expect(alert().textContent).toContain('Senior Laravel Developer');
        expect(alert().textContent).toContain('Acme Corp');
        await press('Cancel');
        expect(wrapper.emitted('close')).toHaveLength(1);
        expect(api.post).not.toHaveBeenCalled();
    });

    it('retries a bulk archive with exactly the original company and selection after an error', async () => {
        api.post.mockRejectedValueOnce(httpError(422, { message: 'Please retry' })).mockResolvedValueOnce({ data: {} });
        await show(JobManagementDialog, 'jobs', { ids: [7, 9], bulkAction: 'archive' });
        expect(alert().textContent).toContain('Selected vacancies: 2');
        expect(api.post).not.toHaveBeenCalled();
        await press('Archive');
        expect(alert().querySelector('[role="alert"]').textContent).toContain('Please retry');
        expect(wrapper.emitted('updated')).toBeUndefined();
        await press('Archive');
        expect(api.post).toHaveBeenLastCalledWith('/v1/employer/jobs/bulk-actions', { action: 'archive', job_ids: [7, 9] }, scope);
        expect(wrapper.emitted('updated')).toHaveLength(1);
    });

    it('drops the invitation decision when the company changes', async () => {
        respondByUrl(api.get, {
            '/v1/employer/team/invitations': { data: [{ id: 21, status: 'pending', email: 'alex@example.org' }] },
            '/v1/employer/team/history': { data: [] },
        });
        api.delete.mockResolvedValue({ data: {} });
        const router = await show(TeamActivityPanels, 'team', { revision: 1 });
        await press('Revoke', wrapper.element);
        expect(alert().textContent).toContain('alex@example.org');
        await router.push('/employer/team?company_id=23');
        await flushPromises();
        expect(alert()).toBeNull();
        expect(api.delete).not.toHaveBeenCalled();
        await press('Revoke', wrapper.element);
        await press('Revoke');
        expect(api.delete).toHaveBeenCalledExactlyOnceWith('/v1/employer/team/invitations/21', { params: { company_id: '23' } });
        expect(alert()).toBeNull();
    });

    it.each(['hired', 'closed', 'rejected'])('checks the public %s status even when a stage uses a custom key', async status => {
        const card = { id: 21, candidate: { name: 'Alex' }, job: { title: 'Engineer' }, created_at: '2026-06-07T10:00:00Z',
            allowed_stage_keys: ['custom', 'next'] };
        const stages = [
            { key: 'start', status_key: 'pending', name: 'Submitted', applications: [card] },
            { key: 'next', status_key: 'viewed', name: 'Next', applications: [] },
            { key: 'custom', status_key: status, public_status: status, name: 'Final decision', applications: [] },
        ];
        respondByUrl(api.get, {
            '/v1/employer/jobs': { data: [] },
            '/v1/employer/pipeline': { data: stages, meta: { can_move_cards: true, last_page: 1 } },
        });
        api.patch.mockResolvedValue({ data: {} });
        await show(PipelineView, 'pipeline');
        const move = async key => {
            wrapper.getComponent(PipelineResults).vm.$emit('move', card.id, key);
            await flushPromises();
        };
        await move('custom');
        expect(alert().textContent).toContain('Alex');
        expect(alert().textContent).toContain('Engineer');
        expect(alert().textContent).toContain('Final decision');
        await press('Cancel');
        expect(api.patch).not.toHaveBeenCalled();
        await move('custom');
        await press('Update stage');
        expect(api.patch).toHaveBeenCalledExactlyOnceWith('/v1/employer/applications/21/stage', { stage_key: 'custom' }, scope);
        expect(alert()).toBeNull();
        await move('next');
        expect(api.patch).toHaveBeenLastCalledWith('/v1/employer/applications/21/stage', { stage_key: 'next' }, scope);
        expect(alert()).toBeNull();
    });

    it('allows immediate undo of removing a list member through the original company API', async () => {
        const path = '/v1/employer/candidate-lists';
        let included = true;
        respondByUrl(api.get, {
            [path]: { data: [{ id: 33, name: 'Spring' }] },
            [path + '/33']: () => ({ data: included ? [{ id: 4, name: 'Alex' }] : [] }),
        });
        api.delete.mockImplementation(async () => { included = false; return { data: {} }; });
        api.put.mockImplementation(async () => { included = true; return { data: {} }; });
        await show(CandidateListsView, 'candidate-lists');
        await press('Spring', document.body);
        await press('Remove', document.querySelector('section[aria-label="Spring"]'));
        expect(api.delete).toHaveBeenCalledExactlyOnceWith(path + '/33/candidates/4', scope);
        expect(alert()).toBeNull();
        await press('Undo', document.body);
        expect(api.put).toHaveBeenCalledExactlyOnceWith(path + '/33/candidates', { candidate_ids: [4] }, scope);
        expect(wrapper.text()).toContain('Alex');
        expect(wrapper.text()).not.toContain('Undo');
    });

    it('waits for consent before overwriting a company image and preserves it on cancellation', async () => {
        const current = { id: 33, type: 'logo', url: '/logo.png' };
        const uploaded = { id: 41, type: 'logo', url: '/replacement.png' };
        api.post.mockResolvedValue({ data: { data: uploaded } });
        await show(CompanyMediaEditor, 'company', { companyId: 11, items: [current] });
        const uploader = wrapper.findAllComponents(FormImageUpload)[0];
        const file = new File(['image'], 'replacement.png', { type: 'image/png' });
        async function replace() {
            uploader.vm.$emit('update:modelValue', file);
            uploader.vm.$emit('ready', file);
            await flushPromises();
            expect(alert().textContent).toContain(file.name);
        }
        await replace();
        await press('Cancel');
        expect(api.post).not.toHaveBeenCalled();
        expect(wrapper.emitted('add')).toBeUndefined();
        await replace();
        await press('Replace');
        expect(api.post).toHaveBeenCalledExactlyOnceWith('/v1/employer/company/media', expect.any(FormData),
            expect.objectContaining({ params: { company_id: 11 } }));
        expect(wrapper.emitted('add')).toEqual([[uploaded]]);
    });

    it('only reports removed persisted rows for collections included in a company edit', () => {
        const baseline = { offices: [{ id: 1, name: 'Vilnius' }, { id: 2, name: 'Riga' }, { name: 'Draft' }],
            contacts: [{ id: 1, value: 'alex@example.org' }], profile: {} };
        const edited = { offices: [{ id: 2, name: 'Rīga' }, { name: 'Kaunas' }] };
        expect(removedCompanyRows(baseline, edited, key => key)).toEqual(['company.manager.section.offices · Vilnius']);
    });
});
