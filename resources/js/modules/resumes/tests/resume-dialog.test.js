import { expect, it, vi } from 'vitest';
import api from '@/api/client';
import { flushPromises, mountApp, USERS } from '../../../../../tests/js/audiences/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), patch: vi.fn() },
}));

it('edits the selected resume from the dialog footer and reloads its title', async () => {
    const resume = {
        id: 8, language: 'en', title: 'Engineer', visibility: 'private', is_primary: true,
        updated_at: '2026-03-05T11:35:00Z', versions: [],
    };
    const endpoint = '/v1/candidate/resumes';
    api.get.mockImplementation(async (url) => url === endpoint
        ? { data: { data: [{ ...resume }], meta: { current_page: 1, last_page: 1 } } }
        : { data: { data: [] } });
    api.patch.mockImplementation(async (_, input) => ({ data: { data: Object.assign(resume, input) } }));

    const { wrapper } = await mountApp({ path: '/candidate/resumes', user: USERS.candidate, attachTo: document.body });
    try {
        const card = wrapper.get('.candidate-record-card');
        const trigger = card.findAll('button').find((button) => button.text() === 'Edit details');
        expect(trigger.attributes('aria-describedby')).toBe(card.get('h2').attributes('id'));
        await trigger.trigger('click');
        await flushPromises();

        const dialog = document.querySelector('dialog[open]');
        const title = dialog.querySelector('input[name=title]');
        expect(document.activeElement).toBe(title);
        const submit = dialog.querySelector('footer button[type=submit]');
        expect(submit.form).toBe(title.form);
        title.value = 'Senior engineer';
        title.dispatchEvent(new Event('input', { bubbles: true }));
        submit.click();
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith(endpoint + '/8', {
            title: 'Senior engineer', language: 'en', visibility: 'private',
        }, undefined);
        expect(document.querySelector('dialog[open]')).toBeNull();
        expect(wrapper.get('.candidate-record-card h2').text()).toBe('Senior engineer');
    } finally {
        wrapper.unmount();
    }
});
