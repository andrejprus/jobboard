import { describe, it, expect, vi } from 'vitest';
import AboutView from '@/views/AboutView.vue';
import ContactView from '@/views/ContactView.vue';
import NotFoundView from '@/views/NotFoundView.vue';
import { mountPage } from '../helpers';

describe('AboutView', () => {
    it('renders the about text with typography (prose) styles', async () => {
        const { wrapper } = await mountPage(AboutView, { path: '/about' });
        expect(wrapper.find('h1').text()).toBe('About Us');
        expect(wrapper.find('.prose').classes()).toEqual(expect.arrayContaining(['prose', 'prose-blue']));
    });
});

describe('ContactView', () => {
    it('submits the form, thanks the visitor and can start over', async () => {
        const log = vi.spyOn(console, 'log').mockImplementation(() => {});
        const { wrapper } = await mountPage(ContactView, { path: '/contact' });

        await wrapper.find('#name').setValue('Sam');
        await wrapper.find('#email').setValue('sam@example.com');
        await wrapper.find('#message').setValue('Hello there');
        await wrapper.find('form').trigger('submit');

        expect(log).toHaveBeenCalledWith('Form submitted:', { name: 'Sam', email: 'sam@example.com', message: 'Hello there' });
        expect(wrapper.text()).toContain("Thank you for contacting us! We'll get back to you soon.");
        expect(wrapper.find('form').exists()).toBe(false);

        await wrapper.find('button').trigger('click');
        expect(wrapper.find('form').exists()).toBe(true);
        expect(wrapper.find('#name').element.value).toBe('');
        expect(wrapper.find('#message').element.value).toBe('');
    });
});

describe('NotFoundView', () => {
    it('offers a way back home and to the jobs', async () => {
        const { wrapper } = await mountPage(NotFoundView, { path: '/nope' });
        expect(wrapper.find('h1').text()).toBe('Page not found');
        expect(wrapper.findAll('a').map((a) => a.attributes('href'))).toEqual(['/', '/jobs']);
    });
});
