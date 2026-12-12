import { describe, it, expect, vi } from 'vitest';
import JobShow from '@/modules/jobs/pages/JobShow.vue';
import FormRichTextEditor from '@/components/forms/FormRichTextEditor.vue';
import api from '@/api/client';
import { mountPage, makeJob, respondByUrl, httpError, networkError, deferred, seeker, employer, flushPromises } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const SLUG = 'senior-laravel-developer';
const PATH = `/jobs/${SLUG}`;

function serve({ job = makeJob(), applications = [] } = {}) {
    respondByUrl(api.get, {
        [`/jobs/${SLUG}`]: job instanceof Error ? job : { data: job },
        [`/v1/public/jobs/${SLUG}/similar`]: { data: [] },
        '/v1/candidate/applications': applications instanceof Error ? applications : { data: applications },
        '/v1/candidate/resumes': { data: [] },
    });
}

const inlineTeleport = { template: '<slot />' };

function mountJob(options) {
    return mountPage(JobShow, { ...options, stubs: { teleport: inlineTeleport } });
}

async function openApplication(wrapper) {
    await vi.waitFor(() => expect(wrapper.find('[data-test="open-application"]').exists()).toBe(true));
    const action = wrapper.get('[data-test="open-application"]');
    await vi.waitFor(() => expect(action.attributes('disabled')).toBeUndefined());
    await action.trigger('click');
    await vi.waitFor(() => expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(true));
    await vi.dynamicImportSettled();
    return wrapper.get('[data-test="apply-form"]');
}

async function chooseResume(wrapper, file = new File(['%PDF-1.4'], 'cv.pdf', { type: 'application/pdf' })) {
    const form = wrapper.find('[data-test="apply-form"]').exists()
        ? wrapper.get('[data-test="apply-form"]') : await openApplication(wrapper);
    await form.get('input[type="checkbox"]').setValue(true);
    const input = form.get('input[type="file"]');
    Object.defineProperty(input.element, 'files', { value: file ? [file] : [], configurable: true });
    await input.trigger('change');
    return file;
}

