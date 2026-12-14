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
    vi.useRealTimers();
    vi.resetAllMocks();
});

it('keeps roles visible without credentials and recovers through the protected endpoint only', async () => {
    loadSignInOptions.mockResolvedValueOnce(response([])).mockResolvedValueOnce(response(cards));
    await render();
    expect(wrapper.findAll('[data-account-role]')).toHaveLength(3);
    expect(wrapper.findAll('dd')).toHaveLength(0);
    expect(wrapper.get('[role="status"]').text()).toContain('network');
    expect(wrapper.find('button').exists()).toBe(false);
    window.dispatchEvent(new Event('online'));
    await flushPromises();
    expect(loadSignInOptions).toHaveBeenCalledTimes(2);
    expect(wrapper.findAll('dd')).toHaveLength(6);
    expect(wrapper.emitted('select')).toBeUndefined();
    for (const card of cards) {
        const role = wrapper.get('[data-account-role="' + card.cabinet + '"]');
        const button = role.get('button');
        const label = role.get('label');
        expect(label.attributes('for')).toBe(button.attributes('id'));
        await label.trigger('click');
        expect(wrapper.emitted('select').at(-1)).toEqual([card]);
        await button.trigger('click');
        expect(wrapper.emitted('select').at(-1)).toEqual([card]);
    }
    expect(wrapper.emitted('select')).toHaveLength(6);
    await wrapper.setProps({ disabled: true });
    expect(wrapper.findAll('button').every(button => button.element.disabled)).toBe(true);
});

it('never exposes partial credentials and retries an interrupted request after reconnection', async () => {
    loadSignInOptions.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce(response(cards.slice(0, 2)));
    await render();
    expect(wrapper.find('button').exists()).toBe(false);
    window.dispatchEvent(new Event('online'));
    await flushPromises();
    expect(loadSignInOptions).toHaveBeenCalledTimes(2);
    expect(wrapper.findAll('dd')).toHaveLength(0);
    expect(wrapper.text()).not.toContain('synthetic-');
    expect(wrapper.emitted('select')).toBeUndefined();
});

it('recovers once from an interrupted initial lookup without a manual retry', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    loadSignInOptions.mockRejectedValueOnce(new Error('cancelled')).mockResolvedValueOnce(response(cards));
    await render();
    expect(wrapper.find('button').exists()).toBe(false);
    await vi.advanceTimersByTimeAsync(600);
    expect(wrapper.findAll('dd')).toHaveLength(6);
    expect(loadSignInOptions).toHaveBeenCalledTimes(2);
    expect(wrapper.emitted('select')).toBeUndefined();
});

it('cancels delayed recovery when leaving and does not retry an access denial automatically', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    loadSignInOptions.mockRejectedValueOnce(new Error('offline')).mockRejectedValueOnce({ status: 403 });
    await render();
    wrapper.unmount();
    await vi.advanceTimersByTimeAsync(1000);
    expect(loadSignInOptions).toHaveBeenCalledOnce();
    await render();
    await vi.advanceTimersByTimeAsync(1000);
    expect(loadSignInOptions).toHaveBeenCalledTimes(2);
    expect(wrapper.get('[role="status"]').text()).toContain('Could not load');
    expect(wrapper.findAll('dd')).toHaveLength(0);
});

it('rechecks network access on returning to the tab, then leaves completed cards alone', async () => {
    loadSignInOptions.mockResolvedValueOnce(response([])).mockResolvedValueOnce(response(cards));
    await render();
    window.dispatchEvent(new Event('focus'));
    await flushPromises();
    window.dispatchEvent(new Event('focus'));
    expect(loadSignInOptions).toHaveBeenCalledTimes(2);
    expect(wrapper.findAll('dd')).toHaveLength(6);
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
