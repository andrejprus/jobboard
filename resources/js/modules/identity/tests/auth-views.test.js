import { afterEach, beforeEach, describe, it, expect, vi } from 'vitest';
import LoginView from '@/modules/identity/pages/LoginView.vue';
import RegisterView from '@/modules/identity/pages/RegisterView.vue';
import ForgotPasswordView from '@/modules/identity/pages/ForgotPasswordView.vue';
import ResetPasswordView from '@/modules/identity/pages/ResetPasswordView.vue';
import VerifyEmailView from '@/modules/identity/pages/VerifyEmailView.vue';
import SessionsView from '@/modules/identity/pages/SessionsView.vue';
import FormLanguageSelect from '@/components/forms/FormLanguageSelect.vue';
import api from '@/api/client';
import { useLanguageStore } from '@/stores/language';
import { mountPage, httpError, deferred, seeker, employer, flushPromises } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

describe('reference language selection', () => {
    it('relabels catalog codes after a locale switch and retains a saved language outside the active list', async () => {
        api.get.mockImplementation(async (path, { params }) => ({
            data: { data: [{ id: 1, code: 'en', name: params.locale === 'lt' ? 'Anglų' : 'English' }] },
        }));
        const { wrapper, pinia } = await mountPage(FormLanguageSelect, { props: { modelValue: 'es-419' } });

        expect(wrapper.find('option[value="en"]').text()).toBe('English');
        expect(wrapper.get('select').element.value).toBe('es-419');
        expect(wrapper.get('option[value="es-419"]').element.disabled).toBe(true);

        useLanguageStore(pinia).current = 'lt';
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/v1/public/references/languages', expect.objectContaining({
            params: expect.objectContaining({ locale: 'lt' }),
        }));
        expect(wrapper.get('option[value="en"]').text()).toBe('Anglų');
        expect(wrapper.get('select').element.value).toBe('es-419');
        wrapper.unmount();
    });
});