describe('JobShow (job details page)', () => {
    it('shows the recipient and requires confirmation before sending an optional application', async () => {
        serve({ job: makeJob({ form: { application: { resume_required: false, resume_upload_allowed: false } } }) });
        api.post.mockResolvedValue({ data: { application: { id: 8 } } });
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
        await openApplication(wrapper);
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Acme Corp');
        const consent = dialog.get('input[name="confirmation"]');
        const description = consent.attributes('aria-describedby').split(' ')[0];
        expect(dialog.get(`[id="${description}"]`).text()).toContain('Acme Corp');
        expect(dialog.find('input[type="file"]').exists()).toBe(false);
        await dialog.get('form').trigger('submit');
        expect(api.post).not.toHaveBeenCalled();
        const confirmation = wrapper.get('input[name="confirmation"]');
        confirmation.element.checked = true;
        await confirmation.trigger('change');
        await wrapper.get('[data-test="apply-form"]').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledTimes(1);
        const [, data, options] = api.post.mock.calls[0];
        expect(data.get('job_id')).toBe('42');
        expect(data.get('confirmation')).toBe('1');
        expect(options.headers['Idempotency-Key']).toBeTruthy();
        await vi.waitFor(() => expect(wrapper.find('[data-test="applied"] a').exists()).toBe(true));
        expect(wrapper.get('[data-test="applied"] a').attributes('href')).toBe('/candidate/applications');
    });

    it('lets a candidate manage saved resumes when a required upload is unavailable', async () => {
        serve({ job: makeJob({ form: { application: { resume_required: true, resume_upload_allowed: false } } }) });
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
        const form = await openApplication(wrapper);
        const confirmation = form.get('input[name="confirmation"]');
        confirmation.element.checked = true;
        await confirmation.trigger('change');
        await wrapper.get('[data-test="apply-form"]').trigger('submit');
        await flushPromises();

        expect(api.post).not.toHaveBeenCalled();
        expect(wrapper.get('.form-summary').text()).toContain('Choose a saved résumé.');
        expect(wrapper.find('.form-summary a').exists()).toBe(false);
        expect(wrapper.get('[data-test="apply-form"] a[href="/candidate/resumes"]').text()).toBe('Manage my résumés');
    });
    it('renders populated vacancy sections and the related vacancy list', async () => {
        const job = makeJob({ form: {
            responsibilities: ['Design platform services'],
            requirements: ['Commercial PHP experience'],
            preferred_qualifications: ['Localization experience'],
            education_level: 'bachelor',
            languages: [{ language: 'en', level: 'C1', required: true }],
            work_format: 'hybrid',
            conditions: { schedule: 'Monday to Friday', weekly_hours: 40 },
            location: { city_name: 'Vilnius', country: 'LT' },
            contact: { name: 'Recruiting', email: 'jobs@example.test', phone: '+37060000000' },
        } });
        respondByUrl(api.get, {
            [PATH]: { data: job },
            [`/v1/public/jobs/${SLUG}/similar`]: { data: [makeJob({ id: 45, title: 'Platform Engineer', slug: 'platform-engineer' })] },
            '/v1/public/references/education_levels': { data: [{ id: 1, code: 'bachelor', name: "Bachelor's degree" }] },
        });
        const { wrapper } = await mountJob({ path: PATH });
        await vi.dynamicImportSettled();
        for (const word of ['Design platform services', 'Commercial PHP experience', 'Localization experience',
            "Bachelor's degree", 'C1', 'Monday to Friday', 'Vilnius', 'Recruiting', 'Platform Engineer']) {
            expect(wrapper.text()).toContain(word);
        }
        expect(wrapper.find('a[href^="mailto:"]').text()).toBe('jobs@example.test');
        expect(wrapper.find('a[href="tel:+37060000000"]').exists()).toBe(true);
        expect(wrapper.find('[data-test="job-benefits"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="job-hiring-process"]').exists()).toBe(false);
        expect(wrapper.get('header').text()).toContain('Vilnius, Lithuania');
        expect(wrapper.get('#job-compensation').text()).toBe('Salary and compensation');
        expect(wrapper.get('#job-schedule').text()).toBe('Work schedule');
        expect(wrapper.get('#job-work-format').text()).toBe('Work format');
    });

    it('omits empty sections and headings on a vacancy with sparse data', async () => {
        serve({ job: makeJob({
            description: ' ', salary_range: null, skills: [], location: null, type: null,
            company: { id: 11, name: 'Acme Corp' },
            form: { responsibilities: [' '], salary: null, location: { address: ' ' }, conditions: { schedule: ' ' }, contact: null },
        }) });
        const { wrapper } = await mountJob({ path: PATH });
        for (const id of ['description', 'responsibilities', 'skills', 'conditions', 'compensation', 'schedule', 'work-format', 'location', 'contacts', 'company', 'similar']) {
            expect(wrapper.find(`#job-${id}`).exists(), id).toBe(false);
        }
        expect(wrapper.get('header').text()).toContain('Acme Corp');
    });

    it('shows additional workplaces in the detail and keeps the primary location in the header', async () => {
        serve({ job: makeJob({ form: {
            location: { country: 'LT', city_name: 'Vilnius', address: 'Vilniaus g. 21' },
            additional_locations: [
                { country: 'LT', region_id: 7, city_id: 23, city_name: 'Šiauliai' },
                { country: 'LV', region_id: null, city_id: 36, city_name: 'Rīga' },
            ],
        } }) });
        const { wrapper } = await mountJob({ path: PATH });
        expect(wrapper.get('header').text()).toContain('Vilnius, Lithuania');
        expect(wrapper.get('header').text()).not.toContain('Šiauliai');
        const location = wrapper.get('section[aria-labelledby="job-location"]');
        expect(location.findAll('li').map((item) => item.text())).toEqual(['Šiauliai, Lithuania', 'Rīga, Latvia']);
    });

    it('checks application status only for the vacancy being shown', async () => {
        serve();
        await mountJob({ path: PATH, user: seeker });

        expect(api.get).toHaveBeenCalledWith('/v1/candidate/applications', expect.objectContaining({ params: { job_id: 42 } }));
        expect(api.get).not.toHaveBeenCalledWith('/seeker/applications');
    });

    it('shows a retry when application status is unavailable and restores the correct action', async () => {
        serve({ applications: networkError() });
        const { wrapper } = await mountJob({ path: PATH, user: seeker });

        expect(wrapper.find('[data-test="open-application"]').exists()).toBe(true);
        const failure = wrapper.get('[data-test="application-lookup-error"]');
        expect(failure.text()).toContain('Failed to load your applications.');
        serve({ applications: [{ id: 8, status: 'pending' }] });
        await failure.get('button').trigger('click');
        await flushPromises();
        expect(wrapper.get('[data-test="applied"] a').attributes('href')).toBe('/candidate/applications');
    });

    it('does not open a deep-linked application while its status is unavailable', async () => {
        serve({ applications: networkError() });
        const { wrapper } = await mountJob({ path: PATH + '?action=apply', user: seeker, attachTo: document.body });
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
        const failure = wrapper.get('[data-test="application-lookup-error"]');
        expect(document.activeElement).toBe(failure.get('button').element);
        wrapper.unmount();
    });

    it('uses the public employer URL for an external application', async () => {
        serve({ job: makeJob({ form: { application: { method: 'external', external_url: 'https://acme.example/apply' } } }) });
        const { wrapper } = await mountJob({ path: PATH + '?action=apply' });
        const external = wrapper.get('[data-test="apply-panel"] a');
        expect(external.attributes('href')).toBe('https://acme.example/apply');
        expect(external.attributes('rel')).toContain('noopener');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('clears private application status when the signed-in seeker changes on the page', async () => {
        serve({ applications: [{ id: 8, status: 'interview' }] });
        const { wrapper, auth } = await mountJob({ path: PATH, user: seeker });
        expect(wrapper.get('[data-test="applied"]').text()).toContain('Interview');
        serve();
        auth.setUser({ ...seeker, id: 19 });
        await flushPromises();
        expect(wrapper.find('[data-test="applied"]').exists()).toBe(false);
        expect(wrapper.get('[data-test="open-application"]').text()).toContain('Apply');
    });

    it('regression: job details page shows the job and lets a seeker apply', async () => {
        const job = makeJob();
        serve({ job });
        api.post.mockResolvedValue({ data: { message: 'Application submitted successfully!', application: { id: 9, job_id: 42, status: 'pending' } } });
        const { wrapper } = await mountJob({ path: PATH, user: seeker });

        expect(api.get).toHaveBeenCalledWith(`/jobs/${SLUG}`, { signal: expect.any(AbortSignal) });
        const text = wrapper.text();
        for (const expected of ['Senior Laravel Developer', 'Acme Corp', 'Remote', 'Full-time', 'Engineering', '$100k - $120k', '2 hours ago', 'PHP', 'Laravel', 'We make anvils.']) {
            expect(text).toContain(expected);
        }
        expect(wrapper.find('time').attributes('datetime')).toBe(job.posted_at);
        const description = wrapper.find('[data-test="description"]');
        expect(description.element.textContent).toBe('Build things.\nShip them.\n\nRepeat.');
        expect(description.get('.whitespace-pre-wrap').element.textContent).toBe(description.element.textContent);
        expect(wrapper.find('a[href="https://acme.example"]').attributes('rel')).toContain('noopener');

        // apply
        const form = await openApplication(wrapper);
        expect(form.find('input[type="file"]').attributes('accept')).toBe('.pdf,.docx');
        const file = await chooseResume(wrapper);
        const letter = { type: 'doc', content: [{ type: 'paragraph', content: [
            { type: 'text', text: 'I love anvils.', marks: [{ type: 'bold' }] },
        ] }] };
        await vi.dynamicImportSettled();
        await wrapper.getComponent(FormRichTextEditor).vm.$emit('update:modelValue', letter);
        await form.trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledTimes(1);
        const [url, body] = api.post.mock.calls[0];
        expect(url).toBe('/v1/candidate/jobs/42/apply');
        expect(body).toBeInstanceOf(FormData);
        expect(body.get('resume_file')).toBe(file);
        expect(body.get('cover_letter')).toBe('I love anvils.');
        expect(JSON.parse(body.get('cover_letter_document'))).toEqual(letter);

        const applied = wrapper.find('[data-test="applied"]');
        expect(applied.text()).toContain('Application submitted successfully!');
        expect(applied.find('[data-test="status-badge"]').text()).toBe('Pending');
        expect(applied.find('a').attributes('href')).toBe('/candidate/applications');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('keeps previously loaded resume choices when opening the next page', async () => {
        respondByUrl(api.get, {
            [`/jobs/${SLUG}`]: { data: makeJob() },
            '/v1/candidate/applications': { data: [] },
            '/v1/candidate/resumes': (config) => ({
                data: config.params?.page === 2
                    ? [{ id: 2, title: 'Second document', versions: [{ id: 12, version: 1 }] }]
                    : [{ id: 1, title: 'First document', versions: [{ id: 11, version: 1 }] }],
                meta: { last_page: 2 },
            }),
        });

        const { wrapper } = await mountJob({ path: PATH, user: seeker });
        await openApplication(wrapper);
        const picker = wrapper.get('select[name="resume_version_id"]');
        await picker.setValue('11');
        await wrapper.findAll('[data-test="apply-form"] button').find(button => button.text() === 'Next').trigger('click');
        await flushPromises();

        expect(api.get).toHaveBeenCalledWith('/v1/candidate/resumes', expect.objectContaining({ params: { page: 2 } }));
        expect(picker.element.value).toBe('11');
        expect(wrapper.get('select[name="resume_version_id"]').findAll('option').map(option => option.attributes('value'))).toEqual(['', '11', '12']);
    });

    it('shows a loading state while the job loads', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountJob({ path: PATH, user: null });
        expect(wrapper.find('[data-test="loading"]').exists()).toBe(true);
        pending.resolve({ data: { data: makeJob() } });
        await flushPromises();
        expect(wrapper.find('[data-test="loading"]').exists()).toBe(false);
        expect(wrapper.find('h1').text()).toBe('Senior Laravel Developer');
    });

    it('regression: job details page shows a not-found state for an unknown slug', async () => {
        serve({ job: httpError(404, { message: 'Not found.' }) });
        const { wrapper } = await mountJob({ path: PATH, user: null });
        const box = wrapper.find('[data-test="not-found"]');
        expect(box.text()).toContain('Job not found');
        expect(box.find('a').attributes('href')).toBe('/jobs');
        expect(wrapper.find('[data-test="apply-panel"]').exists()).toBe(false);
    });

    it('shows other errors with a retry button', async () => {
        serve({ job: httpError(500, { message: 'Server Error' }) });
        const { wrapper } = await mountJob({ path: PATH, user: null });
        expect(wrapper.find('[data-test="error"]').text()).toContain('Server Error');

        serve();
        await wrapper.find('[data-test="error"] button').trigger('click');
        await flushPromises();
        expect(wrapper.find('[data-test="error"]').exists()).toBe(false);
        expect(wrapper.find('h1').text()).toBe('Senior Laravel Developer');
    });

    it('regression: guests see a log in to apply link that returns to the job', async () => {
        serve();
        const { wrapper } = await mountJob({ path: PATH, user: null });
        const guest = wrapper.find('[data-test="guest"]');
        const [login, register] = guest.findAll('a');
        expect(login.text()).toBe('Log in to apply');
        expect(new URL(login.attributes('href'), window.location.origin).searchParams.get('redirect')).toBe(PATH + '?action=apply');
        expect(new URL(register.attributes('href'), window.location.origin).searchParams.get('redirect')).toBe(PATH + '?action=apply');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
        // guests never ask for seeker applications
        expect(api.get).not.toHaveBeenCalledWith('/v1/candidate/applications', expect.anything());
    });

    it('shows the employer who owns the job links to candidate matches and applications', async () => {
        serve();
        const { wrapper } = await mountJob({ path: PATH, user: employer });
        const links = wrapper.find('[data-test="owner-links"]').findAll('a');
        expect(links.map((a) => a.attributes('href'))).toEqual(['/jobs/42/match', '/employer/candidates?company_id=11&job_id=42']);
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('tells other employers they cannot apply', async () => {
        serve();
        const { wrapper } = await mountJob({ path: PATH, user: { ...employer, company: { id: 99, name: 'Other' } } });
        expect(wrapper.find('[data-test="employer-note"]').text()).toBe('Employer accounts cannot apply for jobs.');
        expect(wrapper.find('[data-test="owner-links"]').exists()).toBe(false);
    });

    it('does not offer the form for a closed job', async () => {
        serve({ job: makeJob({ status: 'closed', skills: [], category: null, company: { id: 11, name: 'Acme Corp', logo: '/acme.png' } }) });
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
        expect(wrapper.find('[data-test="closed"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('Closed');
        expect(wrapper.find('#job-skills').exists()).toBe(false);
        expect(wrapper.find('[data-test="company"] .rich-text').exists()).toBe(false);
        expect(wrapper.find('img').attributes('src')).toBe('/acme.png');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('shows a seeker their existing application instead of the form', async () => {
        serve({ applications: [{ id: 2, job: { id: 42 }, status: 'reviewed' }] });
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
        const applied = wrapper.find('[data-test="applied"]');
        expect(applied.text()).toContain('You have applied for this job.');
        expect(applied.find('[data-test="status-badge"]').text()).toBe('Under review');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('still shows the form when the seeker applications cannot be loaded', async () => {
        serve({ applications: httpError(500) });
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
        expect(wrapper.get('[data-test="application-lookup-error"] [role="alert"]').text()).toContain('Failed to load your applications.');
        expect(wrapper.get('[data-test="open-application"]').attributes('disabled')).toBeUndefined();
    });

    it('asks for a resume before sending anything', async () => {
        serve();
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
        await chooseResume(wrapper, null);
        await wrapper.find('[data-test="apply-form"]').trigger('submit');
        expect(api.post).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Please choose your resume (PDF or DOCX).');
    });

    it('sends no cover letter when it is left empty', async () => {
        serve();
        api.post.mockResolvedValue({ data: { application: { id: 3 } } });
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
        await chooseResume(wrapper);
        await wrapper.find('[data-test="apply-form"]').trigger('submit');
        await flushPromises();
        expect(api.post.mock.calls[0][1].has('cover_letter')).toBe(false);
        expect(api.post.mock.calls[0][1].has('cover_letter_document')).toBe(false);
        // defaults when the server sends neither message nor status
        expect(wrapper.find('[data-test="applied"]').text()).toContain('Application submitted successfully!');
        expect(wrapper.find('[data-test="status-badge"]').text()).toBe('Pending');
    });

    it('regression: applying twice shows the 409 already-applied message', async () => {
        serve();
        api.post.mockRejectedValueOnce(httpError(409, { message: 'You have already applied for this job.' }));
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
        await chooseResume(wrapper);
        await wrapper.find('[data-test="apply-form"]').trigger('submit');
        await flushPromises();
        expect(wrapper.get('[data-test="already-applied"] p').text()).toBe('You have already applied for this job.');
        expect(wrapper.get('[data-test="already-applied"] a').attributes('href')).toBe('/candidate/applications');
        expect(wrapper.find('[data-test="apply-form"]').exists()).toBe(false);
    });

    it('shows 422 field errors under the fields and a closed-job 422 as a message', async () => {
        serve();
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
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
        const { wrapper } = await mountJob({ path: PATH, user: seeker });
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
            await vi.dynamicImportSettled();
            await flushPromises();
            const button = wrapper.get('[data-test="send-application"]');
            expect(button.attributes('disabled')).toBeDefined();
            expect(button.text()).toBe('Submitting...');
            pending.reject(error);
            await flushPromises();
            expect(wrapper.find('[data-test="apply-error"]').text()).toBe(message);
            expect(wrapper.get('[data-test="send-application"]').attributes('disabled')).toBeUndefined();
        }
        const keys = api.post.mock.calls.map(([, , options]) => options.headers['Idempotency-Key']);
        expect(new Set(keys).size).toBe(1);
    });

    it('regression: job page only links http(s) company websites', async () => {
        serve({ job: makeJob({ company: { id: 11, name: 'Acme Corp', website: 'javascript:alert(document.cookie)' } }) });
        const { wrapper } = await mountJob({ path: PATH, user: null });
        const link = wrapper.find('[data-test="company"] a');
        expect(link.exists()).toBe(false);

        serve({ job: makeJob({ company: { id: 11, name: 'Acme Corp', website: 'acme.example' } }) });
        const second = await mountJob({ path: PATH, user: null });
        expect(second.wrapper.find('[data-test="company"] a').attributes('href')).toBe('https://acme.example');

        serve({ job: makeJob({ company: { id: 11, name: 'Acme Corp', website: null } }) });
        const third = await mountJob({ path: PATH, user: null });
        expect(third.wrapper.find('[data-test="company"] a').exists()).toBe(false);
    });

    it('loads the new job when the slug changes and ignores routes without a slug', async () => {
        respondByUrl(api.get, {
            [`/jobs/${SLUG}`]: { data: makeJob() },
            '/jobs/other-job': { data: makeJob({ id: 43, slug: 'other-job', title: 'Other Job' }) },
        });
        const { wrapper, router } = await mountJob({ path: PATH, user: null });
        await router.push('/jobs/other-job');
        await flushPromises();
        expect(wrapper.find('h1').text()).toBe('Other Job');

        api.get.mockClear();
        await router.push('/about');
        await flushPromises();
        expect(api.get).not.toHaveBeenCalled();
    });
});
