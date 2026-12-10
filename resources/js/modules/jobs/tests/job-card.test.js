import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import JobCard from '@/components/jobs/JobCard.vue';
import JobList from '@/components/jobs/JobList.vue';
import lt from '@/localization/locales/lt.json';
import { jobWorkLabels } from '@/modules/jobs/utils/jobPresentation';
import { makeJob, mountPage, respondByUrl, seeker } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('job listing cards', () => {
    it('translates legacy work formats and keeps independent employment types', () => {
        const translate = (key) => lt[key];
        expect(jobWorkLabels(' Remote ', null, translate)).toEqual(['Nuotolinis darbas']);
        expect(jobWorkLabels('Remote', 'hybrid', translate)).toEqual(['Hibridinis darbas']);
        expect(jobWorkLabels('Contract', 'onsite', translate)).toEqual(['Contract', 'Darbas vietoje']);
        expect(jobWorkLabels('Contract', null, translate)).toEqual(['Contract']);
    });

    it('shows verified employment terms and a clearly labelled existing application', async () => {
        const job = makeJob({
            company: { name: 'Acme', verified: true },
            card: {
                is_new: true, work_format: 'hybrid', summary: 'Build accessible products.',
                experience: { code: 'senior', label: 'Senior' },
                primary_skills: [{ id: 1, name: 'Laravel' }],
                salary: { min: '2500.01', max: null, currency: 'EUR', period: 'monthly', basis: 'gross' },
            },
        });
        const { wrapper } = await mountPage(JobCard, {
            props: { job, application: { id: 43, status: 'interview' }, showApply: true },
        });
        for (const text of ['Verified', 'Hybrid', 'Senior', 'Laravel', 'Build accessible products.', 'New', 'Interview', 'View application']) {
            expect(wrapper.text()).toContain(text);
        }
        const salary = wrapper.get('[data-test="job-salary"]').text();
        for (const text of ['2,500.01', 'EUR', 'Monthly', 'Gross']) expect(salary).toContain(text);
        expect(wrapper.get('[data-test="job-apply"]').attributes('href')).toBe('/jobs/senior-laravel-developer?action=apply');
    });

    it('loads personal states in one batch and updates favorites with the real response', async () => {
        const jobs = [makeJob(), makeJob({ id: 55, title: 'Second position', slug: 'second-position' })];
        respondByUrl(api.get, {
            '/v1/candidate/jobs/card-states': { data: [
                { id: 42, is_favorite: false, application: null }, { id: 55, is_favorite: true, application: { id: 71, status: 'reviewed' } },
            ] },
        });
        api.put.mockResolvedValue({ data: { data: { is_favorite: true } } });
        const { wrapper } = await mountPage(JobList, { props: { jobs }, user: { ...seeker, abilities: ['applications.own'] } });
        const [first, second] = wrapper.findAll('article');

        await vi.waitFor(() => expect(second.text()).toContain('Under review'));
        expect(api.get).toHaveBeenCalledTimes(1);
        expect(api.get).toHaveBeenCalledWith('/v1/candidate/jobs/card-states', expect.objectContaining({ params: { job_ids: [42, 55] } }));
        await first.get('[data-test="job-favorite"]').trigger('click');
        await vi.waitFor(() => expect(first.get('[data-test="job-favorite"]').attributes('aria-pressed')).toBe('true'));
        expect(api.put.mock.calls[0][0]).toBe('/v1/candidate/favorites/42');
    });

    it('shows a negotiable salary without inventing a numeric amount', async () => {
        const job = makeJob({ salary_range: null, card: { salary: null, salary_negotiable: true } });
        const { wrapper } = await mountPage(JobCard, { props: { job } });
        expect(wrapper.get('[data-test="job-salary"]').text()).toBe('Negotiable salary');
        await wrapper.setProps({ job: { ...job, card: { salary: null, salary_negotiable: false } } });
        expect(wrapper.find('[data-test="job-salary"]').exists()).toBe(false);
    });
});
