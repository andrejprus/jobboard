import { defineStore } from 'pinia';
import api, { errorMessage } from '@/services/api';
import { cabinetOf, homePath } from '@/modules/audiences';

// Sanctum SPA cookie auth: GET /sanctum/csrf-cookie, then POST /api/login (or /api/register);
// the session cookie authenticates every later request. Nothing is kept in localStorage.
export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null,
        isAuthenticated: false,
        // true once /api/user has been asked (whether or not someone is logged in)
        loaded: false,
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
            this.user = user ?? null;
            this.isAuthenticated = !!user;
            this.loaded = true;
        },

        handleAuthError(error) {
            const status = error.response?.status;
            if (status === 422) {
                this.errors = error.response.data?.errors ?? {};
                if (!Object.keys(this.errors).length) {
                    this.generalError = errorMessage(error, 'Please check the form and try again.');
                }
            } else if (status === 419) {
                this.generalError = 'Your session expired. Please refresh the page and try again.';
            } else if (status === 403) {
                // a blocked account: the server says so in its message
                this.generalError = errorMessage(error, 'This account is suspended.');
            } else {
                this.generalError = errorMessage(error, `Something went wrong (HTTP ${status}). Please try again.`);
            }
        },

        async register(data) {
            this.clearErrors();
            try {
                await api.get('/sanctum/csrf-cookie', { baseURL: '' });
                const response = await api.post('/register', data);
                this.setUser(response.data.user);
            } catch (error) {
                this.handleAuthError(error);
                throw error;
            }
        },

        async login(credentials) {
            this.clearErrors();
            try {
                await api.get('/sanctum/csrf-cookie', { baseURL: '' });
                const response = await api.post('/login', credentials);
                this.setUser(response.data.user);
            } catch (error) {
                this.handleAuthError(error);
                throw error;
            }
        },

        async logout() {
            try {
                await api.post('/logout');
            } catch (error) {
                console.error('Logout failed', error);
            } finally {
                // The user asked to leave: forget them locally even if the server call failed.
                this.setUser(null);
            }
        },

        async fetchUser() {
            try {
                const response = await api.get('/user');
                this.setUser(response.data);
            } catch (error) {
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
