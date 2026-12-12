import { expect, it, vi } from 'vitest';
import api from '@/api/client';
import TasksView from '@/modules/recruitment/pages/TasksView.vue';
import { employer, flushPromises, mountPage, respondByUrl } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), patch: vi.fn() },
}));

it('keeps the due date of a task that is opened and saved again', async () => {
    // The API returns moments as ISO 8601 with an offset.
    const due = '2026-12-20T10:30:00+00:00';
    respondByUrl(api.get, {
        '/v1/employer/jobs': { data: [] },
        '/v1/employer/tasks': { data: [{ id: 4, title: 'Prepare the offer', status: 'open', priority: 'normal', due_at: due }] },
    });
    api.patch.mockResolvedValue({ data: { data: {} } });

    const { wrapper } = await mountPage(TasksView, { path: '/employer/tasks?company_id=11', user: employer });
    await wrapper.findAll('button').find((button) => button.text().includes('Prepare the offer')).trigger('click');
    await flushPromises();

    const input = wrapper.get('input[type="datetime-local"]');
    expect(new Date(input.element.value).toISOString()).toBe(new Date(due).toISOString());

    await wrapper.findAll('form').find((form) => form.find('input[type="datetime-local"]').exists()).trigger('submit');
    await flushPromises();

    expect(api.patch).toHaveBeenCalledWith(
        '/v1/employer/tasks/4',
        expect.objectContaining({ due_at: new Date(due).toISOString() }),
        expect.anything(),
    );
    wrapper.unmount();
});
