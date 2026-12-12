import { reactive } from 'vue';
import { publicJobs } from '../api/publicJobs';
import { errorMessage } from '@/localization/apiErrors';
import { readFailure } from '@/api/errors';
import { useLanguageStore } from '@/stores/language';

export function useJobResults() {
    return reactive({
        job: null,
        readRequest: 0,
        labelsRequest: 0,
        loading: false,
        error: null,
        // HTTP status of the last failed request (404 for a missing job), null otherwise
        errorStatus: null,
        errorState: 'error',
        async refreshLabels(slug, signal) {
            const original = this.job;
            if (!original || signal?.aborted) return;
            const request = ++this.labelsRequest;
            const current = () => !signal?.aborted && request === this.labelsRequest && this.job === original;
            try {
                const response = await publicJobs.detail(slug, { signal, fresh: true });
                if (!current() || response.data.data.id !== original.id) return;
                // Keep the mounted application dialog and its draft intact during a locale change.
                for (const key of Object.keys(original)) if (!(key in response.data.data)) delete original[key];
                Object.assign(original, response.data.data);
            } catch (err) {
                if (!current() || ![401, 403, 404, 410].includes(err.response?.status)) return;
                this.job = null;
                this.errorStatus = err.response.status;
                this.errorState = readFailure(err).state;
                this.error = errorMessage(err, useLanguageStore().text('jobs.store.detailsFailed'));
            }
        },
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
