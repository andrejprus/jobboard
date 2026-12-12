import { describe, it, expect, vi } from 'vitest';
import CandidateSearch from '@/modules/recruitment/pages/CandidateSearch.vue';
import CandidateMatch from '@/modules/recruitment/pages/CandidateMatch.vue';
import ResumeAlerts from '@/modules/resumes/pages/ResumeAlerts.vue';
import ActivityView from '@/modules/notifications/pages/EmployerActivityView.vue';
import api from '@/api/client';
import { mountPage, respondByUrl, httpError, deferred, employer, flushPromises } from '../helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('CandidateSearch', () => {
    const directoryUrl = '/v1/employer/candidate-search';
    const defaultCompany = { company_id: String(employer.company.id) };
    const candidates = [
        { id: 7, name: 'Sam Seeker', email: 'sam@example.com', skills: [{ id: 1, name: 'PHP' }], skills_count: 1, matched_skill_ids: [1] },
        { id: 8, name: 'Kim', email: 'kim@example.com', skills: [] },
    ];

    it('discards a late directory response after switching companies', async () => {
        const previous = deferred();
        api.get.mockImplementation((url, { params } = {}) => {
            if (params.company_id === '10') return previous.promise;
            return Promise.resolve({ data: { data: [{ id: 8, name: 'New company candidate', skills: [] }] } });
        });
        const { wrapper, router } = await mountPage(CandidateSearch, { path: '/employer/search?company_id=10', user: employer });

        await router.push('/employer/search?company_id=20');
        await flushPromises();
        expect(wrapper.text()).toContain('New company candidate');
        previous.resolve({ data: { data: candidates } });
        await flushPromises();

        expect(wrapper.text()).toContain('New company candidate');
        expect(wrapper.text()).not.toContain('Sam Seeker');
    });

    it('regression: candidate search uses the api client with params, not a Bearer token', async () => {
        api.get.mockResolvedValue({ data: { data: candidates } });
        const { wrapper } = await mountPage(CandidateSearch, { path: '/employer/search', user: employer });

        expect(api.get).toHaveBeenCalledWith(directoryUrl, { params: defaultCompany, signal: expect.any(AbortSignal) });
        const rows = wrapper.findAll('[data-test="candidate"]');
        expect(rows).toHaveLength(2);
        expect(rows[0].text()).toContain('1 Matched Skills');
        expect(rows[0].text()).toContain('PHP');
        expect(rows[1].text()).not.toContain('Matched Skills');

        await wrapper.find('#keywords').setValue(' PHP AND Laravel ');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith(directoryUrl, {
            params: { ...defaultCompany, search: 'PHP AND Laravel', search_mode: 'keyword' }, signal: expect.any(AbortSignal),
        });
    });

    it('searches by the picked skills', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        api.get.mockImplementation(async (url) => ({ data: { data: url === '/v1/public/references/skills' ? [{ id: 3, name: 'C#' }] : [] } }));
        const { wrapper } = await mountPage(CandidateSearch, { path: '/employer/search', user: employer });
        expect(wrapper.text()).toContain('No candidates found.');

        await wrapper.find('#candidate-skills').setValue('c#');
        await vi.advanceTimersByTimeAsync(300);
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/v1/public/references/skills', { params: { q: 'c#', locale: 'en', per_page: 20 }, signal: expect.any(AbortSignal) });
        await wrapper.find('[role="option"]').trigger('click');

        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith(directoryUrl, { params: { ...defaultCompany, skills: [3] }, signal: expect.any(AbortSignal) });
    });

    it('shows loading and error states', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(CandidateSearch, { path: '/employer/search', user: employer });
        expect(wrapper.get('form button[aria-busy="true"]').attributes('disabled')).toBeDefined();
        pending.reject(httpError(403, { message: 'This action is only available to employers.' }));
        await flushPromises();
        expect(wrapper.get('[role="alert"][data-state="error"]').text()).toContain('This action is only available to employers.');

        api.get.mockResolvedValue({ data: {} });
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.text()).toContain('No candidates found.');
    });

    it('binds a saved-search filter error to the original field and preserves both inputs', async () => {
        api.get.mockResolvedValue({ data: { data: [] } });
        api.post.mockRejectedValue(httpError(422, { message: 'Invalid filters', errors: { 'filters.search': ['Correct the Boolean expression.'] } }));
        const { wrapper } = await mountPage(CandidateSearch, { path: '/employer/search', user: employer });

        const keywords = wrapper.get('#keywords');
        await keywords.setValue('PHP AND');
        const name = wrapper.get('#saved-candidate-search');
        await name.setValue('Hiring search');
        await wrapper.findAll('form').find((form) => form.find('#saved-candidate-search').exists()).trigger('submit');
        await flushPromises();

        expect(keywords.attributes('aria-invalid')).toBe('true');
        expect(wrapper.get('#keywords-error').text()).toBe('Correct the Boolean expression.');
        expect(keywords.element.value).toBe('PHP AND');
        expect(name.element.value).toBe('Hiring search');
    });
});

