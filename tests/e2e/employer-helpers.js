import { expect } from '@playwright/test';
import { sessionHeaders } from './helpers';

export const jobFormPath = '/api/v1/employer/job-form';

export function responseFor(page, method, pathname) {
    return page.waitForResponse((response) =>
        response.request().method() === method && new URL(response.url()).pathname === pathname);
}

export async function jsonFrom(response, status = 200) {
    expect(response.status(), await response.text()).toBe(status);
    return response.json();
}

export async function anonymousJob(anonymous, title) {
    const response = await anonymous.get('/api/v1/public/jobs', { params: { search: title } });
    const { data } = await jsonFrom(response);
    return data.find((job) => job.title === title);
}

export function audienceGet(page, path) {
    return page.request.get(path, { headers: sessionHeaders(page) });
}

export async function publishFixtureVacancy(page, title, formOverrides = {}) {
    const { data: options } = await jsonFrom(await audienceGet(page, jobFormPath + '/options'));
    const { categories, employment_types: employmentTypes } = options.references;
    const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const headers = { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) };
    const draft = await page.request.post(jobFormPath + '/drafts', {
        headers,
        data: {
            client_key: crypto.randomUUID(),
            form: {
                title, category_id: categories[0].id, job_type_id: employmentTypes[0].id,
                language: 'en', work_format: 'remote', career_level: 'senior', openings: 1, priority: 'normal',
                description: {
                    type: 'doc',
                    content: [{ type: 'paragraph', content: [{
                        type: 'text',
                        text: 'Maintain the generated recruitment workspace and improve the reliability of its developer tools.',
                    }] }],
                },
                application: { method: 'internal', resume_required: false, cover_letter_required: false },
                ...formOverrides,
            },
        },
    });
    const { data: saved } = await jsonFrom(draft, 201);
    const published = await page.request.post(`${jobFormPath}/drafts/${saved.id}/publish`, {
        headers,
        data: { revision: saved.revision },
    });
    const { data: result } = await jsonFrom(published);
    expect(result.published_job).toBeTruthy();
    return result.published_job;
}
