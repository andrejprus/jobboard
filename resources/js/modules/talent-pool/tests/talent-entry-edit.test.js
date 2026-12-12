import { expect, it, vi } from 'vitest';
import api from '@/api/client';
import TalentPoolView from '@/modules/talent-pool/pages/TalentPoolView.vue';
import { employer, flushPromises, mountPage, respondByUrl } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), put: vi.fn() },
}));

// Relative to the run date: a past reminder is deliberately not offered again.
const day = (offset) => new Date(Date.now() + offset * 86_400_000).toISOString().slice(0, 10);
const stored = {
    id: 1, application_id: 8, candidate_name: 'Casey Candidate', tags: ['Laravel', 'Lead'], note: null,
    retain_until: `${day(90)}T23:59:59+00:00`, remind_at: `${day(60)}T09:00:00+00:00`,
};

async function openList() {
    respondByUrl(api.get, {
        '/v1/employer/talent-pool/5': { data: [stored] },
        '/v1/employer/talent-pool': { data: [{ id: 5, name: 'Future hires', category: null }] },
        '/v1/employer/applications': {
            data: [8, 9].map((id) => ({ id, candidate: { name: `Applicant ${id}` }, job: { title: 'Engineer' } })),
        },
    });
    api.put.mockResolvedValue({ data: { data: {} } });
    const { wrapper } = await mountPage(TalentPoolView, { path: '/employer/talent-pool?company_id=11', user: employer });
    await wrapper.findAll('button').find((button) => button.text().includes('Future hires')).trigger('click');
    await flushPromises();
    const form = wrapper.findAll('form').find((candidate) => candidate.find('input[type="date"]').exists());

    return { wrapper, form };
}

it('keeps tags, retention and reminder when a saved applicant is saved again', async () => {
    const { wrapper, form } = await openList();
    await form.get('select').setValue(8);
    await form.trigger('submit');
    await flushPromises();

    expect(api.put).toHaveBeenCalledWith(
        '/v1/employer/talent-pool/5/applications/8',
        expect.objectContaining({ tags: ['Laravel', 'Lead'], retain_until: day(90), remind_at: `${day(60)}T09:00:00.000Z` }),
        expect.anything(),
    );
    wrapper.unmount();
});

it('does not carry the stored fields of one applicant over to another', async () => {
    const { wrapper, form } = await openList();
    await form.get('select').setValue(8);
    await form.get('select').setValue(9);

    expect(form.get('input[type="date"]').element.value).toBe('');
    expect(form.get('input[type="datetime-local"]').element.value).toBe('');
    expect(form.findAll('input').map((input) => input.element.value)).not.toContain('Laravel, Lead');
    wrapper.unmount();
});

it('keeps what was typed before a new applicant is chosen', async () => {
    const { wrapper, form } = await openList();
    await form.get('input[type="date"]').setValue(day(30));
    await form.get('select').setValue(9);

    expect(form.get('input[type="date"]').element.value).toBe(day(30));
    wrapper.unmount();
});
