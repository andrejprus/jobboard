import { expect, it, vi } from 'vitest';
import api from '@/api/client';
import TasksView from '@/modules/recruitment/pages/TasksView.vue';
import { employer, flushPromises, mountPage, respondByUrl } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn() },
}));

it('filters tasks using the selected status code and renders the translated label', async () => {
    const tasks = [
        { id: 1, title: 'Review interviews', status: 'open', priority: 'normal' },
        { id: 2, title: 'Update the shortlist', status: 'done', priority: 'high' },
    ];
    respondByUrl(api.get, {
        '/v1/employer/jobs': { data: [] },
        '/v1/employer/tasks': ({ params }) => ({
            data: params.status ? tasks.filter(task => task.status === params.status) : tasks,
        }),
    });

    const { wrapper } = await mountPage(TasksView, { path: '/employer/tasks?company_id=11', user: employer });
    const filter = wrapper.get('select');
    expect(filter.findAll('option').map(option => [option.element.value, option.text()])).toEqual([
        ['', 'All tasks'], ['open', 'Open'], ['in_progress', 'In progress'], ['done', 'Done'],
    ]);

    await filter.setValue('done');
    await flushPromises();

    expect(wrapper.text()).toContain('Update the shortlist');
    expect(wrapper.text()).not.toContain('Review interviews');
    expect(api.get).toHaveBeenLastCalledWith('/v1/employer/tasks', expect.objectContaining({
        params: { company_id: '11', page: 1, status: 'done' },
    }));
    wrapper.unmount();
});
