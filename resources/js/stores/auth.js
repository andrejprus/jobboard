import { defineStore } from 'pinia';
import { setApiSession } from '@/api/client';
import { sessionApi } from '@/modules/identity/api/session';
import { errorMessage } from '@/localization/apiErrors';
import { cabinetOf, homePath } from '@/modules/audiences';
import { useLanguageStore } from '@/stores/language';
import { validationErrors } from '@/components/forms/validationErrors';
import { useFlashStore } from './flash';

export const logoutMarker = 'jobboard-logout-pending';

function hasPendingLogout() {
    try { return localStorage.getItem(logoutMarker) === '1'; }
    catch { return false; }
}

// Browser authentication uses the versioned auth routes and Sanctum cookies.
export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null,
        navigationCompanyId: null,
        isAuthenticated: false,
        // true once /api/user has been asked (whether or not someone is logged in)
        loaded: false,
        logoutPending: hasPendingLogout(),
        signingOut: false,
        verificationFailed: false,
        // 422 validation errors keyed by field
        errors: {},
        // any other failure (419 expired session, 500, network) as one message
        generalError: '',
    }),

    getters: {
        // 'admin' | 'employer' | 'candidate' | null (GET /api/user sends `cabinet`; the stored `role` stands in until it does)
        cabinet: (state) => cabinetOf(state.user),
        isAdmin() { return this.cabinet === 'admin'; },
        isEmployer() { return this.cabinet === 'employer'; },
        // the stored role value stays 'seeker'; the audience is called 'candidate'
        isSeeker() { return this.cabinet === 'candidate'; },
        // where the signed-in user's own cabinet starts ('/jobs' when there is none)
        homePath() { return homePath(this.cabinet); },
        abilities: (state) => (Array.isArray(state.user?.abilities) ? state.user.abilities : []),
        // can('admin.users'): the server's list of abilities decides, the UI only mirrors it
        can() {
            const abilities = this.abilities;
            return (ability) => abilities.includes(ability);
        },
    },

    actions: {
        clearErrors() {
            this.errors = {};
            this.generalError = '';
        },

        setUser(user) {
            if (user?.id !== this.user?.id || cabinetOf(user) !== this.cabinet) this.navigationCompanyId = null;
            if (user?.id !== this.user?.id || user?.email_verified_at) this.verificationFailed = false;
            setApiSession(user?.id ?? null);
            this.user = user ?? null;
            this.isAuthenticated = !!user;
            this.loaded = true;
        },

        updateLogoutPending(pending, persist = true) {
            this.logoutPending = pending;
            if (!persist) return;
            try {
                if (pending) localStorage.setItem(logoutMarker, '1');
                else localStorage.removeItem(logoutMarker);
            } catch { /* The account can still be cleared in this tab. */ }
        },

        clearLocalSession() {
            setApiSession(null, true);
            this.setUser(null);
            this.navigationCompanyId = null;
            this.clearErrors();
            useFlashStore().clear();
        },

        handleAuthError(error) {
            const { text } = useLanguageStore();
            const status = error.response?.status;
            if (status === 422) {
                this.errors = validationErrors(error);
                if (!Object.keys(this.errors).length) {
                    this.generalError = errorMessage(error, text('auth.failure.validation'));
                }
            } else if (status === 419) {
                this.generalError = text('auth.failure.expired');
            } else if (status === 429) {
                this.generalError = text('auth.failure.rateLimited');
            } else if (status === 403) {
                // a blocked account: the server says so in its message
                this.generalError = errorMessage(error, text('auth.failure.suspended'));
            } else {
                this.generalError = errorMessage(error, status ? text('auth.failure.http', undefined, { status }) : undefined);
            }
        },

        async accountPost(path, data) {
            this.clearErrors();
            try {
                const response = await sessionApi.submit(path, data);
                return response.data;
            } catch (error) {
                this.handleAuthError(error);
                throw error;
            }
        },

        async register(audience, data) {
            const response = await this.accountPost(`register/${audience}`, data);
            this.updateLogoutPending(false);
            this.setUser(response.user);
            this.verificationFailed = response.verification_failed === true;
        },

        async login(credentials) {
            const response = await this.accountPost('login', credentials);
            this.updateLogoutPending(false);
            this.setUser(response.user);
        },

        async logout() {
            if (this.signingOut) return;
            this.signingOut = true;
            this.updateLogoutPending(true);
            this.clearLocalSession();
            try {
                // Keep the marker until the user can explicitly finish signing out online.
                if (navigator.onLine === false) return;
                await sessionApi.signOut();
                this.updateLogoutPending(false);
            } catch (error) {
                if (error.response?.status === 401) this.updateLogoutPending(false);
            } finally {
                this.signingOut = false;
            }
        },

        async fetchUser() {
            if (this.logoutPending) return null;
            try {
                const response = await sessionApi.current();
                if (!this.logoutPending) this.setUser(response.data);
            } catch (error) {
                if (error.kind === 'cancelled' || this.logoutPending) return this.user;
                // 401 simply means "not logged in"; 403 is an account that was blocked since it signed in
                const status = error.response?.status;
                if (status !== 401 && status !== 403) console.error('Fetch user failed:', error);
                this.setUser(null);
            }
            return this.user;
        },

        // Ask the server who is logged in, once per page load (the router guard calls this).
        async ensureUser() {
            if (!this.loaded) await this.fetchUser();
            return this.user;
        },
    },
});
