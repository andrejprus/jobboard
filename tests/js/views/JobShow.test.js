import { describe, it, expect, vi } from 'vitest';
import JobShow from '@/views/Jobs/JobShow.vue';
import api from '@/services/api';
import { mountPage, makeJob, respondByUrl, httpError, networkError, deferred, seeker, employer, flushPromises } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const SLUG = 'senior-laravel-developer';
const PATH = `/jobs/${SLUG}`;

function serve({ job = makeJob(), applications = [] } = {}) {
    respondByUrl(api.get, {
        [`/jobs/${SLUG}`]: job instanceof Error ? job : { data: job },
        '/v1/candidate/applications': applications instanceof Error ? applications : { data: applications },
    });
}

async function chooseResume(wrapper, file = new File(['%PDF-1.4'], 'cv.pdf', { type: 'application/pdf' })) {
    const input = wrapper.find('input[type="file"]');
    Object.defineProperty(input.element, 'files', { value: file ? [file] : [], configurable: true });
    await input.trigger('change');
    return file;
}

describe('JobShow (job details page)', () => {
    it('checks application status only for the vacancy being shown', async () => {
        serve();
        await mountPage(JobShow, { path: PATH, user: seeker });

        expect(api.get).toHaveBeenCalledWith('/v1/candidate/applications', expect.objectContaining({ params: { job_id: 42 } }));
        expect(api.get).not.toHaveBeenCalledWith('/seeker/applications');
    });

    it('regression: job details page shows the job and lets a seeker apply', async () => {
        serve();
        api.post.mockResolvedValue({ data: { message: 'Application submitted successfully!', application: { id: 9, job_id: 42, status: 'pending' } } });
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: seeker });

        expect(api.get).toHaveBeenCalledWith(`/jobs/${SLUG}`, { signal: expect.any(AbortSignal) });
        const text = wrapper.text();
        for (const expected of ['Senior Laravel Developer', 'Acme Corp', 'Remote', 'Full-time', 'Engineering', '$100k - $120k', '2 hours ago', 'PHP', 'Laravel', 'We make anvils.']) {
            expect(text).toContain(expected);
        }
        expect(wrapper.find('time').attributes('datetime')).toBe('2026-12-09T08:00:00+00:00');
        const description = wrapper.find('[data-test="description"]');
        expect(description.element.textContent).toBe('Build things.\nShip them.\n\nRepeat.');
        expect(description.get('.whitespace-pre-wrap').element.textContent).toBe(description.element.textContent);
        expect(wrapper.find('a[href="https://acme.example"]').attributes('rel')).toContain('noopener');

        // apply
        const form = wrapper.find('[data-test="apply-form"]');
        expect(form.find('input[type="file"]').attributes('accept')).toBe('.pdf,.docx');
        const file = await chooseResume(wrapper);
        await wrapper.find('#cover_letter').setValue('  I love anvils.  ');
        await form.trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledTimes(1);
        const [url, body] = api.post.mock.calls[0];
        expect(url).toBe('/v1/candidate/jobs/42/apply');
        expect(body).toBeInstanceOf(FormData);
        expect(body.get('resume')).toBe(file);
        expect(body.get('cover_letter')).toBe('I love anvils.');

        const applied = wrapper.find('[data-test="applied"]');
        expect(applied.text()).toContain('Application submitted successfully!');
        expect(applied.find('[data-test="status-badge"]').text()).toBe('pending');
        expect(applied.find('a').attributes('href')).toBe('/candidate/applications');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('shows a loading state while the job loads', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: null });
        expect(wrapper.find('[data-test="loading"]').exists()).toBe(true);
        pending.resolve({ data: { data: makeJob() } });
        await flushPromises();
        expect(wrapper.find('[data-test="loading"]').exists()).toBe(false);
        expect(wrapper.find('h1').text()).toBe('Senior Laravel Developer');
    });

    it('regression: job details page shows a not-found state for an unknown slug', async () => {
        serve({ job: httpError(404, { message: 'Not found.' }) });
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: null });
        const box = wrapper.find('[data-test="not-found"]');
        expect(box.text()).toContain('Job not found');
        expect(box.find('a').attributes('href')).toBe('/jobs');
        expect(wrapper.find('[data-test="apply-panel"]').exists()).toBe(false);
    });

    it('shows other errors with a retry button', async () => {
        serve({ job: httpError(500, { message: 'Server Error' }) });
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: null });
        expect(wrapper.find('[data-test="error"]').text()).toContain('Server Error');

        serve();
        await wrapper.find('[data-test="error"] button').trigger('click');
        await flushPromises();
        expect(wrapper.find('[data-test="error"]').exists()).toBe(false);
        expect(wrapper.find('h1').text()).toBe('Senior Laravel Developer');
    });

    it('regression: guests see a log in to apply link that returns to the job', async () => {
        serve();
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: null });
        const guest = wrapper.find('[data-test="guest"]');
        const [login, register] = guest.findAll('a');
        expect(login.text()).toBe('Log in to apply');
        expect(login.attributes('href')).toBe(`/login?redirect=${PATH}`);
        expect(register.attributes('href')).toBe(`/register?redirect=${PATH}`);
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
        // guests never ask for seeker applications
        expect(api.get).not.toHaveBeenCalledWith('/v1/candidate/applications', expect.anything());
    });

    it('shows the employer who owns the job links to candidate matches and applications', async () => {
        serve();
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: employer });
        const links = wrapper.find('[data-test="owner-links"]').findAll('a');
        expect(links.map((a) => a.attributes('href'))).toEqual(['/jobs/42/match', '/employer/dashboard']);
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('tells other employers they cannot apply', async () => {
        serve();
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: { ...employer, company: { id: 99, name: 'Other' } } });
        expect(wrapper.find('[data-test="employer-note"]').text()).toBe('Employer accounts cannot apply to jobs.');
        expect(wrapper.find('[data-test="owner-links"]').exists()).toBe(false);
    });

    it('does not offer the form for a closed job', async () => {
        serve({ job: makeJob({ status: 'closed', skills: [], category: null, company: { id: 11, name: 'Acme Corp', logo: '/acme.png' } }) });
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: seeker });
        expect(wrapper.find('[data-test="closed"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('Closed');
        expect(wrapper.text()).toContain('No specific skills listed.');
        expect(wrapper.text()).toContain('No company description yet.');
        expect(wrapper.find('img').attributes('src')).toBe('/acme.png');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('shows a seeker their existing application instead of the form', async () => {
        serve({ applications: [{ id: 2, job: { id: 42 }, status: 'reviewed' }] });
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: seeker });
        const applied = wrapper.find('[data-test="applied"]');
        expect(applied.text()).toContain('You have applied for this job.');
        expect(applied.find('[data-test="status-badge"]').text()).toBe('reviewed');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('still shows the form when the seeker applications cannot be loaded', async () => {
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
        serve({ applications: httpError(500) });
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: seeker });
        expect(consoleError).toHaveBeenCalledWith('Failed to load your applications', expect.any(Error));
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(true);
    });

    it('asks for a resume before sending anything', async () => {
        serve();
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: seeker });
        await chooseResume(wrapper, null);
        await wrapper.find('[data-test="apply-form"]').trigger('submit');
        expect(api.post).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Please choose your resume (PDF or DOCX).');
    });

    it('sends no cover letter when it is left empty', async () => {
        serve();
        api.post.mockResolvedValue({ data: { application: { id: 3 } } });
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: seeker });
        await chooseResume(wrapper);
        await wrapper.find('[data-test="apply-form"]').trigger('submit');
        await flushPromises();
        expect(api.post.mock.calls[0][1].has('cover_letter')).toBe(false);
        // defaults when the server sends neither message nor status
        expect(wrapper.find('[data-test="applied"]').text()).toContain('Application submitted successfully!');
        expect(wrapper.find('[data-test="status-badge"]').text()).toBe('pending');
    });

    it('regression: applying twice shows the 409 already-applied message', async () => {
        serve();
        api.post.mockRejectedValueOnce(httpError(409, { message: 'You have already applied for this job.' }));
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: seeker });
        await chooseResume(wrapper);
        await wrapper.find('[data-test="apply-form"]').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="already-applied"]').text()).toBe('You have already applied for this job.');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('shows 422 field errors under the fields and a closed-job 422 as a message', async () => {
        serve();
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: seeker });
        await chooseResume(wrapper);

        api.post.mockRejectedValueOnce(httpError(422, {
            message: 'The resume field must be a file of type: pdf, doc, docx.',
            errors: { resume: ['The resume field must be a file of type: pdf, doc, docx.'], cover_letter: ['The cover letter must be a string.'] },
        }));
        await wrapper.find('[data-test="apply-form"]').trigger('submit');
        await flushPromises();
        expect(wrapper.text()).toContain('The resume field must be a file of type: pdf, doc, docx.');
        expect(wrapper.text()).toContain('The cover letter must be a string.');
        expect(wrapper.find('[data-test="apply-error"]').exists()).toBe(false);

        api.post.mockRejectedValueOnce(httpError(422, { message: 'This job is no longer accepting applications.' }));
        await wrapper.find('[data-test="apply-form"]').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="apply-error"]').text()).toBe('This job is no longer accepting applications.');
        expect(wrapper.text()).not.toContain('The cover letter must be a string.');

        api.post.mockRejectedValueOnce(httpError(422, {}));
        await wrapper.find('[data-test="apply-form"]').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="apply-error"]').text()).toBe('This job is not accepting applications.');
    });

    it('shows 403, 500 and network failures as a message and re-enables the button', async () => {
        serve();
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: seeker });
        await chooseResume(wrapper);
        const cases = [
            [httpError(403, { message: 'This action is only available to seekers.' }), 'This action is only available to seekers.'],
            [httpError(500, {}), 'Could not submit your application. Please try again.'],
            [networkError(), 'Could not reach the server. Check your connection and try again.'],
        ];
        for (const [error, message] of cases) {
            const pending = deferred();
            api.post.mockReturnValueOnce(pending.promise);
            await wrapper.find('[data-test="apply-form"]').trigger('submit');
            const button = wrapper.find('button[type="submit"]');
            expect(button.attributes('disabled')).toBeDefined();
            expect(button.text()).toBe('Submitting...');
            pending.reject(error);
            await flushPromises();
            expect(wrapper.find('[data-test="apply-error"]').text()).toBe(message);
            expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeUndefined();
        }
    });

    it('regression: job page only links http(s) company websites', async () => {
        serve({ job: makeJob({ company: { id: 11, name: 'Acme Corp', website: 'javascript:alert(document.cookie)' } }) });
        const { wrapper } = await mountPage(JobShow, { path: PATH, user: null });
        const link = wrapper.find('[data-test="company"] a');
        expect(link.attributes('href')).toBe('https://javascript:alert(document.cookie)');

        serve({ job: makeJob({ company: { id: 11, name: 'Acme Corp', website: 'acme.example' } }) });
        const second = await mountPage(JobShow, { path: PATH, user: null });
        expect(second.wrapper.find('[data-test="company"] a').attributes('href')).toBe('https://acme.example');

        serve({ job: makeJob({ company: { id: 11, name: 'Acme Corp', website: null } }) });
        const third = await mountPage(JobShow, { path: PATH, user: null });
        expect(third.wrapper.find('[data-test="company"] a').exists()).toBe(false);
    });

    it('loads the new job when the slug changes and ignores routes without a slug', async () => {
        respondByUrl(api.get, {
            [`/jobs/${SLUG}`]: { data: makeJob() },
            '/jobs/other-job': { data: makeJob({ id: 43, slug: 'other-job', title: 'Other Job' }) },
        });
        const { wrapper, router } = await mountPage(JobShow, { path: PATH, user: null });
        await router.push('/jobs/other-job');
        await flushPromises();
        expect(wrapper.find('h1').text()).toBe('Other Job');

        api.get.mockClear();
        await router.push('/about');
        await flushPromises();
        expect(api.get).not.toHaveBeenCalled();
    });
});
