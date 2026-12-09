import { describe, it, expect, vi } from 'vitest';
import EmployerDashboard from '@/views/Employer/EmployerDashboard.vue';
import CandidateSearch from '@/views/Employer/CandidateSearch.vue';
import CandidateMatch from '@/views/Employer/CandidateMatch.vue';
import ResumeAlerts from '@/views/Employer/ResumeAlerts.vue';
import api from '@/services/api';
import { mountPage, respondByUrl, httpError, deferred, employer, flushPromises } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const sam = { id: 7, name: 'Sam Seeker', email: 'sam@example.com' };

// The open chat dialog's backdrop and panel, found by role rather than by test hooks:
// the backdrop is the fixed, aria-hidden layer; the panel is the box around the message box and the buttons.
function chatDialogParts(wrapper) {
    const modal = wrapper.find('[data-test="chat-modal"]');
    const overlay = modal.findAll('[aria-hidden="true"]').find((el) => el.classes().includes('fixed'));
    const buttons = modal.findAll('button').map((b) => b.element);
    let panel = modal.find('textarea').element;
    while (!buttons.every((b) => panel.contains(b))) panel = panel.parentElement;
    return { modal, overlay, panel };
}
const dashboardJobs = [
    {
        id: 42,
        title: 'Senior Laravel Developer',
        slug: 'senior-laravel-developer',
        applications: [
            { id: 1, user_id: 7, status: 'reviewed', cover_letter: 'Line one\nLine two', resume_path: 'resumes/sam.pdf', user: sam },
            { id: 2, user_id: 8, status: 'hired', cover_letter: null, resume_path: 'resumes/kim.pdf', user: { id: 8, name: 'Kim', email: 'kim@example.com' } },
        ],
    },
    { id: 43, title: 'Junior Vue Developer', slug: 'junior-vue-developer', applications: [] },
];