describe('CandidateMatch', () => {
    it('can open the second page of matches within the selected company', async () => {
        api.get.mockImplementation((url, { params } = {}) => {
            const page = params?.page ?? 1;
            return Promise.resolve({ data: {
                job: { id: 42, title: 'Engineer' },
                candidates: { data: [{ id: page, name: `Candidate page ${page}`, skills: [] }], total: 16, current_page: page, last_page: 2 },
            } });
        });
        const { wrapper } = await mountPage(CandidateMatch, { path: '/jobs/42/match?company_id=12', user: employer });
        expect(wrapper.text()).toContain('Candidate page 1');
        await wrapper.get('button[aria-label="Page 2 of 2"]').trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Candidate page 2');
        expect(wrapper.text()).not.toContain('Candidate page 1');
        expect(api.get).toHaveBeenLastCalledWith('/jobs/42/matches', expect.objectContaining({ params: { company_id: '12', page: 2 } }));
    });

    it('regression: candidate match shows the job title and an empty list for a job without skills', async () => {
        api.get.mockResolvedValue({ data: { job: { id: 43, title: 'Junior Vue Developer', slug: 'junior-vue-developer' }, candidates: { data: [], total: 0 } } });
        const { wrapper } = await mountPage(CandidateMatch, { path: '/jobs/43/match', user: employer });

        // one request, to the match endpoint only (no /api/jobs/{id} lookup by id)
        expect(api.get).toHaveBeenCalledTimes(1);
        expect(api.get).toHaveBeenCalledWith('/jobs/43/matches', { params: {}, signal: expect.any(AbortSignal) });
        expect(wrapper.find('h1').text()).toBe('Candidate Matches for Junior Vue Developer');
        expect(wrapper.find('a[href="/jobs/junior-vue-developer"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('No matching candidates found.');
    });

    it('lists the ranked candidates and says when only the top ones are shown', async () => {
        api.get.mockResolvedValue({
            data: {
                job: { id: 42, title: 'Senior Laravel Developer', slug: 'senior-laravel-developer' },
                candidates: { data: [{ id: 7, name: 'Sam Seeker', email: 'sam@example.com', skills_count: 2, skills: [{ id: 1, name: 'PHP' }, { id: 2, name: 'Laravel' }] }], total: 16 },
            },
        });
        const { wrapper } = await mountPage(CandidateMatch, { path: '/jobs/42/match', user: employer });
        const row = wrapper.find('[data-test="candidate"]');
        expect(row.text()).toContain('Sam Seeker');
        expect(row.text()).toContain('2 Matched Skills');
        expect(row.text()).toContain('Laravel');
        expect(wrapper.text()).toContain('Showing the top 1 of 16 candidates.');
    });

    it('copes with an old-style response and with errors', async () => {
        api.get.mockResolvedValue({ data: [] });
        const legacy = await mountPage(CandidateMatch, { path: '/jobs/9/match', user: employer });
        expect(legacy.wrapper.find('h1').text()).toBe('Candidate Matches for Job #9');
        expect(legacy.wrapper.text()).toContain('No matching candidates found.');

        api.get.mockRejectedValue(httpError(403, { message: 'You can only match candidates for your own jobs.' }));
        const forbidden = await mountPage(CandidateMatch, { path: '/jobs/9/match', user: employer });
        expect(forbidden.wrapper.find('[role="alert"]').text()).toContain('You can only match candidates for your own jobs.');
    });

    it('shows a loading state', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(CandidateMatch, { path: '/jobs/9/match', user: employer });
        expect(wrapper.text()).toContain('Loading matches...');
        pending.resolve({ data: { job: null, candidates: { data: [] } } });
        await flushPromises();
        expect(wrapper.text()).not.toContain('Loading matches...');
    });
});

describe('Recruitment notification cursors', () => {
    it('walks back and forth in the visible company feed', async () => {
        api.get.mockImplementation(async (_url, config) => {
            const older = config.params.cursor === 'older';
            return {
                data: {
                    data: [{ id: older ? 'event-1' : 'event-2', action: older ? 'job.recruitment_updated' : 'company.updated' }],
                    meta: { next_cursor: older ? null : 'older', prev_cursor: older ? 'newer' : null },
                },
            };
        });
        const { wrapper } = await mountPage(ActivityView, { path: '/employer/notifications?company_id=2', user: employer });
        expect(wrapper.text()).toContain('Company profile updated');

        await wrapper.get('[data-test=cursor-next]').trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain('Vacancy recruitment targets updated');
        expect(api.get).toHaveBeenLastCalledWith('/v1/employer/notifications', expect.objectContaining({
            params: { company_id: '2', pagination: 'cursor', cursor: 'older' },
        }));

        await wrapper.get('[data-test=cursor-prev]').trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Company profile updated');
    });
});

describe('ResumeAlerts', () => {
    const alertRequest = { cache: false, signal: expect.any(AbortSignal) };
    async function answerDeletion(label) {
        const dialog = document.querySelector('[role="alertdialog"]');
        expect(dialog.textContent).toContain('Delete this alert?');
        expect(api.delete).not.toHaveBeenCalled();
        const button = Array.from(dialog.querySelectorAll('button')).find((action) => action.textContent.trim() === label);
        expect(button).toBeDefined();
        button.click();
        await flushPromises();
    }

    it('follows the next cursor without exposing unrelated alerts', async () => {
        api.get.mockResolvedValueOnce({
            data: [{ id: 3, name: 'Newest alert' }],
            headers: { link: '</api/alerts?cursor=older>; rel="next"' },
        }).mockResolvedValueOnce({ data: [{ id: 2, name: 'Older alert' }] });
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });

        const next = wrapper.findAll('button').find((button) => button.text().trim() === 'Next');
        expect(next?.exists()).toBe(true);
        await next.trigger('click');
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/alerts', { ...alertRequest, params: { cursor: 'older' } });
        expect(api.get.mock.calls[0][1].signal.aborted).toBe(true);
        expect(wrapper.get('[data-test=alert]').text()).toContain('Older alert');
        expect(wrapper.text()).not.toContain('Newest alert');
    });


    const alerts = [{ id: 1, name: 'Senior PHP Devs', keywords: 'PHP, Laravel' }, { id: 2, name: 'Vue', keywords: 'Vue' }];

    it('lists, creates and deletes alerts through the api client', async () => {
        let list = [...alerts];
        api.get.mockImplementation(async () => ({ data: list }));
        api.post.mockImplementation(async (url, body) => {
            list = [...list, { id: 3, ...body }];
            return { data: { id: 3, ...body } };
        });
        api.delete.mockImplementation(async (url) => {
            list = list.filter((alert) => url !== '/alerts/' + alert.id);
            return { data: null, status: 204 };
        });
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });

        expect(api.get).toHaveBeenCalledWith('/alerts', alertRequest);
        expect(wrapper.findAll('[data-test="alert"]')).toHaveLength(2);
        expect(wrapper.text()).toContain('Keywords: PHP, Laravel');

        await wrapper.find('#alert-name').setValue('Go devs');
        await wrapper.find('#alert-keywords').setValue('Go');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/alerts', { name: 'Go devs', keywords: 'Go' });
        expect(wrapper.findAll('[data-test="alert"]')).toHaveLength(3);
        expect(wrapper.find('#alert-name').element.value).toBe('');

        await wrapper.findAll('[data-test="alert"]')[0].find('button').trigger('click');
        await flushPromises();
        await answerDeletion('Delete');
        expect(api.delete).toHaveBeenCalledWith('/alerts/1');
        expect(document.querySelector('[role="alertdialog"]')).toBeNull();
        expect(wrapper.findAll('[data-test="alert"]').map((a) => a.find('h3').text())).toEqual(['Vue', 'Go devs']);
    });

    it('does nothing when the delete is not confirmed', async () => {
        api.get.mockResolvedValue({ data: alerts });
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });
        await wrapper.find('[data-test="alert"] button').trigger('click');
        await answerDeletion('Cancel');
        expect(document.querySelector('[role="alertdialog"]')).toBeNull();
        expect(api.delete).not.toHaveBeenCalled();
        expect(wrapper.findAll('[data-test="alert"]')).toHaveLength(2);
    });

    it('regression: resume alerts show failures inline instead of alert()', async () => {
        const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});
        api.get.mockResolvedValue({ data: alerts });
        api.post.mockRejectedValue(httpError(422, { message: 'The name field is required.', errors: { name: ['The name field is required.'], keywords: ['Too long.'] } }));
        api.delete.mockRejectedValue(httpError(403, { message: 'This action is unauthorized.' }));
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });

        await wrapper.get('input[name="name"]').setValue('Engineering');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.get('[data-test="form-error"]').text()).toContain('The name field is required.');
        const keywords = wrapper.get('input[name="keywords"]');
        expect(keywords.attributes('aria-invalid')).toBe('true');
        expect(wrapper.get(`[id="${keywords.attributes('aria-errormessage')}"]`).text()).toBe('Too long.');

        api.post.mockRejectedValue(httpError(500));
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="form-error"]').text()).toBe('Failed to create alert.');
        expect(wrapper.text()).not.toContain('Too long.');

        await wrapper.find('[data-test="alert"] button').trigger('click');
        await flushPromises();
        await answerDeletion('Delete');
        expect(document.querySelector('[role="alertdialog"] [role="alert"]').textContent).toBe('This action is unauthorized.');
        expect(wrapper.findAll('[data-test="alert"]')).toHaveLength(2);
        expect(alertSpy).not.toHaveBeenCalled();
    });

    it('regression: resume alerts shows a load failure', async () => {
        api.get.mockRejectedValue(httpError(500));
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });
        expect(wrapper.get('[data-test="list-error"]').text()).toContain('Failed to load alerts.');
        expect(wrapper.find('[data-state="empty"]').exists()).toBe(false);
        api.get.mockResolvedValue({ data: [] });
        await wrapper.get('[data-test="state-action"]').trigger('click');
        await flushPromises();
        expect(wrapper.get('[data-state="empty"]').text()).toContain('No alerts configured.');
    });

    it('shows a loading state', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });
        expect(wrapper.get('[data-state="loading"] [role="status"]').text()).toContain('Loading');
        expect(wrapper.find('[data-state="loading"] .ui-skeleton').exists()).toBe(true);
        pending.resolve({ data: [] });
        await flushPromises();
        expect(wrapper.text()).toContain('No alerts configured.');
    });
});
