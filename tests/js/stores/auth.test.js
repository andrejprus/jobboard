import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useAuthStore } from '@/stores/auth';
import api from '@/services/api';
import { httpError, networkError, seeker, employer } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('auth store', () => {
    let auth;

    beforeEach(() => {
        setActivePinia(createPinia());
        auth = useAuthStore();
    });

    it('starts logged out with no errors', () => {
        expect(auth.user).toBeNull();
        expect(auth.isAuthenticated).toBe(false);
        expect(auth.loaded).toBe(false);
        expect(auth.errors).toEqual({});
        expect(auth.generalError).toBe('');
        expect(auth.isEmployer).toBe(false);
        expect(auth.isSeeker).toBe(false);
    });

    it('role getters follow the user', () => {
        auth.setUser({ ...employer });
        expect(auth.isEmployer).toBe(true);
        expect(auth.isSeeker).toBe(false);
        auth.setUser({ ...seeker });
        expect(auth.isSeeker).toBe(true);
        expect(auth.isEmployer).toBe(false);
    });

    describe('login', () => {
        it('gets the CSRF cookie, posts the credentials and stores the returned user', async () => {
            api.get.mockResolvedValue({ data: {} });
            api.post.mockResolvedValue({ data: { user: { ...seeker }, token: 'not-used' } });

            await auth.login({ email: 'sam@example.com', password: 'secret' });

            expect(api.get).toHaveBeenCalledWith('/sanctum/csrf-cookie', { baseURL: '' });
            expect(api.post).toHaveBeenCalledWith('/login', { email: 'sam@example.com', password: 'secret' });
            expect(api.get.mock.invocationCallOrder[0]).toBeLessThan(api.post.mock.invocationCallOrder[0]);
            expect(auth.user).toEqual(seeker);
            expect(auth.isAuthenticated).toBe(true);
            expect(auth.loaded).toBe(true);
            // cookie auth: the token in the response is never kept anywhere
            expect(localStorage.length).toBe(0);
        });

        it('stores 422 field errors and rethrows', async () => {
            api.get.mockResolvedValue({ data: {} });
            const error = httpError(422, { message: 'Invalid.', errors: { email: ['The provided credentials do not match our records.'] } });
            api.post.mockRejectedValue(error);

            await expect(auth.login({})).rejects.toBe(error);
            expect(auth.errors).toEqual({ email: ['The provided credentials do not match our records.'] });
            expect(auth.generalError).toBe('');
            expect(auth.isAuthenticated).toBe(false);
        });

        it('uses the 422 message when no field errors came with it', async () => {
            api.get.mockResolvedValue({ data: {} });
            api.post.mockRejectedValue(httpError(422, { message: 'Too many attempts.' }));
            await expect(auth.login({})).rejects.toThrow();
            expect(auth.errors).toEqual({});
            expect(auth.generalError).toBe('Too many attempts.');

            api.post.mockRejectedValue(httpError(422, {}));
            await expect(auth.login({})).rejects.toThrow();
            expect(auth.generalError).toBe('Please check the form and try again.');
        });

        it('regression: login clears old errors and shows a general error for non-validation failures', async () => {
            auth.errors = { email: ['old error'] };
            auth.generalError = 'old general error';
            api.get.mockResolvedValue({ data: {} });
            let errorsAtRequestTime;
            api.post.mockImplementation(async () => {
                errorsAtRequestTime = { errors: auth.errors, generalError: auth.generalError };
                throw httpError(419, { message: 'CSRF token mismatch.' });
            });

            await expect(auth.login({})).rejects.toThrow();

            expect(errorsAtRequestTime).toEqual({ errors: {}, generalError: '' });
            expect(auth.errors).toEqual({});
            expect(auth.generalError).toBe('Your session expired. Please refresh the page and try again.');
        });

        it('reports server errors and network failures as a general error', async () => {
            api.get.mockResolvedValue({ data: {} });
            api.post.mockRejectedValue(httpError(500, {}));
            await expect(auth.login({})).rejects.toThrow();
            expect(auth.generalError).toBe('Something went wrong (HTTP 500). Please try again.');

            api.post.mockRejectedValue(httpError(503, { message: 'Down for maintenance.' }));
            await expect(auth.login({})).rejects.toThrow();
            expect(auth.generalError).toBe('Down for maintenance.');

            api.get.mockRejectedValue(networkError());
            await expect(auth.login({})).rejects.toThrow('Network Error');
            expect(auth.generalError).toBe('Could not reach the server. Check your connection and try again.');
        });
    });

    describe('register', () => {
        it('gets the CSRF cookie, posts the form and stores the new user', async () => {
            api.get.mockResolvedValue({ data: {} });
            api.post.mockResolvedValue({ data: { user: { ...employer }, token: 'x' } });
            const form = { name: 'Erin', email: 'erin@example.com', password: 'password', password_confirmation: 'password', role: 'employer' };

            await auth.register(form);

            expect(api.get).toHaveBeenCalledWith('/sanctum/csrf-cookie', { baseURL: '' });
            expect(api.post).toHaveBeenCalledWith('/register', form);
            expect(auth.user).toEqual(employer);
            expect(auth.isAuthenticated).toBe(true);
        });

        it('regression: register clears old errors and surfaces 422 and 500 failures', async () => {
            auth.generalError = 'stale';
            auth.errors = { name: ['stale'] };
            api.get.mockResolvedValue({ data: {} });
            api.post.mockRejectedValueOnce(httpError(422, { errors: { email: ['The email has already been taken.'] } }));

            await expect(auth.register({})).rejects.toThrow();
            expect(auth.errors).toEqual({ email: ['The email has already been taken.'] });
            expect(auth.generalError).toBe('');

            api.post.mockRejectedValueOnce(httpError(500, { message: 'Server Error' }));
            await expect(auth.register({})).rejects.toThrow();
            expect(auth.errors).toEqual({});
            expect(auth.generalError).toBe('Server Error');
        });
    });

    describe('logout', () => {
        it('posts /logout and forgets the user', async () => {
            auth.setUser({ ...seeker });
            api.post.mockResolvedValue({ data: { message: 'Logged out successfully' } });

            await auth.logout();

            expect(api.post).toHaveBeenCalledWith('/logout');
            expect(auth.user).toBeNull();
            expect(auth.isAuthenticated).toBe(false);
        });

        it('regression: logout clears the user even when the request fails', async () => {
            const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
            auth.setUser({ ...seeker });
            api.post.mockRejectedValue(httpError(419));

            await expect(auth.logout()).resolves.toBeUndefined();

            expect(auth.user).toBeNull();
            expect(auth.isAuthenticated).toBe(false);
            expect(consoleError).toHaveBeenCalledWith('Logout failed', expect.any(Error));
        });
    });

    describe('fetchUser / ensureUser', () => {
        it('loads the session user from /api/user', async () => {
            api.get.mockResolvedValue({ data: { ...seeker, skills: [{ id: 1, name: 'PHP' }] } });

            const user = await auth.fetchUser();

            expect(api.get).toHaveBeenCalledWith('/user');
            expect(user.skills).toEqual([{ id: 1, name: 'PHP' }]);
            expect(auth.isAuthenticated).toBe(true);
            expect(auth.loaded).toBe(true);
        });

        it('treats 401 as logged out without logging an error', async () => {
            const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
            auth.setUser({ ...seeker });
            api.get.mockRejectedValue(httpError(401, { message: 'Unauthenticated.' }));

            expect(await auth.fetchUser()).toBeNull();
            expect(auth.isAuthenticated).toBe(false);
            expect(auth.loaded).toBe(true);
            expect(consoleError).not.toHaveBeenCalled();
        });

        it('logs unexpected failures and treats them as logged out', async () => {
            const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
            api.get.mockRejectedValue(httpError(500));

            expect(await auth.fetchUser()).toBeNull();
            expect(consoleError).toHaveBeenCalledWith('Fetch user failed:', expect.any(Error));
        });

        it('asks the server only once per page load', async () => {
            api.get.mockResolvedValue({ data: { ...employer } });

            expect(await auth.ensureUser()).toEqual(employer);
            expect(await auth.ensureUser()).toEqual(employer);
            expect(api.get).toHaveBeenCalledTimes(1);
        });

        it('clearErrors resets both kinds of error', () => {
            auth.errors = { email: ['x'] };
            auth.generalError = 'y';
            auth.clearErrors();
            expect(auth.errors).toEqual({});
            expect(auth.generalError).toBe('');
        });
    });
});