describe('EmployerDashboard', () => {
    it('lists each job with its applications, status badges and resume links', async () => {
        respondByUrl(api.get, { '/employer/applications': dashboardJobs });
        const { wrapper } = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer });

        expect(api.get).toHaveBeenCalledWith('/employer/applications');
        const [first, second] = wrapper.findAll('[data-test="job"]');
        expect(first.text()).toContain('2 Applications');
        expect(second.text()).toContain('0 Applications');
        expect(second.text()).toContain('No applications received yet.');

        const apps = first.findAll('[data-test="application"]');
        expect(apps[0].text()).toContain('Sam Seeker');
        expect(apps[0].text()).toContain('sam@example.com');
        expect(apps[0].text()).toContain('Line one\nLine two');
        expect(apps[0].find('a[href="/api/v1/employer/applications/1/resume"]').exists()).toBe(true);
        expect(apps[1].find('[data-test="status-badge"]').attributes('data-tone')).toBe('success');

        expect(wrapper.findAll('a').map((a) => a.attributes('href'))).toEqual(expect.arrayContaining(['/employer/search', '/employer/alerts', '/jobs/senior-laravel-developer']));
    });

    it('regression: every job on the dashboard links to its candidate matches, even without applications', async () => {
        respondByUrl(api.get, { '/employer/applications': [{ ...dashboardJobs[1], slug: null }] });
        const { wrapper } = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer });
        const job = wrapper.find('[data-test="job"]');
        expect(job.find('a[href="/jobs/43/match"]').text()).toBe('Find Candidates');
        expect(job.text()).toContain('0 Applications');
        expect(job.find('a[href^="/jobs/junior"]').exists()).toBe(false);
    });

    it('regression: reviewed applications get a badge style on the dashboard', async () => {
        respondByUrl(api.get, { '/employer/applications': dashboardJobs });
        const { wrapper } = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer });
        const badge = wrapper.find('[data-test="application"] [data-test="status-badge"]');
        expect(badge.text()).toBe('reviewed');
        expect(badge.attributes('data-tone')).toBe('info');
    });

    it('shows the loading, empty and error states', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer });
        expect(wrapper.text()).toContain('Loading applications...');
        pending.resolve({ data: [] });
        await flushPromises();
        expect(wrapper.text()).toContain("You haven't posted any jobs yet.");
        expect(wrapper.find('a[href="/jobs/create"]').exists()).toBe(true);

        respondByUrl(api.get, { '/employer/applications': httpError(403, { message: 'User does not have a company profile.' }) });
        const failed = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer });
        expect(failed.wrapper.find('[role="alert"]').text()).toBe('User does not have a company profile.');
    });

    it('starts a conversation from the chat modal and opens it', async () => {
        respondByUrl(api.get, { '/employer/applications': dashboardJobs });
        api.post.mockResolvedValue({ data: { conversation: { id: 77 }, message: { id: 1 } } });
        const { wrapper, router } = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer });

        await wrapper.find('[data-test="application"] button').trigger('click');
        const modal = wrapper.find('[data-test="chat-modal"]');
        expect(modal.text()).toContain('Start Conversation with Sam Seeker');
        expect(modal.text()).toContain('"Senior Laravel Developer"');

        await modal.find('textarea').setValue('  Hi Sam, are you free for a call?  ');
        await modal.findAll('button')[0].trigger('click');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/conversations', { seeker_id: 7, job_listing_id: 42, message: 'Hi Sam, are you free for a call?' });
        expect(wrapper.find('[data-test="chat-modal"]').exists()).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/chat?id=77');
    });

    it('regression: a failed chat start shows an inline error in the modal instead of alert()', async () => {
        const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});
        respondByUrl(api.get, { '/employer/applications': dashboardJobs });
        api.post.mockRejectedValue(httpError(422, { message: 'The selected seeker id is invalid.' }));
        const { wrapper, router } = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer });

        await wrapper.find('[data-test="application"] button').trigger('click');
        const modal = wrapper.find('[data-test="chat-modal"]');
        await modal.find('textarea').setValue('Hello');
        await modal.findAll('button')[0].trigger('click');
        await flushPromises();

        expect(alertSpy).not.toHaveBeenCalled();
        expect(wrapper.find('[data-test="chat-error"]').text()).toBe('The selected seeker id is invalid.');
        expect(wrapper.find('[data-test="chat-modal"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="chat-modal"] textarea').element.value).toBe('Hello');
        expect(router.currentRoute.value.fullPath).toBe('/employer/dashboard');
    });

    // jsdom has no layout or painting, so this checks the DOM that decides what paints on top.
    it('regression: the chat dialog panel is a positioned box after the overlay, so it is stacked above it', async () => {
        respondByUrl(api.get, { '/employer/applications': dashboardJobs });
        const { wrapper } = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer });
        await wrapper.find('[data-test="application"] button').trigger('click');
        const { modal, overlay, panel } = chatDialogParts(wrapper);

        // Positioned boxes with z-index auto in one stacking context paint in document order: the panel
        // must be positioned and come after the full-screen overlay. Tailwind v4's bare `transform` is a no-op.
        const panelClasses = [...panel.classList];
        expect(panelClasses.some((c) => ['relative', 'absolute', 'fixed', 'sticky'].includes(c))).toBe(true);
        expect(panelClasses).not.toContain('transform');
        expect(overlay.element.contains(panel)).toBe(false);
        expect(overlay.element.compareDocumentPosition(panel) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
        // nothing between the panel and the dialog root opens a lower stacking context
        const between = [];
        for (let el = panel.parentElement; el !== modal.element; el = el.parentElement) between.push(...el.classList);
        expect(between.filter((c) => /^(z-|transform|opacity-|relative|absolute|fixed|sticky)/.test(c))).toEqual([]);

        // canonical v4 translucent backdrop
        expect(overlay.classes()).toContain('bg-gray-500/75');
        expect(modal.find('.opacity-75').exists()).toBe(false);

        // an accessible modal dialog labelled by its heading
        expect(modal.attributes('role')).toBe('dialog');
        expect(modal.attributes('aria-modal')).toBe('true');
        expect(modal.find(`#${modal.attributes('aria-labelledby')}`).text()).toBe('Start Conversation with Sam Seeker');
    });

    it('regression: the chat dialog closes from its overlay or Escape, focuses the message box, and Send posts through the api client', async () => {
        respondByUrl(api.get, { '/employer/applications': dashboardJobs });
        api.post.mockResolvedValue({ data: { conversation: { id: 78 }, message: { id: 1 } } });
        const { wrapper, router } = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer, attachTo: document.body });
        const modal = () => wrapper.find('[data-test="chat-modal"]');
        const openChat = async () => {
            await wrapper.find('[data-test="application"] button').trigger('click');
            await flushPromises();
        };

        await openChat();
        await chatDialogParts(wrapper).overlay.trigger('click');
        expect(modal().exists()).toBe(false);
        expect(api.post).not.toHaveBeenCalled();

        await openChat();
        expect(document.activeElement).toBe(modal().find('textarea').element);
        await modal().find('textarea').trigger('keydown', { key: 'Escape' });
        expect(modal().exists()).toBe(false);

        await openChat();
        // a click inside the panel leaves the dialog open
        await modal().find('h3').trigger('click');
        expect(modal().exists()).toBe(true);
        await modal().find('textarea').setValue('Hello Sam');
        await modal().findAll('button').find((b) => b.text() === 'Send Message').trigger('click');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/conversations', { seeker_id: 7, job_listing_id: 42, message: 'Hello Sam' });
        expect(modal().exists()).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/chat?id=78');
    });

    it('asks for a message before sending and closes with Cancel', async () => {
        respondByUrl(api.get, { '/employer/applications': dashboardJobs });
        const { wrapper } = await mountPage(EmployerDashboard, { path: '/employer/dashboard', user: employer });

        await wrapper.find('[data-test="application"] button').trigger('click');
        await wrapper.find('[data-test="chat-modal"]').findAll('button')[0].trigger('click');
        expect(api.post).not.toHaveBeenCalled();
        expect(wrapper.find('[data-test="chat-error"]').text()).toBe('Please write a message first.');

        await wrapper.find('[data-test="chat-modal"]').findAll('button')[1].trigger('click');
        expect(wrapper.find('[data-test="chat-modal"]').exists()).toBe(false);

        // reopening starts clean
        await wrapper.findAll('[data-test="application"]')[1].find('button').trigger('click');
        expect(wrapper.find('[data-test="chat-error"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="chat-modal"]').text()).toContain('Start Conversation with Kim');
    });
});

