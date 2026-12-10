import { describe, it, expect, vi } from 'vitest';
import ChatView from '@/modules/messaging/pages/ChatView.vue';
import api from '@/api/client';
import { mountPage, respondByUrl, httpError, deferred, seeker, employer, flushPromises } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

// employer 3 (Erin) <-> seeker 7 (Sam)
const conversations = [
    {
        id: 1,
        employer_id: 3,
        seeker_id: 7,
        employer: { id: 3, name: 'Erin Employer' },
        seeker: { id: 7, name: 'Sam Seeker' },
        job_listing: { id: 42, title: 'Senior Laravel Developer' },
        messages: [{ id: 2, content: 'Thanks!' }],
    },
    {
        id: 5,
        employer_id: 4,
        seeker_id: 7,
        employer: { id: 4, name: 'Olga Other' },
        seeker: { id: 7, name: 'Sam Seeker' },
        job_listing: null,
        messages: [],
    },
];

const thread = [
    { id: 1, sender_id: 3, content: 'Hello Sam, can we talk?', created_at: '2026-12-09T09:00:00Z', sender: { id: 3, name: 'Erin Employer' } },
    { id: 2, sender_id: 7, content: 'Thanks!', created_at: '2026-12-09T09:05:00Z', sender: { id: 7, name: 'Sam Seeker' } },
];

function serve(overrides = {}) {
    respondByUrl(api.get, { '/conversations': conversations, '/conversations/1': thread, '/conversations/5': [], ...overrides });
}

const mine = (wrapper) => wrapper.findAll('[data-test="message"]').filter((m) => m.classes().includes('justify-end')).map((m) => m.find('p').text());
const theirs = (wrapper) => wrapper.findAll('[data-test="message"]').filter((m) => m.classes().includes('justify-start')).map((m) => m.find('p').text());

describe('ChatView', () => {
    it('regression: chat marks the logged-in user messages as mine using the auth store, not localStorage', async () => {
        // a stale localStorage value must have no effect any more
        localStorage.setItem('user', JSON.stringify({ id: 3, role: 'employer' }));
        serve();
        const { wrapper } = await mountPage(ChatView, { path: '/chat', user: seeker });

        expect(mine(wrapper)).toEqual(['Thanks!']);
        expect(theirs(wrapper)).toEqual(['Hello Sam, can we talk?']);
        // the counterpart of a seeker is the employer
        expect(wrapper.find('[data-test="chat-partner"]').text()).toBe('Erin Employer');
        expect(wrapper.findAll('[data-test="conversation"]').map((c) => c.find('p').text())).toEqual(['Erin Employer', 'Olga Other']);
        localStorage.clear();
    });

    it('shows the seeker as the counterpart for the employer and uses /api-relative paths', async () => {
        serve();
        const { wrapper } = await mountPage(ChatView, { path: '/chat', user: employer });

        expect(api.get).toHaveBeenCalledWith('/conversations');
        expect(api.get).toHaveBeenCalledWith('/conversations/1');
        expect(api.get.mock.calls.every(([, config]) => config === undefined)).toBe(true);
        expect(wrapper.find('[data-test="chat-partner"]').text()).toBe('Sam Seeker');
        expect(mine(wrapper)).toEqual(['Hello Sam, can we talk?']);
        expect(wrapper.get('[data-test="chat-thread"]').text()).toContain('Senior Laravel Developer');
        expect(wrapper.get('[data-test="conversation"]').text()).toContain('Senior Laravel Developer');
        expect(wrapper.text()).toContain('Thanks!');
    });

    it('opens the conversation given in ?id=', async () => {
        serve();
        const { wrapper } = await mountPage(ChatView, { path: '/chat?id=5', user: seeker });
        expect(api.get).toHaveBeenCalledWith('/conversations/5');
        expect(api.get).not.toHaveBeenCalledWith('/conversations/1');
        expect(wrapper.find('[data-test="chat-partner"]').text()).toBe('Olga Other');
        expect(wrapper.findAll('[data-test="conversation"]')[1].classes()).toContain('bg-info-surface');
    });

    it('switches conversations on click, with a loading state', async () => {
        serve();
        const { wrapper } = await mountPage(ChatView, { path: '/chat', user: seeker });
        const pending = deferred();
        api.get.mockReturnValueOnce(pending.promise);
        await wrapper.findAll('[data-test="conversation"]')[1].trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Loading messages…');
        pending.resolve({ data: [] });
        await flushPromises();
        expect(wrapper.find('[data-test="chat-partner"]').text()).toBe('Olga Other');
        expect(wrapper.findAll('[data-test="message"]')).toHaveLength(0);
    });

    it('sends a message and shows it as mine', async () => {
        serve();
        api.post.mockResolvedValue({ data: { id: 3, sender_id: 7, content: 'See you Monday', created_at: '2026-12-09T10:00:00Z', sender: { id: 7, name: 'Sam Seeker' } } });
        const { wrapper } = await mountPage(ChatView, { path: '/chat', user: seeker, attachTo: document.body });

        await wrapper.find('textarea[aria-label="Message"]').setValue('  See you Monday ');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(api.post).toHaveBeenCalledWith('/conversations/1/messages', { content: 'See you Monday' });
        expect(mine(wrapper)).toEqual(['Thanks!', 'See you Monday']);
        expect(wrapper.find('textarea[aria-label="Message"]').element.value).toBe('');
        // the list preview follows the latest message
        expect(wrapper.findAll('[data-test="conversation"]')[0].text()).toContain('See you Monday');
    });

    it('does not send empty messages', async () => {
        serve();
        const { wrapper } = await mountPage(ChatView, { path: '/chat', user: seeker });
        await wrapper.find('textarea[aria-label="Message"]').setValue('   ');
        await wrapper.find('form').trigger('submit');
        expect(api.post).not.toHaveBeenCalled();
    });

    it('regression: a failed chat message keeps the typed text and shows an error', async () => {
        serve();
        api.post.mockRejectedValue(httpError(403, { message: 'You are not part of this conversation.' }));
        const { wrapper } = await mountPage(ChatView, { path: '/chat', user: seeker });
        await wrapper.find('textarea[aria-label="Message"]').setValue('Hello?');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('textarea[aria-label="Message"]').element.value).toBe('Hello?');
        expect(wrapper.text()).toContain('You are not part of this conversation.');
    });

    it('shows load failures', async () => {
        serve({ '/conversations/1': httpError(500) });
        const first = await mountPage(ChatView, { path: '/chat', user: seeker });
        expect(first.wrapper.text()).toContain('Failed to load messages.');

        serve({ '/conversations': httpError(500, { message: 'Server Error' }) });
        const second = await mountPage(ChatView, { path: '/chat', user: seeker });
        expect(second.wrapper.text()).toContain('Server Error');
        expect(second.wrapper.text()).toContain('Select a conversation to start chatting');
    });

    it('shows the empty state', async () => {
        serve({ '/conversations': [] });
        const { wrapper } = await mountPage(ChatView, { path: '/chat', user: seeker });
        expect(wrapper.text()).toContain('No conversations yet.');
        expect(wrapper.text()).toContain('Select a conversation to start chatting');
        expect(wrapper.find('form').exists()).toBe(false);
    });
});
