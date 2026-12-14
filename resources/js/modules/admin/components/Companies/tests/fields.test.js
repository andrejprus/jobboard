import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import CompanyFields from '../CompanyFields.vue';
import { companyPayload, initialValues } from '../fields';

vi.mock('@/api/client', async (original) => ({ ...await original(), default: { get: async () => ({ data: { data: [] } }) } }));

function company() {
    return {
        name: 'Baltic Studio', website: 'https://example.test/', owner_id: 3,
        editor: {
            profile_revision: 10, description: 'Studio',
            profile: { legal_name: 'Studio LT', employee_count: 7, social_links: ['https://example.test/company'],
                translations: { lt: { tagline: 'Rytas' } }, privacy: { office_addresses: false } },
            contacts: [{ id: 8, value: 'info@example.test', kind: 'general_email' }],
            certifications: [{ id: 22, title: 'Systems', verification_status: 'verified' }],
        },
    };
}

describe('Company editor', () => {
    it('does not send defaults, options, immutable statuses or unchanged records', () => {
        const source = company();
        const form = initialValues(source);
        expect(companyPayload(form, source)).toEqual({ name: source.name, profile_revision: 10 });
        form.management.profile.translations.lt.tagline = 'Diena';
        form.management.certifications[0].title = 'Design';
        form.management.contacts = [];
        form.social_links = 'https://example.test/company\n https://example.test/team';
        form.website = '';
        expect(companyPayload(form, source)).toEqual({
            name: source.name, profile_revision: 10, website: null, contacts: [],
            translations: { lt: { tagline: 'Diena' } }, certifications: [{ id: 22, title: 'Design' }],
            social_links: ['https://example.test/company', 'https://example.test/team'],
        });
        expect(source).toEqual(company());
        const draft = initialValues();
        draft.owner_id = 4;
        draft.name = 'New';
        expect(companyPayload(draft)).toEqual({ name: 'New', owner_id: 4 });
    });

    it('binds the visible legal, geographic, and public-contact fields to the save request', async () => {
        const source = company();
        const view = mount(CompanyFields, {
            props: {
                modelValue: initialValues(source), errors: {},
                'onUpdate:modelValue': value => view.setProps({ modelValue: value }),
            },
            global: { plugins: [createPinia()] },
        });
        await flushPromises();
        expect(view.get('input[name="legal_name"]').element.value).toBe('Studio LT');
        await view.get('input[name="legal_name"]').setValue('Updated Studio');
        await view.get('input[name="employee_count"]').setValue('18');
        expect(view.find('[data-validation-field="country_code"]').exists()).toBe(true);
        const contact = view.findAll('details')[0];
        contact.element.open = true;
        await contact.trigger('toggle');
        await view.get('input[name="public_email"]').setValue('contact@example.test');
        expect(companyPayload(view.props('modelValue'), source)).toEqual({
            name: source.name, profile_revision: 10, legal_name: 'Updated Studio',
            employee_count: 18, public_email: 'contact@example.test',
        });
    });
});