describe('CandidateSearch', () => {
    const candidates = [
        { id: 7, name: 'Sam Seeker', email: 'sam@example.com', skills: [{ id: 1, name: 'PHP' }], skills_count: 1 },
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

        expect(api.get).toHaveBeenCalledWith('/candidates', { params: {}, signal: expect.any(AbortSignal) });
        const rows = wrapper.findAll('[data-test="candidate"]');
        expect(rows).toHaveLength(2);
        expect(rows[0].text()).toContain('1 Matched Skills');
        expect(rows[0].text()).toContain('PHP');
        expect(rows[1].text()).not.toContain('Matched Skills');

        await wrapper.find('#keywords').setValue(' PHP AND Laravel ');
        await wrapper.find('#keywords').trigger('keyup', { key: 'Enter' });
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/candidates', { params: { search: 'PHP AND Laravel' }, signal: expect.any(AbortSignal) });
    });

    it('searches by the picked skills', async () => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
        api.get.mockImplementation(async (url) => (url === '/skills' ? { data: [{ id: 3, name: 'C#' }] } : { data: { data: [] } }));
        const { wrapper } = await mountPage(CandidateSearch, { path: '/employer/search', user: employer });
        expect(wrapper.text()).toContain('No candidates found.');

        await wrapper.find('#candidate-skills').setValue('c#');
        await vi.advanceTimersByTimeAsync(300);
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/skills', { params: { query: 'c#' } });
        await wrapper.find('[role="listbox"] button').trigger('click');

        await wrapper.findAll('button').find((b) => b.text() === 'Search Candidates').trigger('click');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/candidates', { params: { skills: [3] }, signal: expect.any(AbortSignal) });
    });

    it('shows loading and error states', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(CandidateSearch, { path: '/employer/search', user: employer });
        expect(wrapper.text()).toContain('Loading...');
        pending.reject(httpError(403, { message: 'This action is only available to employers.' }));
        await flushPromises();
        expect(wrapper.find('[role="alert"]').text()).toBe('This action is only available to employers.');

        api.get.mockResolvedValue({ data: {} });
        await wrapper.findAll('button').find((b) => b.text() === 'Search Candidates').trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('No candidates found.');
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

describe('ResumeAlerts', () => {
    const alerts = [{ id: 1, name: 'Senior PHP Devs', keywords: 'PHP, Laravel' }, { id: 2, name: 'Vue', keywords: 'Vue' }];

    it('lists, creates and deletes alerts through the api client', async () => {
        let list = [...alerts];
        api.get.mockImplementation(async () => ({ data: list }));
        api.post.mockImplementation(async (url, body) => {
            list = [...list, { id: 3, ...body }];
            return { data: { id: 3, ...body } };
        });
        api.delete.mockResolvedValue({ data: null, status: 204 });
        const confirm = vi.spyOn(window, 'confirm').mockReturnValue(true);
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });

        expect(api.get).toHaveBeenCalledWith('/alerts');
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
        expect(confirm).toHaveBeenCalled();
        expect(api.delete).toHaveBeenCalledWith('/alerts/1');
        expect(wrapper.findAll('[data-test="alert"]').map((a) => a.find('h3').text())).toEqual(['Vue', 'Go devs']);
    });

    it('does nothing when the delete is not confirmed', async () => {
        api.get.mockResolvedValue({ data: alerts });
        vi.spyOn(window, 'confirm').mockReturnValue(false);
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });
        await wrapper.find('[data-test="alert"] button').trigger('click');
        expect(api.delete).not.toHaveBeenCalled();
        expect(wrapper.findAll('[data-test="alert"]')).toHaveLength(2);
    });

    it('regression: resume alerts show failures inline instead of alert()', async () => {
        const alertSpy = vi.spyOn(window, 'alert').mockImplementation(() => {});
        api.get.mockResolvedValue({ data: alerts });
        api.post.mockRejectedValue(httpError(422, { message: 'The name field is required.', errors: { name: ['The name field is required.'], keywords: ['Too long.'] } }));
        api.delete.mockRejectedValue(httpError(403, { message: 'This action is unauthorized.' }));
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });

        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="form-error"]').text()).toBe('The name field is required.');
        expect(wrapper.text()).toContain('Too long.');

        api.post.mockRejectedValue(httpError(500));
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="form-error"]').text()).toBe('Failed to create alert.');
        expect(wrapper.text()).not.toContain('Too long.');

        await wrapper.find('[data-test="alert"] button').trigger('click');
        await flushPromises();
        expect(wrapper.find('[data-test="list-error"]').text()).toBe('This action is unauthorized.');
        expect(wrapper.findAll('[data-test="alert"]')).toHaveLength(2);
        expect(alertSpy).not.toHaveBeenCalled();
    });

    it('regression: resume alerts shows a load failure', async () => {
        api.get.mockRejectedValue(httpError(500));
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });
        expect(wrapper.find('[data-test="list-error"]').text()).toBe('Failed to load alerts.');
        expect(wrapper.text()).toContain('No alerts configured.');
    });

    it('shows a loading state', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(ResumeAlerts, { path: '/employer/alerts', user: employer });
        expect(wrapper.text()).toContain('Loading...');
        pending.resolve({ data: [] });
        await flushPromises();
        expect(wrapper.text()).toContain('No alerts configured.');
    });
});
