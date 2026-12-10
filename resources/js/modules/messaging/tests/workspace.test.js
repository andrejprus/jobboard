import { afterEach, describe, expect, it, vi } from 'vitest';
import ChatView from '@/modules/messaging/pages/ChatView.vue';
import api from '@/api/client';
import { deferred, flushPromises, mountPage, seeker } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const base = '/v1/candidate/messages';
const conversation = { id: 8, employer_id: 3, seeker_id: 7, employer: { id: 3, name: 'Orbit Recruiter' }, unread_count: 2, messages: [] };
const first = { id: 12, sender_id: 3, content: 'Let’s schedule an interview.', created_at: '2026-12-09T14:00:00Z', attachments: [] };
const second = { id: 13, sender_id: 7, content: 'I can join.', created_at: '2026-12-10T09:00:00Z', attachments: [] };
const context = { contact: { id: 3, name: 'Orbit Recruiter' }, job: { id: 2, title: 'Engineer', slug: 'engineer' }, application: null, blocked_by_me: false, sending_allowed: true };

function serve(override = {}) {
    api.get.mockImplementation(async (url, config) => {
        if (override[url]) return override[url](config);
        if (url === base) return { data: [conversation] };
        if (url === `${base}/8/history`) {
            return { data: { data: [first, second], meta: { older_before: 12 }, context } };
        }
        throw new Error(`Unexpected GET ${url}`);
    });
}
afterEach(() => {
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

describe('chat workspace', () => {
    it('opens the separate mobile list without marking a conversation read and navigates to the thread', async () => {
        vi.stubGlobal('matchMedia', () => ({ matches: false, addEventListener() {}, removeEventListener() {} }));
        serve();
        const { wrapper, router } = await mountPage(ChatView, { path: '/candidate/messages', user: seeker });

        expect(wrapper.find('[data-test=conversation-list]').exists()).toBe(true);
        expect(wrapper.find('[data-test=chat-thread]').exists()).toBe(false);
        expect(wrapper.get('[data-test=unread-count]').text()).toBe('2');
        expect(api.get.mock.calls.some(([url]) => url.includes('/history'))).toBe(false);

        await wrapper.get('a[data-test=conversation]').trigger('click');
        await flushPromises();

        expect(router.currentRoute.value.query.id).toBe('8');
        expect(wrapper.find('[data-test=chat-thread]').exists()).toBe(true);
        expect(wrapper.find('[data-test=conversation-list]').exists()).toBe(false);
        expect(wrapper.findAll('[data-test=message-date]')).toHaveLength(2);
        expect(wrapper.text()).toContain('Orbit Recruiter');
    });

    it('browses cursor pages while keeping the legacy inbox array', async () => {
        serve({
            [base]: (config) => config.params.cursor === 'next-threads'
                ? { data: [{ ...conversation, id: 9, employer: { id: 4, name: 'Earlier recruiter' } }] }
                : { data: [conversation], headers: { link: '</api/v1/candidate/messages?cursor=next-threads>; rel="next"' } },
        });
        const { wrapper } = await mountPage(ChatView, { path: '/candidate/messages', user: seeker });

        const next = wrapper.findAll('button').find((button) => button.text().trim() === 'Next');
        expect(next?.exists()).toBe(true);
        await next.trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-test=conversation-list]').text()).toContain('Earlier recruiter');
        expect(api.get).toHaveBeenCalledWith(base, expect.objectContaining({ params: { cursor: 'next-threads' } }));

        const previous = wrapper.findAll('button').find((button) => button.text().trim() === 'Previous');
        await previous.trigger('click');
        await flushPromises();
        expect(wrapper.get('[data-test=conversation-list]').text()).toContain('Orbit Recruiter');
    });

    it('uses the older cursor, keeps chronological order and avoids duplicates', async () => {
        serve({
            [`${base}/8/history`]: (config) => ({ data: config.params.before
                ? { data: [{ ...first, id: 10, content: 'Earlier message' }, first], meta: { older_before: null }, context }
                : { data: [first, second], meta: { older_before: 12 }, context },
            }),
        });
        const { wrapper } = await mountPage(ChatView, { path: '/candidate/messages?id=8', user: seeker });
        await wrapper.get('[data-test=older-messages]').trigger('click');
        await flushPromises();

        expect(api.get.mock.calls.some(([path, config]) => path.endsWith('/history') && config.params.before === 12)).toBe(true);
        expect(wrapper.findAll('[data-test=message]').map((item) => item.attributes('data-message-id'))).toEqual(['10', '12', '13']);
    });

    it('cancels a visible upload then retries the same multipart attempt without optimistic messages', async () => {
        serve();
        const initial = deferred();
        api.post.mockReturnValueOnce(initial.promise).mockResolvedValueOnce({ data: {
            ...second, id: 14, content: 'My portfolio', attachments: [{ id: 1, name: 'work.pdf', size_bytes: 100, mime: 'application/pdf', download_url: '/api/v1/candidate/messages/8/attachments/1' }],
        } });
        const { wrapper } = await mountPage(ChatView, { path: '/candidate/messages?id=8', user: seeker, attachTo: document.body });
        await wrapper.get('textarea[aria-label=Message]').setValue('My portfolio');
        const input = wrapper.get('input[type=file]');
        Object.defineProperty(input.element, 'files', { configurable: true, value: [new File(['%PDF'], 'work.pdf', { type: 'application/pdf' })] });
        await input.trigger('change');
        await wrapper.get('[data-test=chat-composer]').trigger('submit');
        const [, payload, config] = api.post.mock.calls[0];
        config.onUploadProgress({ loaded: 50, total: 100 });
        await flushPromises();

        expect(wrapper.get('progress').attributes('value')).toBe('50');
        expect(wrapper.findAll('[data-test=message]')).toHaveLength(2);
        await wrapper.get('[data-test=cancel-upload]').trigger('click');
        expect(config.signal.aborted).toBe(true);
        await wrapper.get('[data-test=retry-message]').trigger('click');
        await flushPromises();

        expect(api.post.mock.calls[1][1].get('client_nonce')).toBe(payload.get('client_nonce'));
        expect(payload.get('attachments[]').name).toBe('work.pdf');
        expect(wrapper.findAll('[data-test=message]')).toHaveLength(3);
        expect(wrapper.get('a[href="/api/v1/candidate/messages/8/attachments/1"]').text()).toContain('work.pdf');
    });

    it('does not render a blocked state before the server confirms the contact action', async () => {
        serve();
        const pending = deferred();
        api.put.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(ChatView, { path: '/candidate/messages?id=8', user: seeker });
        await wrapper.get('[data-test=block-contact]').trigger('click');

        expect(wrapper.text()).not.toContain('You blocked this contact.');
        pending.resolve({ data: { data: { blocked_by_me: true, sending_allowed: false } } });
        await flushPromises();

        expect(wrapper.text()).toContain('You blocked this contact.');
        expect(wrapper.get('textarea').attributes()).toHaveProperty('disabled');
    });

    it('suspends polling in the background and catches up from the history cursor even after a confirmed send', async () => {
        let visible = true;
        const visibility = vi.spyOn(document, 'visibilityState', 'get').mockImplementation(() => visible ? 'visible' : 'hidden');
        const incoming = { ...first, id: 14, content: 'The date has changed.' };
        const ownMessage = { ...second, id: 15, content: 'I can check my calendar.' };
        serve({
            [base + '/8/history']: (config) => ({ data: config.params.after
                ? { data: [incoming, ownMessage], meta: { next_after: 15, unread_count: 0 }, context }
                : { data: [first, second], meta: { older_before: 12, next_after: 13, unread_count: 0 }, context },
            }),
        });
        api.post.mockResolvedValue({ data: ownMessage });
        const { wrapper } = await mountPage(ChatView, { path: '/candidate/messages?id=8', user: seeker });
        try {
            await wrapper.get('textarea[aria-label=Message]').setValue(ownMessage.content);
            await wrapper.get('[data-test=chat-composer]').trigger('submit');
            await flushPromises();
            expect(wrapper.findAll('[data-test=message]').map((item) => item.attributes('data-message-id'))).toEqual(['12', '13', '15']);

            visible = false;
            document.dispatchEvent(new Event('visibilitychange'));
            window.dispatchEvent(new Event('focus'));
            await flushPromises();
            expect(api.get.mock.calls.some(([, config]) => config.params.after)).toBe(false);

            visible = true;
            document.dispatchEvent(new Event('visibilitychange'));
            await flushPromises();
            expect(api.get.mock.calls.some(([path, config]) => path.endsWith('/history') && config.params.after === 13)).toBe(true);
            expect(wrapper.findAll('[data-test=message]').map((item) => item.attributes('data-message-id'))).toEqual(['12', '13', '14', '15']);
            expect(wrapper.get('[data-test=older-messages]').exists()).toBe(true);
        } finally {
            visibility.mockRestore();
            wrapper.unmount();
        }
    });

    it('rejects disallowed attachments and keeps the message draft editable', async () => {
        serve();
        const { wrapper } = await mountPage(ChatView, { path: '/candidate/messages?id=8', user: seeker });
        await wrapper.get('textarea').setValue('Draft text');
        const input = wrapper.get('input[type=file]');
        Object.defineProperty(input.element, 'files', { configurable: true, value: [
            new File(['<html>'], 'disallowed.pdf', { type: 'text/html' }),
        ] });
        await input.trigger('change');
        expect(wrapper.get('[role=alert]').text()).toContain('must be a PDF, DOCX, JPEG, PNG or WebP file');
        expect(wrapper.get('textarea').element.value).toBe('Draft text');
        expect(wrapper.find('ul[aria-label="Pending attachments"]').exists()).toBe(false);
        expect(api.post).not.toHaveBeenCalled();
    });
});
