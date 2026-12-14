import { mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { isNavigationFailure, NavigationFailureType, RouterView } from 'vue-router';
import api from '@/api/client';
import ChatView from '@/modules/messaging/pages/ChatView.vue';
import { useAuthStore } from '@/stores/auth';
import { deferred, employer, fixtureQueryPlugin, flushPromises, makeRouter, networkError, respondByUrl, seeker } from './helpers';

vi.mock('@/api/client', async (original) => ({
    ...(await original()),
    default: { get: vi.fn(), post: vi.fn() },
}));

async function openChat(cabinet = 'candidate') {
    const path = `/${cabinet}/messages`;
    const base = `/v1${path}`;
    const threads = [8, 9].map(id => ({ id, contact: { name: `Contact ${id}` }, messages: [] }));
    const history = { data: [], meta: {}, context: { sending_allowed: true } };
    respondByUrl(api.get, { [base]: threads, [base + '/8/history']: history, [base + '/9/history']: history });

    const pinia = createPinia();
    useAuthStore(pinia).setUser(structuredClone(cabinet === 'employer' ? employer : seeker));
    const router = makeRouter();
    router.addRoute({ path, name: cabinet + '.messages', meta: { cabinet }, component: ChatView });
    await router.push({ path, query: { id: '8', ...(cabinet === 'employer' ? { company_id: '11' } : {}) } });
    const wrapper = mount(RouterView, { attachTo: document.body, global: { plugins: [pinia, router, fixtureQueryPlugin()] } });
    await flushPromises();
    return { wrapper, router };
}

const discardDialog = () => document.querySelector('dialog[open][role=alertdialog]');
const protectsReload = () => !window.dispatchEvent(new Event('beforeunload', { cancelable: true }));

async function leaveChat(router, discard) {
    const from = router.currentRoute.value;
    const leaving = router.push({ name: 'home' });
    await flushPromises();
    expect(router.currentRoute.value.fullPath).toBe(from.fullPath);
    expect(discardDialog()?.textContent).toContain('Discard changes?');
    const [cancel, confirm] = discardDialog().querySelectorAll('footer button');
    expect(document.activeElement).toBe(cancel);
    (discard ? confirm : cancel).click();
    await leaving;
    await flushPromises();
    expect(discardDialog()).toBeNull();
    expect(router.currentRoute.value.fullPath).toBe(discard ? router.resolve({ name: 'home' }).fullPath : from.fullPath);
}

async function submit(wrapper) {
    await wrapper.get('[data-test=chat-composer]').trigger('submit');
    await vi.dynamicImportSettled();
    await flushPromises();
}

describe('unsent conversation drafts', () => {
    it('keeps other conversations protected when the current message is sent and restores text after cancelling departure', async () => {
        const { wrapper, router } = await openChat();
        await wrapper.get('#chat-message-body').setValue('Please check the meeting time.');
        await wrapper.get('[data-conversation-id="9"]').trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.query.id).toBe('9');
        expect(discardDialog()).toBeNull();
        expect(wrapper.get('#chat-message-body').element.value).toBe('');
        api.post.mockResolvedValueOnce({ data: { id: 21, content: 'Thanks!', sender_id: seeker.id, created_at: '2026-12-10T09:00:00Z' } });
        await wrapper.get('#chat-message-body').setValue('Thanks!');
        await submit(wrapper);
        expect(wrapper.get('#chat-message-body').element.value).toBe('');
        await leaveChat(router, false);
        expect(protectsReload()).toBe(true);
        await wrapper.get('[data-conversation-id="8"]').trigger('click');
        await flushPromises();
        expect(wrapper.get('#chat-message-body').element.value).toBe('Please check the meeting time.');
        await leaveChat(router, true);
        expect(api.post).toHaveBeenCalledOnce();
        expect(protectsReload()).toBe(false);
    });

    it('protects an attachment in the mobile employer inbox until only whitespace remains', async ({ onTestFinished }) => {
        vi.stubGlobal('matchMedia', () => ({ matches: false, addEventListener() {}, removeEventListener() {} }));
        onTestFinished(() => vi.unstubAllGlobals());
        const { wrapper, router } = await openChat('employer');
        await wrapper.get('#chat-message-body').setValue('  \n ');
        expect(protectsReload()).toBe(false);
        const picker = wrapper.get('input[type=file]');
        const file = new File(['Interview details'], 'agenda.txt', { type: 'text/plain' });
        Object.defineProperty(picker.element, 'files', { configurable: true, value: [file] });
        await picker.trigger('change');
        await wrapper.get('[data-test=chat-back]').trigger('click');
        await flushPromises();
        expect(discardDialog()).toBeNull();
        expect(wrapper.find('[data-test=chat-composer]').exists()).toBe(false);
        expect(router.currentRoute.value.query).toEqual({ company_id: '11' });
        await leaveChat(router, false);
        await wrapper.get('[data-conversation-id="8"]').trigger('click');
        await flushPromises();
        const attachment = wrapper.get('[data-test=chat-composer] li');
        expect(attachment.text()).toContain(file.name);
        await attachment.get('button').trigger('click');
        expect(protectsReload()).toBe(false);
        await router.push({ name: 'home' });
        expect(router.currentRoute.value.name).toBe('home');
        expect(api.post).not.toHaveBeenCalled();
    });

    it('protects cancelled and failed attempts until a retry is confirmed', async () => {
        const { wrapper, router } = await openChat();
        const text = 'Can we meet on Tuesday?';
        api.post.mockReturnValueOnce(deferred().promise).mockRejectedValueOnce(networkError())
            .mockResolvedValueOnce({ data: { id: 22, content: text, sender_id: seeker.id, created_at: '2026-12-10T09:00:00Z' } });
        await wrapper.get('#chat-message-body').setValue(text);
        await submit(wrapper);
        const blocked = await router.push({ name: 'home' });
        expect(isNavigationFailure(blocked, NavigationFailureType.aborted)).toBe(true);
        expect(discardDialog()).toBeNull();
        await wrapper.get('[data-test=cancel-upload]').trigger('click');
        await leaveChat(router, false);
        await submit(wrapper);
        expect(wrapper.find('[data-test=retry-message]').exists()).toBe(true);
        await leaveChat(router, false);
        expect(wrapper.get('#chat-message-body').element.value).toBe(text);
        await submit(wrapper);
        expect(wrapper.get('#chat-message-body').element.value).toBe('');
        expect(protectsReload()).toBe(false);
        await router.push({ name: 'home' });
        expect(router.currentRoute.value.name).toBe('home');
    });
});
