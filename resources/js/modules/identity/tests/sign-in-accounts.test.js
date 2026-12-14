import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { afterEach, expect, it, vi } from 'vitest';
import SignInAccounts from '@/modules/identity/components/SignInAccounts.vue';
import { loadSignInOptions } from '@/modules/identity/api/session';

vi.mock('@/modules/identity/api/session', () => ({ loadSignInOptions: vi.fn() }));

const cards = ['admin', 'candidate', 'employer'].map(cabinet => ({
    cabinet, email: cabinet + '@site.invalid', password: 'synthetic-' + cabinet,
}));
const response = data => ({ data: { data } });
let wrapper;
async function render() {
    wrapper = mount(SignInAccounts, { props: { disabled: false }, global: { plugins: [createPinia()] } });
    await flushPromises();
}

afterEach(() => {
    wrapper?.unmount();
    vi.resetAllMocks();
});

it('keeps roles visible without credentials and recovers through the protected endpoint only', async () => {
    loadSignInOptions.mockResolvedValueOnce(response([])).mockResolvedValueOnce(response(cards));
    await render();
    expect(wrapper.findAll('[data-account-role]')).toHaveLength(3);
    expect(wrapper.findAll('dd')).toHaveLength(0);
    expect(wrapper.get('[role="status"]').text()).toContain('network');
    await wrapper.get('button').trigger('click');
    await flushPromises();
    expect(loadSignInOptions).toHaveBeenCalledTimes(2);
    expect(wrapper.findAll('dd')).toHaveLength(6);
    expect(wrapper.emitted('select')).toBeUndefined();
    for (const card of cards) {
        await wrapper.get('[data-account-role="' + card.cabinet + '"] button').trigger('click');
        expect(wrapper.emitted('select').at(-1)).toEqual([card]);
    }
    await wrapper.setProps({ disabled: true });
    expect(wrapper.findAll('button').every(button => button.element.disabled)).toBe(true);
});

it('never exposes partial credentials and retries an interrupted request after reconnection', async () => {
    loadSignInOptions.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce(response(cards.slice(0, 2)));
    await render();
    expect(wrapper.get('[role="status"]').text()).toContain('Could not load');
    window.dispatchEvent(new Event('online'));
    await flushPromises();
    expect(loadSignInOptions).toHaveBeenCalledTimes(2);
    expect(wrapper.findAll('dd')).toHaveLength(0);
    expect(wrapper.text()).not.toContain('synthetic-');
    expect(wrapper.emitted('select')).toBeUndefined();
});

it('allows just one active lookup and aborts it on leaving the page', async () => {
    loadSignInOptions.mockImplementation(() => new Promise(() => {}));
    await render();
    window.dispatchEvent(new Event('online'));
    document.dispatchEvent(new Event('visibilitychange'));
    expect(loadSignInOptions).toHaveBeenCalledOnce();
    const [signal] = loadSignInOptions.mock.calls[0];
    wrapper.unmount();
    wrapper = undefined;
    expect(signal.aborted).toBe(true);
    window.dispatchEvent(new Event('online'));
    expect(loadSignInOptions).toHaveBeenCalledOnce();
});
