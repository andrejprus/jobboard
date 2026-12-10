import { reactive } from 'vue';
import { publicJobs } from '../api/publicJobs';
import { errorMessage } from '@/localization/apiErrors';
import { readFailure } from '@/api/errors';
import { useLanguageStore } from '@/stores/language';

export function useJobResults() {
    return reactive({
        job: null,
        readRequest: 0,
        loading: false,
        error: null,
        // HTTP status of the last failed request (404 for a missing job), null otherwise
        errorStatus: null,
        errorState: 'error',
        async fetchJob(slug, { signal } = {}) {
            const request = ++this.readRequest;
            const active = () => this.readRequest === request && !signal?.aborted;
            this.loading = true;
            this.error = null;
            this.errorStatus = null;
            this.errorState = 'error';
            // never show the previous job while the next one loads
            this.job = null;
            try {
                const response = signal ? await publicJobs.detail(slug, { signal }) : await publicJobs.detail(slug);
                if (!active()) return null;
                this.job = response.data.data;
            } catch (err) {
                if (!active()) return null;
                this.errorStatus = err.response?.status ?? null;
                this.errorState = readFailure(err).state;
                this.error = errorMessage(err, useLanguageStore().text('jobs.store.detailsFailed'));
            } finally {
                if (this.readRequest === request) this.loading = false;
            }
            return this.job;
        }
    });
}
