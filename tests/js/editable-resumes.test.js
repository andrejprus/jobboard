import { expect, it, vi } from 'vitest';
import api from '@/api/client';
import { ApiError } from '@/api/errors';
import FormEditable from '@/components/forms/FormEditable.vue';
import ResumeManager from '@/modules/resumes/components/ResumeManager.vue';
import { useLanguageStore } from '@/stores/language';
import { deferred, flushPromises, mountPage, seeker } from './helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), patch: vi.fn() },
}));

const endpoint = '/v1/candidate/resumes';
const resume = {
    id: 8, language: 'lt', title: 'Engineer', visibility: 'discoverable', is_primary: true,
    updated_at: '2026-03-05T11:35:00Z', versions: [{ id: 42, version: 1, format: 'pdf', size_bytes: 4200,
        language: 'lt', created_at: '2026-03-04', download_url: '/files/42', views: 3, downloads: 2 }],
    grants: [{ id: 3, version_id: 42, company: { name: 'Research team' } }],
};
const second = { ...resume, id: 9, title: 'Analyst', visibility: 'private', is_primary: false, grants: [], versions: [] };
const page = (...items) => ({ data: { data: items, meta: { current_page: 1, last_page: 2 } } });
const button = (card, label) => card.findAll('button').find(item => item.text() === label);
const edit = '[data-test="editable-edit"]';

async function submit(editor) {
    await editor.get('[data-test="editable-save"]').trigger('click');
    await flushPromises();
}

async function open(embedded = false) {
    api.get.mockImplementation(async url => url === endpoint ? page(resume, second) : page());
    const mounted = await mountPage(ResumeManager, {
        path: embedded ? '/candidate/profile?section=resumes' : '/candidate/resumes',
        props: { embedded }, user: seeker, attachTo: document.body,
    });
    const [card, other] = mounted.wrapper.findAll('.candidate-record-card');
    const editor = card.getComponent(FormEditable);
    await editor.get(edit).trigger('click');
    await flushPromises();
    return { ...mounted, card, other, editor, input: editor.get('input[name="title"]') };
}

it.each([false, true])('patches just the selected title and reuses the server value in the manager (embedded %s)', async embedded => {
    const { card, other, editor, input, wrapper } = await open(embedded);
    expect(editor.props()).toMatchObject({
        label: 'Resume title', name: 'title', icon: 'resume', required: true, maxlength: 150,
        validationRoute: 'audience.candidate.resumes.update', validationRouteParams: { id: resume.id },
    });
    expect(document.activeElement).toBe(input.element);
    expect(input.element.value).toBe(resume.title);
    expect(button(card, 'Edit details').element.disabled).toBe(true);
    expect(other.getComponent(FormEditable).props('disabled')).toBe(true);
    expect(wrapper.get('.ui-pagination button:last-child').element.disabled).toBe(true);
    const pending = deferred();
    api.patch.mockReturnValueOnce(pending.promise);
    await input.setValue('Senior engineer');
    await submit(editor);
    expect(api.patch).toHaveBeenCalledExactlyOnceWith(endpoint + '/8', { title: 'Senior engineer' }, undefined);
    expect(wrapper.emitted('changed')).toBeUndefined();
    expect(card.get('h2').text()).toBe(resume.title);
    const versions = [{ ...resume.versions[0], views: 0, downloads: 0 }];
    pending.resolve({ data: { data: { ...resume, title: 'Senior Engineer', versions } } });
    await flushPromises();
    expect(card.get('h2').text()).toBe('Senior Engineer');
    expect(document.activeElement).toBe(editor.get(edit).element);
    expect(button(card, 'Edit details').attributes('aria-describedby')).toBe(card.get('h2').attributes('id'));
    expect(button(card, 'Edit details').element.disabled).toBe(false);
    expect(card.get('a[href="/files/42"]').exists()).toBe(true);
    expect(card.text()).toContain('3 previews · 2 downloads');
    expect(other.get('h2').text()).toBe(second.title);
    expect(wrapper.emitted('changed')).toEqual([[]]);
    expect(api.get.mock.calls.filter(([url]) => url === endpoint)).toHaveLength(1);
    await button(card, 'Manage sharing').trigger('click');
    expect(card.text()).toContain('Research team');
    await button(card, 'Edit details').trigger('click');
    await flushPromises();
    expect(document.querySelector('dialog[open] input[name="title"]').value).toBe('Senior Engineer');
});

it('retains the draft after a rejected PATCH and allows retry without retyping', async () => {
    const { card, editor, input, wrapper } = await open();
    api.patch.mockRejectedValueOnce(new ApiError('http', 422, undefined, undefined, undefined, { title: ['Choose a different title.'] }))
        .mockResolvedValueOnce({ data: { data: { ...resume, title: 'IT lead' } } });
    await input.setValue('IT lead');
    await submit(editor);
    expect(editor.text()).toContain('Choose a different title.');
    expect(editor.get('input[name="title"]').element.value).toBe('IT lead');
    expect(wrapper.emitted('changed')).toBeUndefined();
    await submit(editor);
    expect(api.patch).toHaveBeenCalledTimes(2);
    expect(card.get('h2').text()).toBe('IT lead');
    expect(wrapper.emitted('changed')).toEqual([[]]);
});

it('rejects a blank title locally and lets the owner cancel without changing the resume', async () => {
    const { editor, input, card, wrapper } = await open();
    expect(input.attributes('maxlength')).toBe('150');
    await input.setValue('   ');
    await submit(editor);
    expect(input.attributes('aria-invalid')).toBe('true');
    await editor.get('[data-test="editable-cancel"]').trigger('click');
    await flushPromises();
    expect(card.get('h2').text()).toBe(resume.title);
    expect(editor.find('input[name="title"]').exists()).toBe(false);
    expect(document.activeElement).toBe(editor.get(edit).element);
    expect(api.patch).not.toHaveBeenCalled();
    expect(wrapper.emitted('changed')).toBeUndefined();
});

it('keeps the active draft on locale change and cancels without writing', async () => {
    const { editor, input, card } = await open();
    await input.setValue('Temporary title');
    useLanguageStore().current = 'lt';
    await flushPromises();
    expect(editor.get('input[name="title"]').element.value).toBe('Temporary title');
    await input.trigger('keydown', { key: 'Escape' });
    await flushPromises();
    expect(card.get('h2').text()).toBe(resume.title);
    expect(document.activeElement).toBe(editor.get(edit).element);
    expect(api.patch).not.toHaveBeenCalled();
    expect(api.get.mock.calls.filter(([url]) => url === endpoint)).toHaveLength(2);
});

it('discards the previous owner’s delayed response when switching accounts', async () => {
    const { auth, input, editor, wrapper } = await open();
    const pending = deferred();
    api.patch.mockReturnValueOnce(pending.promise);
    await input.setValue('Previous account');
    await submit(editor);
    expect(api.patch).toHaveBeenCalledTimes(1);
    api.get.mockResolvedValue(page(second));
    auth.setUser({ ...seeker, id: seeker.id + 1 });
    await flushPromises();
    pending.resolve({ data: { data: { ...resume, title: 'Previous account' } } });
    await flushPromises();
    expect(wrapper.get('.candidate-record-card h2').text()).toBe(second.title);
    expect(wrapper.text()).not.toContain('Previous account');
    expect(wrapper.emitted('changed')).toBeUndefined();
});