describe('LoginView', () => {
    async function signIn(wrapper) {
        await wrapper.get('#email').setValue('sam@example.com');
        await wrapper.get('#password').setValue('password');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
    }

    it('fills only the selected test account and waits for the visitor to submit', async () => {
        const fixture = document.createElement('script');
        fixture.id = 'development-sign-in';
        fixture.type = 'application/json';
        fixture.textContent = JSON.stringify({
            admin: { email: 'admin@example.com', password: 'password' },
            candidate: { email: 'seeker@example.com', password: 'password' },
            employer: { email: 'employer@example.com', password: 'password' },
        });
        document.head.append(fixture);
        const { wrapper } = await mountPage(LoginView, { path: '/login', user: null });
        try {
            expect(wrapper.findAll('[data-test="demo-account"]')).toHaveLength(3);
            expect(wrapper.find('[data-test="preview-notice"]').exists()).toBe(false);
            await wrapper.get('[data-account-role="employer"] button').trigger('click');
            expect(wrapper.get('#email').element.value).toBe('employer@example.com');
            expect(wrapper.get('#password').element.value).toBe('password');
            expect(api.post).not.toHaveBeenCalled();
        } finally {
            fixture.remove();
            wrapper.unmount();
        }
    });

    describe('hosted preview', () => {
        const roles = ['admin', 'candidate', 'employer'];
        const accounts = Object.fromEntries(roles.map(role => [role, {
            email: role + '@preview.invalid', password: 'synthetic preview passphrase',
        }]));
        const previewActive = () => document.cookie.split('; ').includes('jobboard_demo=1');
        let fixture;

        beforeEach(() => {
            fixture = document.createElement('script');
            fixture.id = 'preview-sign-in';
            fixture.type = 'application/json';
            fixture.textContent = JSON.stringify(accounts);
            document.head.append(fixture);
        });

        afterEach(() => {
            fixture.remove();
            document.cookie = 'jobboard_demo=; Max-Age=0; Path=/; Secure; SameSite=Lax';
        });

        it.each(roles)('uses the %s preview only from validated submission through logout', async role => {
            const requests = [];
            api.get.mockImplementation(async path => {
                requests.push([path, previewActive()]);
                return { data: {} };
            });
            api.post.mockImplementation(async path => {
                requests.push([path, previewActive()]);
                return { data: { user: { id: 8, cabinet: role } } };
            });
            const { wrapper, router, auth } = await mountPage(LoginView, { path: '/login', user: null, attachTo: document.body });
            expect(wrapper.get('[data-test="preview-notice"]').text()).toContain('read-only');
            expect(wrapper.findAll('[data-test="demo-account"]')).toHaveLength(3);
            await wrapper.get('[data-account-role="' + role + '"] button').trigger('click');
            expect(document.activeElement).toBe(wrapper.get('#email').element);
            expect(wrapper.get('#email').element.value).toBe(accounts[role].email);
            expect(wrapper.get('#password').element.value).toBe(accounts[role].password);
            expect(previewActive()).toBe(false);
            expect(requests).toEqual([]);
            await wrapper.get('form').trigger('submit');
            await flushPromises();
            expect(requests).toEqual([['/sanctum/csrf-cookie', true], ['/v1/auth/login', true]]);
            expect(api.post).toHaveBeenCalledWith('/v1/auth/login', accounts[role]);
            expect(router.currentRoute.value.path).toBe('/' + role);
            expect(wrapper.get('#password').element.value).toBe('');
            expect(previewActive()).toBe(true);
            await auth.logout();
            expect(requests.at(-1)).toEqual(['/v1/auth/logout', true]);
            expect(previewActive()).toBe(false);
            expect(auth.logoutPending).toBe(false);
        });

        it('recognises a typed preview address, clears a rejected sign-in and keeps the normal retry separate', async () => {
            const csrf = [];
            api.get.mockImplementation(async () => { csrf.push(previewActive()); return { data: {} }; });
            api.post.mockRejectedValueOnce(httpError(422, { errors: { email: ['Check your email or password.'] } }));
            api.post.mockResolvedValueOnce({ data: { user: { ...seeker } } });
            const { wrapper, auth } = await mountPage(LoginView, { path: '/login', user: null });
            await wrapper.get('#email').setValue(accounts.candidate.email);
            await wrapper.get('form').trigger('submit');
            await flushPromises();
            expect(csrf).toEqual([]);
            expect(previewActive()).toBe(false);
            await wrapper.get('#password').setValue('incorrect password');
            await wrapper.get('form').trigger('submit');
            await flushPromises();
            expect(csrf).toEqual([true]);
            expect(previewActive()).toBe(false);
            expect(auth.isAuthenticated).toBe(false);
            expect(wrapper.get('#email').attributes('aria-invalid')).toBe('true');
            await wrapper.get('[data-account-role="candidate"] button').trigger('click');
            await wrapper.get('#email').setValue('other@preview.invalid');
            document.cookie = 'jobboard_demo=1; Path=/; Secure; SameSite=Lax';
            await wrapper.get('form').trigger('submit');
            await flushPromises();
            expect(csrf).toEqual([true, false]);
            expect(previewActive()).toBe(false);
            expect(auth.isAuthenticated).toBe(true);
        });

        it('removes the preview marker if the CSRF request fails without sending any credentials', async () => {
            api.get.mockRejectedValue(httpError(503));
            const { wrapper } = await mountPage(LoginView, { path: '/login', user: null });
            await wrapper.get('[data-account-role="admin"] button').trigger('click');
            await wrapper.get('form').trigger('submit');
            await flushPromises();
            expect(api.get).toHaveBeenCalledWith('/sanctum/csrf-cookie', { baseURL: '' });
            expect(api.post).not.toHaveBeenCalled();
            expect(previewActive()).toBe(false);
        });

        it('does not retry a failed preview logout against the normal site', async () => {
            const { auth } = await mountPage(LoginView, { path: '/login', user: null });
            auth.setUser({ id: 8, cabinet: 'employer' });
            document.cookie = 'jobboard_demo=1; Path=/; Secure; SameSite=Lax';
            api.post.mockRejectedValueOnce(httpError(503));
            await auth.logout();
            expect(api.post).toHaveBeenCalledTimes(1);
            expect(previewActive()).toBe(false);
            expect(auth.logoutPending).toBe(false);
        });

        it.each(['{', '{}', JSON.stringify({ ...accounts, admin: { ...accounts.admin, email: 'admin@example.com' } })])(
            'ignores malformed or non-preview accounts and preserves the login form', async payload => {
                fixture.textContent = payload;
                const { wrapper } = await mountPage(LoginView, { path: '/login', user: null });
                expect(wrapper.find('[data-test="demo-sign-in"]').exists()).toBe(false);
                expect(wrapper.find('[data-test="login-submit"]').exists()).toBe(true);
            },
        );
    });

    it('keeps the user signed out during a second-factor prompt and submits the pasted code', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockRejectedValueOnce(httpError(422, { errors: { two_factor_code: ['Enter your code.'] } }));
        api.post.mockResolvedValueOnce({ data: { user: { ...seeker } } });
        const { wrapper, router, auth } = await mountPage(LoginView, { path: '/login', user: null });
        await wrapper.get('#email').setValue('sam@example.com');
        await wrapper.get('#password').setValue('long password');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(auth.isAuthenticated).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/login');
        expect(wrapper.get('#two_factor_code').attributes('autocomplete')).toBe('one-time-code');
        await wrapper.get('#two_factor_code').setValue('012345');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenLastCalledWith('/v1/auth/login', {
            email: 'sam@example.com', password: 'long password', two_factor_code: '012345',
        });
        expect(router.currentRoute.value.fullPath).toBe('/candidate');
    });

    it('logs in and goes to the user\'s own cabinet', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...seeker } } });
        const { wrapper, router, auth } = await mountPage(LoginView, { path: '/login', user: null });

        await wrapper.find('#email').setValue('sam@example.com');
        await wrapper.find('#password').setValue('password');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/v1/auth/login', { email: 'sam@example.com', password: 'password' });
        expect(auth.user.name).toBe('Sam Seeker');
        // intentional change: the fallback target is the cabinet home, not the job list
        expect(router.currentRoute.value.fullPath).toBe('/candidate');
    });

    it('an employer lands on the employer cabinet and an admin on the admin panel', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...employer } } });
        const asEmployer = await mountPage(LoginView, { path: '/login', user: null });
        await signIn(asEmployer.wrapper);
        expect(asEmployer.router.currentRoute.value.fullPath).toBe('/employer');

        api.post.mockResolvedValue({ data: { user: { ...seeker, cabinet: 'admin', abilities: ['admin.users'] } } });
        const asAdmin = await mountPage(LoginView, { path: '/login', user: null });
        await signIn(asAdmin.wrapper);
        expect(asAdmin.router.currentRoute.value.fullPath).toBe('/admin');
    });

    it('shows the server\'s message for a suspended account', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockRejectedValue(httpError(403, { message: 'This account is suspended.' }));
        const { wrapper, router, auth } = await mountPage(LoginView, { path: '/login', user: null });
        await signIn(wrapper);
        expect(wrapper.find('[data-test="general-error"]').text()).toBe('This account is suspended.');
        expect(wrapper.find('[data-test="field-errors"]').exists()).toBe(false);
        expect(auth.isAuthenticated).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/login');
    });

    it('a 403 without a message still says the account is suspended', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockRejectedValue(httpError(403, {}));
        const { wrapper } = await mountPage(LoginView, { path: '/login', user: null });
        await signIn(wrapper);
        expect(wrapper.find('[data-test="general-error"]').text()).toBe('This account is suspended.');
    });

    it('regression: a guest returns to the page that required the login', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...employer } } });
        const { wrapper, router } = await mountPage(LoginView, { path: '/login?redirect=/employer/dashboard', user: null });

        // the register link keeps the redirect too
        expect(wrapper.find('a[href^="/register"]').attributes('href')).toBe('/register?redirect=/employer/dashboard');

        await signIn(wrapper);
        expect(router.currentRoute.value.fullPath).toBe('/employer/dashboard');
    });

    it('ignores a redirect to another site', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...seeker } } });
        const { wrapper, router } = await mountPage(LoginView, { path: '/login?redirect=//evil.example', user: null });
        await signIn(wrapper);
        // not followed: the fallback is the user's cabinet home (was the job list)
        expect(router.currentRoute.value.fullPath).toBe('/candidate');
    });

    it('a redirect into another cabinet is only followed up to the guard (see audiences/guard.test.js), the target itself is kept', async () => {
        api.get.mockResolvedValue({ data: {} });
        api.post.mockResolvedValue({ data: { user: { ...seeker } } });
        const { wrapper, router } = await mountPage(LoginView, { path: '/login?redirect=/admin/users', user: null });
        await signIn(wrapper);
        // this stub router has no guard: the view pushes the (same-site) target as given
        expect(router.currentRoute.value.fullPath).toBe('/admin/users');
    });

    it('regression: login view shows field errors, then a general error for a 419, never both', async () => {
        api.get.mockResolvedValue({ data: {} });
        const { wrapper, router, auth } = await mountPage(LoginView, { path: '/login', user: null });

        api.post.mockRejectedValueOnce(httpError(422, { errors: { email: ['The provided credentials do not match our records.'] } }));
        await signIn(wrapper);
        const summary = wrapper.get('[data-test="field-errors"]');
        expect(summary.attributes('role')).toBe('alert');
        expect(summary.get('h2').text()).toBe('Please check the form and try again.');
        expect(summary.get('button').text()).toBe('The provided credentials do not match our records.');
        expect(wrapper.get('#email').attributes('aria-invalid')).toBe('true');
        expect(wrapper.get('#email-error').classes()).toContain('sr-only');
        expect(wrapper.get('#email-error').attributes('role')).toBeUndefined();
        expect(wrapper.find('[data-test="general-error"]').exists()).toBe(false);

        api.post.mockRejectedValueOnce(httpError(419, { message: 'CSRF token mismatch.' }));
        await signIn(wrapper);
        expect(wrapper.find('[data-test="field-errors"]').exists()).toBe(false);
        expect(wrapper.find('[data-test="general-error"]').text()).toBe('Your session expired. Please refresh the page and try again.');

        expect(auth.isAuthenticated).toBe(false);
        expect(router.currentRoute.value.fullPath).toBe('/login');
    });

    it('disables the button while signing in', async () => {
        const pending = deferred();
        api.get.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(LoginView, { path: '/login', user: null });
        await signIn(wrapper);
        expect(wrapper.find('[data-test="login-submit"]').attributes('disabled')).toBeDefined();
        pending.reject(httpError(500));
        await flushPromises();
        expect(wrapper.find('[data-test="login-submit"]').attributes('disabled')).toBeUndefined();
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

describe('registration forms', () => {
    const version = 'a'.repeat(64);
    async function chooseCountry(wrapper, selector) {
        const input = wrapper.get(selector);
        await input.trigger('focus');
        await wrapper.get(`[id="${input.attributes('aria-controls')}"] [role="option"]`).trigger('click');
    }

    async function fillAccount(wrapper) {
        await wrapper.get('#first_name').setValue('Sam');
        await wrapper.get('#last_name').setValue('Seeker');
        await wrapper.get('#email').setValue('sam@example.com');
        await chooseCountry(wrapper, '#country_code');
        await wrapper.get('#password').setValue('password long fixture');
        await wrapper.get('#password_confirmation').setValue('password long fixture');
        await wrapper.get('#terms_accepted').setValue(true);
    }

    beforeEach(() => {
        vi.clearAllMocks();
        api.get.mockImplementation(async (path) => {
            if (path === '/v1/countries') return { data: { data: [{ id: 18, code: 'LT', name: 'Lithuania' }] } };
            if (path === '/v1/countries/LT/regions') return { data: { data: [] } };
            if (path === '/v1/public/languages') return { data: { data: [{ code: 'en', name: 'English', is_default: true }] } };
            if (path === '/v1/public/content/terms') return { data: { data: { title: 'Terms of service', body: 'Fixture terms', version } } };
            return { data: {} };
        });
    });

    it('offers audience selection and carries a safe redirect to each form', async () => {
        const { wrapper } = await mountPage(RegisterView, { path: '/register?redirect=/jobs/some-job', user: null });
        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.find('a[href^="/register/candidate"]').attributes('href')).toBe('/register/candidate?redirect=/jobs/some-job');
        expect(wrapper.find('a[href^="/register/employer"]').attributes('href')).toBe('/register/employer?redirect=/jobs/some-job');
        expect(api.get).not.toHaveBeenCalled();
    });

    it('submits the candidate endpoint, tracks optional consent independently and preserves next after verification', async () => {
        api.post.mockResolvedValue({ data: { user: { ...seeker } } });
        const { wrapper, router } = await mountPage(RegisterView, {
            path: '/register/candidate?redirect=/jobs/some-job', props: { audience: 'candidate' }, user: null,
        });

        await fillAccount(wrapper);
        expect(wrapper.find('#marketing_consent').element.checked).toBe(false);
        expect(wrapper.find('#company_name').exists()).toBe(false);
        expect(wrapper.find('#password').attributes('autocomplete')).toBe('new-password');
        expect(wrapper.find('#country_code').attributes('required')).toBeUndefined();
        expect(wrapper.findAll('[role="status"]').map((status) => status.text())).toContain('Long passphrase');
        expect(wrapper.find('#password_confirmation').attributes('autocomplete')).toBe('new-password');
        expect(wrapper.find('#email').attributes('autocorrect')).toBe('off');
        expect(wrapper.find('summary').text()).toBe('Terms of service');
        await wrapper.get('#password').setValue('abcabcabcabcabcabcabcabc');
        expect(wrapper.findAll('[role="status"]').map((status) => status.text())).toContain('Repeated pattern');
        await wrapper.get('#password').setValue('password long fixture');

        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/v1/auth/register/candidate', {
            first_name: 'Sam',
            last_name: 'Seeker',
            email: 'sam@example.com',
            password: 'password long fixture',
            password_confirmation: 'password long fixture',
            preferred_locale: 'en', country_code: 'LT', region_id: null, city_id: null,
            terms_accepted: true, terms_version: version, marketing_consent: false,
        });
        expect(router.currentRoute.value.path).toBe('/email/verify');
        expect(router.currentRoute.value.query.next).toBe('/jobs/some-job');
    });

    it('requires employer company details and posts them only to employer registration', async () => {
        api.post.mockResolvedValue({ data: { user: { ...employer } } });
        const { wrapper } = await mountPage(RegisterView, {
            path: '/register/employer', props: { audience: 'employer' }, user: null,
        });
        expect(wrapper.findAll('legend').map((legend) => legend.text())).toEqual(['Account details', 'Company details', 'Password and terms']);
        for (const selector of ['#company_name', '#company_country']) {
            expect(wrapper.find(selector).attributes('required')).toBeDefined();
        }
        expect(wrapper.find('#company_registration_number').attributes('required')).toBeUndefined();
        expect(wrapper.find('#work_email').attributes('required')).toBeUndefined();
        expect(wrapper.find('#phone').attributes('required')).toBeUndefined();
        await fillAccount(wrapper);
        await wrapper.find('#company_name').setValue('Fixture Works');
        await chooseCountry(wrapper, '#company_country');
        await wrapper.find('#company_registration_number').setValue('ABC-1234');
        await wrapper.find('#phone').setValue('+37060000123');
        await wrapper.find('#work_email').setValue('work@example.com');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/v1/auth/register/employer', expect.objectContaining({
            company_name: 'Fixture Works', company_country: 'LT', company_registration_number: 'ABC-1234', phone: '+37060000123', work_email: 'work@example.com',
        }));
    });

    it('reports server field errors and focuses the invalid input from the summary', async () => {
        const { wrapper } = await mountPage(RegisterView, {
            path: '/register/candidate', props: { audience: 'candidate' }, user: null, attachTo: document.body,
        });
        await fillAccount(wrapper);
        api.post.mockRejectedValueOnce(httpError(422, { errors: { email: ['The email has already been taken.'] } }));
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        const validation = wrapper.get('[data-test="field-errors"] button');
        expect(validation.text()).toContain('The email has already been taken.');
        await validation.trigger('click');
        expect(document.activeElement).toBe(wrapper.get('#email').element);
        expect(wrapper.find('#email').attributes('aria-invalid')).toBe('true');
        expect(wrapper.find('#email').attributes('aria-describedby')).toContain('email-error');
        wrapper.unmount();
    });

    it('requires renewed consent after the published terms change and preserves the form', async () => {
        const { wrapper } = await mountPage(RegisterView, {
            path: '/register/candidate', props: { audience: 'candidate' }, user: null,
        });
        const nextVersion = 'b'.repeat(64);
        const previousGet = api.get.getMockImplementation();
        api.get.mockImplementation((path, options) => path === '/v1/public/content/terms'
            ? Promise.resolve({ data: { data: { title: 'New terms', version: nextVersion } } }) : previousGet(path, options));
        api.post.mockRejectedValueOnce(httpError(422, { errors: { terms_accepted: ['Accept the current terms.'] } }));
        await fillAccount(wrapper);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.get('#email').element.value).toBe('sam@example.com');
        expect(wrapper.get('#terms_accepted').element.checked).toBe(false);
        expect(wrapper.get('summary').text()).toBe('New terms');
        expect(wrapper.get('#terms_accepted').attributes('aria-invalid')).toBe('true');
    });
});

