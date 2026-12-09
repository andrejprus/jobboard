import { defineStore } from 'pinia';
import api, { errorMessage } from '@/services/api';

export const useJobStore = defineStore('job', {
    state: () => ({
        jobs: [],
        job: null,
        loading: false,
        error: null,
        // HTTP status of the last failed request (404 for a missing job), null otherwise
        errorStatus: null,
        pagination: {
            currentPage: 1,
            lastPage: 1,
            total: 0,
        }
    }),

    actions: {
        async fetchJobs(filters = {}) {
            this.loading = true;
            this.error = null;
            this.errorStatus = null;
            try {
                const params = {
                    page: this.pagination.currentPage,
                    ...filters
                };
                const response = await api.get('/jobs', { params });
                this.jobs = response.data.data;
                this.pagination.currentPage = response.data.meta.current_page;
                this.pagination.lastPage = response.data.meta.last_page;
                this.pagination.total = response.data.meta.total;
            } catch (err) {
                this.error = errorMessage(err, 'Failed to fetch jobs');
                this.errorStatus = err.response?.status ?? null;
                console.error('Error fetching jobs:', err);
            } finally {
                this.loading = false;
            }
        },

        async fetchJob(slug) {
            this.loading = true;
            this.error = null;
            this.errorStatus = null;
            // never show the previous job while the next one loads
            this.job = null;
            try {
                const response = await api.get(`/jobs/${encodeURIComponent(slug)}`);
                this.job = response.data.data;
            } catch (err) {
                this.errorStatus = err.response?.status ?? null;
                this.error = errorMessage(err, 'Failed to fetch job details');
            } finally {
                this.loading = false;
            }
            return this.job;
        },

        async createJob(jobData) {
            this.loading = true;
            this.error = null;
            this.errorStatus = null;
            try {
                const response = await api.post('/jobs', jobData);
                return response.data.data;
            } catch (err) {
                this.error = errorMessage(err, 'Failed to create job');
                this.errorStatus = err.response?.status ?? null;
                throw err; // the form shows the 422 field errors
            } finally {
                this.loading = false;
            }
        }
    }
});
