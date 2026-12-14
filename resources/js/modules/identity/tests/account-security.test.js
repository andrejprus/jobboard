import { afterEach, describe, expect, it, vi } from 'vitest';
import { deferred, flushPromises, httpError, mountPage, seeker } from '../../../../../tests/js/helpers';
import { changeTwoFactor, readTwoFactor } from '../api';
import AccountSecurityView from '../pages/AccountSecurityView.vue';

vi.mock('../api', () => ({ changeTwoFactor: vi.fn(), readTwoFactor: vi.fn() }));

const result = (enabled, fields = {}) => ({ data: { data: { enabled, ...fields } } });
const codes = ['first-example', 'next-example'];
const password = 'fixture entry';
let wrapper;

async function visit(enabled = false) {
    readTwoFactor.mockResolvedValueOnce(result(enabled));
    ({ wrapper } = await mountPage(AccountSecurityView, {
        path: '/account/security', user: seeker, attachTo: document.body,
    }));
}

async function submit(code, action = '[type="submit"]') {
    await wrapper.get('#password').setValue(password);
    if (code) await wrapper.get('#two_factor_code').setValue(code);
    await wrapper.get(action).trigger('click');
    if (action.includes('value')) {
        await vi.waitFor(() => expect(document.querySelector('[role=alertdialog]')).not.toBeNull());
        expect(changeTwoFactor).not.toHaveBeenCalled();
        document.querySelector('[role=alertdialog] footer button:last-child').click();
    }
    await vi.waitFor(() => expect(changeTwoFactor).toHaveBeenCalled());
    await flushPromises();
}

async function pair() {
    changeTwoFactor.mockResolvedValueOnce(result(false, { secret: 'example-setup-key' }));
    await submit();
    expect(changeTwoFactor).toHaveBeenCalledWith('setup', { password });
    changeTwoFactor.mockClear();
}

afterEach(() => {
    wrapper?.unmount();
    wrapper = undefined;
    vi.resetAllMocks();
});

describe('Account security', () => {
    it('retries an unavailable status without rendering an inactive form or losing browser sessions', async () => {
        readTwoFactor.mockRejectedValueOnce(httpError(503, { message: 'Please retry.' }));
        await visit(true);
        expect(wrapper.get('h1').text()).toBe('Account security');
        expect(wrapper.get('a[href="/account/sessions"]').text()).toBe('Browser sessions');
        expect(wrapper.get('[role="alert"]').text()).toContain('Please retry.');
        expect(wrapper.find('form').exists()).toBe(false);
        await wrapper.get('[data-test="state-action"]').trigger('click');
        await flushPromises();
        expect(wrapper.get('#two_factor_code').attributes('inputmode')).toBe('text');
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
    });

    it('preserves the password and authenticator flow and removes the codes when dismissed', async () => {
        await visit();
        expect(wrapper.find('#two_factor_code').exists()).toBe(false);
        await pair();
        expect(document.activeElement.id).toBe('factor-setup-heading');
        expect(wrapper.get('#factor-secret').element.readOnly).toBe(true);
        expect(wrapper.get('#password').element.value).toBe('');
        expect(wrapper.get('#two_factor_code').attributes('inputmode')).toBe('numeric');
        changeTwoFactor.mockResolvedValueOnce(result(true, { recovery_codes: codes }));
        await submit('012345');
        expect(changeTwoFactor).toHaveBeenCalledWith('confirm', { password, two_factor_code: '012345' });
        expect(document.activeElement.id).toBe('factor-recovery-heading');
        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.find('#factor-secret').exists()).toBe(false);
        expect(wrapper.findAll('[data-test="factor-recovery-code"]').map(item => item.text())).toEqual(codes);
        await wrapper.get('[aria-labelledby="factor-recovery-heading"] button').trigger('click');
        expect(document.activeElement.id).toBe('factor-heading');
        expect(wrapper.text()).not.toContain(codes[0]);
        expect(wrapper.get('#password').element.value).toBe('');
        expect(wrapper.get('#two_factor_code').element.value).toBe('');
    });

    it.each(['cancel', 'expired'])('removes temporary credentials on %s and puts focus back on password', async (reason) => {
        await visit();
        await pair();
        if (reason === 'cancel') {
            await wrapper.get('#password').setValue(password);
            await wrapper.get('.security-actions [type="button"]').trigger('click');
            expect(changeTwoFactor).not.toHaveBeenCalled();
        } else {
            changeTwoFactor.mockRejectedValueOnce(httpError(409, { message: 'Setup timed out.' }));
            await submit('123456');
            expect(wrapper.get('[role="alert"]').text()).toContain('Setup timed out.');
        }
        expect(wrapper.find('#factor-secret').exists()).toBe(false);
        expect(wrapper.find('#two_factor_code').exists()).toBe(false);
        expect(wrapper.get('#password').element.value).toBe('');
        expect(document.activeElement.id).toBe('password');
    });

    it('requires an explicit action, keeps credentials out of the dialog and lets the user cancel', async () => {
        await visit(true);
        await wrapper.get('#password').setValue(password);
        await wrapper.get('#two_factor_code').setValue('one-time-code');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(document.querySelector('[role=alertdialog]')).toBeNull();
        await wrapper.get('#two_factor_code').trigger('keydown', { key: 'Enter' });
        expect(document.activeElement.value).toBe('recovery-codes');
        await wrapper.get('[value="disable"]').trigger('click');
        await flushPromises();
        const dialog = document.querySelector('[role=alertdialog]');
        expect(dialog.textContent).not.toContain(password);
        expect(dialog.textContent).not.toContain('one-time-code');
        dialog.querySelector('footer button').click();
        await flushPromises();
        expect(changeTwoFactor).not.toHaveBeenCalled();
        expect(wrapper.get('#two_factor_code').element.value).toBe('one-time-code');
    });

    it('focuses an invalid code before retrying replacement with the same method', async () => {
        await visit(true);
        changeTwoFactor.mockRejectedValueOnce(httpError(422, { errors: { two_factor_code: ['Use another code.'] } }));
        await submit('another-example', '[value="recovery-codes"]');
        expect(document.activeElement.id).toBe('two_factor_code');
        expect(wrapper.get('#two_factor_code').attributes('aria-invalid')).toBe('true');
        expect(wrapper.text()).toContain('Use another code.');
        changeTwoFactor.mockClear().mockResolvedValueOnce(result(true, { recovery_codes: codes }));
        await submit('unused-example', '[value="recovery-codes"]');
        expect(changeTwoFactor).toHaveBeenCalledWith('recovery-codes', { password, two_factor_code: 'unused-example' });
        expect(wrapper.text()).not.toContain('Use another code.');
        expect(wrapper.get('#factor-recovery-heading').text()).toBe('Recovery codes');
    });

    it('waits for the server to disable the second factor and prevents double submission', async () => {
        await visit(true);
        const pending = deferred();
        changeTwoFactor.mockReturnValueOnce(pending.promise);
        await submit('last-example', '[value="disable"]');
        await wrapper.get('form').trigger('submit');
        expect(changeTwoFactor).toHaveBeenCalledExactlyOnceWith('disable', { password, two_factor_code: 'last-example' });
        expect(wrapper.get('form').attributes('aria-busy')).toBe('true');
        expect(wrapper.text()).not.toContain('Two-factor authentication was turned off.');
        pending.resolve(result(false));
        await flushPromises();
        expect(wrapper.get('[role="status"]').text()).toBe('Two-factor authentication was turned off.');
        expect(wrapper.find('#two_factor_code').exists()).toBe(false);
        expect(document.activeElement.id).toBe('factor-heading');
    });
});
