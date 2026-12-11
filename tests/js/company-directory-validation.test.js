import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { expect, it, vi } from 'vitest';
import { ref } from 'vue';
import CompanyDirectoryFilters from '@/modules/companies/components/CompanyDirectoryFilters.vue';

vi.mock('@/components/forms/formCatalog', () => ({
    useReferenceOptions: () => ({ options: ref([]), loading: ref(false), error: ref(null) }),
}));

it('submits the directory search after the visitor removes the last working language', async () => {
    const wrapper = mount(CompanyDirectoryFilters, {
        props: { filters: { language_codes: ['en'] }, errors: {}, busy: false },
        global: { plugins: [createPinia()], stubs: { FormLocationSelect: true } },
    });
    await wrapper.get('[aria-controls="company-directory-advanced"]').trigger('click');
    await wrapper.get('[data-form-field="language_codes"] .form-chip-list button').trigger('click');
    await wrapper.get('#company-directory-query').setValue('Example');
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    await vi.waitFor(() => expect(wrapper.emitted('apply')).toEqual([[{ q: 'Example' }]]));
    expect(wrapper.find('[aria-invalid="true"]').exists()).toBe(false);
});
