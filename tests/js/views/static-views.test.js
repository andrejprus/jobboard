import { describe, it, expect, vi } from 'vitest';
import AboutView from '@/modules/public/pages/AboutView.vue';
import ContactView from '@/modules/public/pages/ContactView.vue';
import NotFoundView from '@/modules/public/pages/NotFoundView.vue';
import api from '@/api/client';
import { deferred, flushPromises, mountPage } from '../helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { post: vi.fn() },
}));

describe('AboutView', () => {
    it('uses the shared heading and links to jobs and support', async () => {
        const { wrapper } = await mountPage(AboutView, { path: '/about' });
        expect(wrapper.find('h1').text()).toBe('About Us');
        expect(wrapper.get('h1').classes()).toContain('ui-heading');
        expect(wrapper.findAll('a').map((link) => link.attributes('href'))).toEqual(['/jobs', '/companies', '/register/candidate', '/register/employer', '/privacy', '/contact']);
    });
});

describe('ContactView', () => {
    it('submits the form, thanks the visitor and can start over', async () => {
        const pending = deferred();
        api.post.mockReturnValue(pending.promise);
        const { wrapper } = await mountPage(ContactView, { path: '/contact' });

        await wrapper.find('#contact-name').setValue('Sam');
        await wrapper.find('#contact-email').setValue('sam@example.com');
        await wrapper.find('select[name="category"]').setValue('general');
        await wrapper.find('#contact-subject').setValue('Question about Portal Fixture');
        await wrapper.find('#contact-message').setValue('Hello there');
        await wrapper.find('input[type="checkbox"][name="privacy_accepted"]').setValue(true);
        await wrapper.find('form').trigger('submit');
        await vi.waitFor(() => expect(api.post).toHaveBeenCalledWith('/v1/public/contact', {
            form_version: 2, name: 'Sam', email: 'sam@example.com', message: 'Hello there',
            category: 'general', subject: 'Question about Portal Fixture', privacy_accepted: true, contact_website: '',
        }, {
            signal: expect.any(AbortSignal),
        }));
        expect(wrapper.find('form').attributes('aria-busy')).toBe('true');
        expect(wrapper.text()).not.toContain('Thank you');
        pending.resolve({ data: { data: { received: true } }, status: 201 });
        await flushPromises();
        expect(wrapper.get('[role="status"]').text()).toContain('The Portal Fixture team has received your message.');
        expect(wrapper.find('form').exists()).toBe(false);

        await wrapper.find('button').trigger('click');
        expect(wrapper.find('form').exists()).toBe(true);
        expect(wrapper.find('#contact-name').element.value).toBe('');
        expect(wrapper.find('#contact-message').element.value).toBe('');
    });
});

describe('NotFoundView', () => {
    it('offers links to public job search and support', async () => {
        const { wrapper } = await mountPage(NotFoundView, { path: '/nope' });
        expect(wrapper.find('h1').text()).toBe('Page not found');
        expect(wrapper.findAll('a').map((a) => a.attributes('href'))).toEqual(['/jobs', '/', '/help']);
    });
});
