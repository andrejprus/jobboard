import { defineStore } from 'pinia';
import api, { errorMessage } from '@/services/api';

export const useJobStore = defineStore('job', {
    state: () => ({
        jobs: [],
        job: null,
        readRequest: 0,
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
            const request = ++this.readRequest;
            this.loading = true;
            this.error = null;
            this.errorStatus = null;
            try {
                const params = {
                    page: this.pagination.currentPage,
                    ...filters
                };
                const response = await api.get('/jobs', { params });
                if (this.readRequest !== request) return;
                this.jobs = response.data.data;
                this.pagination.currentPage = response.data.meta.current_page;
                this.pagination.lastPage = response.data.meta.last_page;
                this.pagination.total = response.data.meta.total;
            } catch (err) {
                if (this.readRequest !== request) return;
                this.error = errorMessage(err, 'Failed to fetch jobs');
                this.errorStatus = err.response?.status ?? null;
                console.error('Error fetching jobs:', err);
            } finally {
                if (this.readRequest === request) this.loading = false;
            }
        },

        async fetchJob(slug, { signal } = {}) {
            const request = ++this.readRequest;
            const active = () => this.readRequest === request && !signal?.aborted;
            this.loading = true;
            this.error = null;
            this.errorStatus = null;
            // never show the previous job while the next one loads
            this.job = null;
            try {
                const url = `/jobs/${encodeURIComponent(slug)}`;
                const response = signal ? await api.get(url, { signal }) : await api.get(url);
                if (!active()) return null;
                this.job = response.data.data;
            } catch (err) {
                if (!active()) return null;
                this.errorStatus = err.response?.status ?? null;
                this.error = errorMessage(err, 'Failed to fetch job details');
            } finally {
                if (this.readRequest === request) this.loading = false;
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
