import { defineStore } from 'pinia';
import api, { errorMessage } from '@/services/api';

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
        isEmployer: (state) => state.user?.role === 'employer',
        isSeeker: (state) => state.user?.role === 'seeker',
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
                // 401 simply means "not logged in"
                if (error.response?.status !== 401) console.error('Fetch user failed:', error);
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