describe('account recovery and sessions', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        api.get.mockResolvedValue({ data: {} });
    });

    it('sends the recovery form and displays the generic server reply', async () => {
        const message = 'If an account exists for that email, a reset link will be sent.';
        api.post.mockResolvedValue({ data: { message } });
        const { wrapper } = await mountPage(ForgotPasswordView, { path: '/forgot-password', user: null });

        await wrapper.find('#email').setValue('example@example.com');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/v1/auth/forgot-password', { email: 'example@example.com' });
        expect(wrapper.find('[role="status"]').text()).toBe(message);
        await wrapper.get('#email').setValue('other@example.com');
        expect(wrapper.find('[role="status"]').exists()).toBe(false);
    });

    it('passes the reset token and matching passwords without putting them into session state', async () => {
        const token = 'a'.repeat(64);
        api.post.mockResolvedValue({ data: { message: 'Your password has been reset.' } });
        const { wrapper } = await mountPage(ResetPasswordView, { path: `/reset-password/${token}?email=fixture%40example.com`, user: null });
        expect(wrapper.find('#email').element.value).toBe('fixture@example.com');

        await wrapper.find('#password').setValue('new secure password fixture');
        await wrapper.find('#password_confirmation').setValue('new secure password fixture');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/v1/auth/reset-password', {
            email: 'fixture@example.com', token, password: 'new secure password fixture', password_confirmation: 'new secure password fixture',
        });
        expect(wrapper.find('[role="status"]').text()).toBe('Your password has been reset.');
        expect(localStorage.length).toBe(0);
    });

    it('resends a verification link and rejects an off-site continuation', async () => {
        api.post.mockResolvedValue({ data: { message: 'Verification email sent.' } });
        const { wrapper } = await mountPage(VerifyEmailView, { path: '/email/verify?next=//outside.example', user: seeker });

        expect(wrapper.find('a').attributes('href')).toBe('/candidate');
        await wrapper.find('button').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/v1/auth/verification/send', undefined);
        expect(wrapper.find('[role="status"]').text()).toBe('Verification email sent.');
    });

    it('ends a selected browser session by its opaque handle', async () => {
        const key = 'b'.repeat(64);
        let revoked = false;
        api.get.mockImplementation(async (path) => {
            if (path !== '/v1/auth/sessions') return { data: {} };
            return { data: { data: { available: true, sessions: revoked ? [] : [{
                id: key, user_agent: 'Fixture browser', last_activity_at: '2026-12-09T12:00:00Z', current: false,
            }] } } };
        });
        api.delete.mockImplementation(async () => { revoked = true; });
        const { wrapper } = await mountPage(SessionsView, { path: '/account/sessions', user: seeker });

        expect(wrapper.find('li').text()).toContain('Fixture browser');
        await wrapper.find('li button').trigger('click');
        await flushPromises();

        expect(api.delete).toHaveBeenCalledWith(`/v1/auth/sessions/${key}`);
        expect(wrapper.text()).toContain('No active browser sessions');
    });
});
