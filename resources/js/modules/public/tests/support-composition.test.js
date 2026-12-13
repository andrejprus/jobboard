import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { useLanguageStore } from '@/stores/language';
import { writeFaq } from '@/modules/public/content/faq';
import FaqView from '@/modules/public/pages/FaqView.vue';
import ChangelogView from '@/modules/public/pages/ChangelogView.vue';
import { flushPromises, mountPage } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn() },
}));

describe('Public page components', () => {
    it('preserves the query across FAQ languages and closes the previous answer', async () => {
        api.get.mockImplementation(async (_, { params: { locale } }) => ({ data: { data: {
            locale, title: 'Help ' + locale,
            body_document: writeFaq([{ question: 'Résumé ' + locale, answer: 'Answer ' + locale }]),
        } } }));
        const { wrapper, pinia } = await mountPage(FaqView, { path: '/faq' });
        await wrapper.get('#faq-query').setValue('resume');
        await wrapper.get('.faq-accordion button').trigger('click');
        expect(wrapper.get('.faq-accordion button').attributes('aria-expanded')).toBe('true');
        useLanguageStore(pinia).current = 'lt';
        await flushPromises();
        expect(wrapper.get('#faq-title').attributes('lang')).toBe('lt');
        expect(wrapper.get('#faq-query').element.value).toBe('resume');
        expect(wrapper.get('.faq-accordion button').text()).toContain('Résumé lt');
        expect(wrapper.get('.faq-accordion button').attributes('aria-expanded')).toBe('false');
        wrapper.unmount();
    });

    it('updates the changelog route and restores focus when clearing empty results', async () => {
        const { wrapper, router } = await mountPage(ChangelogView, {
            path: '/changelog?section=maintenance', attachTo: document.body,
        });
        expect(wrapper.get('[data-changelog]').attributes('lang')).toBe('lt');
        expect(wrapper.find('ol time').exists()).toBe(true);
        const query = wrapper.get('#changelog-query');
        await query.setValue('unmatched-fixture-qazwsx');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(router.currentRoute.value.query).toMatchObject({ section: 'maintenance', q: 'unmatched-fixture-qazwsx' });
        expect(wrapper.find('ol').exists()).toBe(false);
        await wrapper.get('form button[type="button"]').trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.fullPath).toBe('/changelog');
        expect(document.activeElement).toBe(query.element);
        expect(wrapper.find('ol time').exists()).toBe(true);
        wrapper.unmount();
    });
});
