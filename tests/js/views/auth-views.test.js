import { describe, it, expect, vi } from 'vitest';
import LoginView from '@/views/Auth/LoginView.vue';
import RegisterView from '@/views/Auth/RegisterView.vue';
import api from '@/services/api';
import { mountPage, httpError, deferred, seeker, employer, flushPromises } from '../helpers';

vi.mock('@/services/api', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('LoginView', () => {
    it('logs in and goes to the job list', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...seeker } } });
        const { wrapper, router, auth } = await mountPage(LoginView, { path: '/login', user: null });

        await wrapper.find('#email').setValue('sam@example.com');
        await wrapper.find('#password').setValue('password');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/login', { email: 'sam@example.com', password: 'password' });
        expect(auth.user.name).toBe('Sam Seeker');
        expect(router.currentRoute.value.fullPath).toBe('/jobs');
    });

    it('regression: a guest returns to the page that required the login', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...employer } } });
        const { wrapper, router } = await mountPage(LoginView, { path: '/login?redirect=/employer/dashboard', user: null });

        // the register link keeps the redirect too
        expect(wrapper.find('a[href^="/register"]').attributes('href')).toBe('/register?redirect=/employer/dashboard');

        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(router.currentRoute.value.fullPath).toBe('/employer/dashboard');
    });

    it('ignores a redirect to another site', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...seeker } } });
        const { wrapper, router } = await mountPage(LoginView, { path: '/login?redirect=//evil.example', user: null });
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(router.currentRoute.value.fullPath).toBe('/jobs');
    });

    it('regression: login view shows field errors, then a general error for a 419, never both', async () => {
        api.get.mockResolvedValue({ data: {} });
        const { wrapper, router, auth } = await mountPage(LoginView, { path: '/login', user: null });

        api.post.mockRejectedValueOnce(httpError(422, { errors: { email: ['The provided credentials do not match our records.'] } }));
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="field-errors"]').text()).toBe('The provided credentials do not match our records.');
        expect(wrapper.find('[data-test="general-error"]').exists()).toBe(false);

        api.post.mockRejectedValueOnce(httpError(419, { message: 'CSRF token mismatch.' }));
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="field-errors"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="general-error"]').text()).toBe('Your session expired. Please refresh the page and try again.');

        expect(auth.isAuthenticated).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/login');
    });

    it('disables the button while signing in', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(LoginView, { path: '/login', user: null });
        await wrapper.find('form').trigger('submit');
        expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeDefined();
        pending.reject(httpError(500));
        await flushPromises();
        expect(wrapper.find('button[type="submit"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.find('[data-test="general-error"]').text()).toBe('Something went wrong (HTTP 500). Please try again.');
    });

    it('starts without errors left over from another auth page', async () => {
        const { wrapper, auth } = await mountPage(LoginView, {
            path: '/login',
            user: null,
            before: (store) => {
                store.errors = { name: ['The name field is required.'] };
                store.generalError = 'left over from register';
            },
        });
        expect(auth.errors).toEqual({});
        expect(auth.generalError).toBe('');
        expect(wrapper.find('[data-test="field-errors"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="general-error"]').exists()).toBe(false);
    });
});

describe('RegisterView', () => {
    it('registers with the chosen role and goes to the job list', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...seeker } } });
        const { wrapper, router } = await mountPage(RegisterView, { path: '/register', user: null });

        await wrapper.find('#name').setValue('Sam Seeker');
        await wrapper.find('#email').setValue('sam@example.com');
        await wrapper.find('#password').setValue('password123');
        await wrapper.find('#password_confirmation').setValue('password123');
        await wrapper.find('#role').setValue('seeker');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/register', {
            name: 'Sam Seeker',
            email: 'sam@example.com',
            password: 'password123',
            password_confirmation: 'password123',
            role: 'seeker',
        });
        expect(router.currentRoute.value.fullPath).toBe('/jobs');
    });

    it('returns to the redirect target and keeps it on the sign-in link', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...seeker } } });
        const { wrapper, router } = await mountPage(RegisterView, { path: '/register?redirect=/jobs/some-job', user: null });
        expect(wrapper.find('a[href^="/login"]').attributes('href')).toBe('/login?redirect=/jobs/some-job');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(router.currentRoute.value.fullPath).toBe('/jobs/some-job');
    });

    it('regression: register view shows validation errors and server failures', async () => {
        api.get.mockResolvedValue({ data: {} });
        const { wrapper, router } = await mountPage(RegisterView, { path: '/register', user: null });

        api.post.mockRejectedValueOnce(httpError(422, { errors: { email: ['The email has already been taken.'], password: ['The password field must be at least 8 characters.'] } }));
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.findAll('[data-test="field-errors"] li').map((li) => li.text())).toEqual([
            'The email has already been taken.',
            'The password field must be at least 8 characters.',
        ]);

        api.post.mockRejectedValueOnce(httpError(500, {}));
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('[data-test="field-errors"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="general-error"]').text()).toBe('Something went wrong (HTTP 500). Please try again.');
        expect(router.currentRoute.value.fullPath).toBe('/register');
    });

    it('starts without errors left over from the login page', async () => {
        const { wrapper } = await mountPage(RegisterView, {
            path: '/register',
            user: null,
            before: (store) => { store.errors = { email: ['The provided credentials do not match our records.'] }; },
        });
        expect(wrapper.find('[data-test="field-errors"]').exists()).toBe(false);
    });
});
