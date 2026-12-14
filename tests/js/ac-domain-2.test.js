import { describe, expect, it } from 'vitest';
import { h, reactive, ref } from 'vue';
import CandidateFields from '@/components/candidates/CandidateFields.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import FaqQuestionsEditor from '@/modules/admin/components/FaqQuestionsEditor.vue';
import FaqDirectory from '@/modules/admin/components/faq/FaqDirectory.vue';
import GeographyEditorFields from '@/modules/geography/components/GeographyEditorFields.vue';
import FaqQuestions from '@/modules/public/components/FaqQuestions.vue';
import { readFaq, writeFaq } from '@/modules/public/content/faq';
import { flushPromises, mountPage } from './helpers';

const rows = [
    { category: 'Résumé', question: 'Where is my CV?', answer: 'Open your library.' },
    { category: 'Interviews', question: 'When is my meeting?', answer: 'Check the calendar.' },
    { category: 'Interviews', question: 'How do I reschedule?', answer: 'Propose another date.' },
];

async function edit(component, props, model = 'modelValue') {
    const { wrapper } = await mountPage(component, {
        attachTo: document.body,
        props: {
            ...props,
            ['onUpdate:' + model]: value => wrapper.setProps({ [model]: value }),
        },
    });
    expect(wrapper.find('datalist').exists()).toBe(false);
    return wrapper;
}

async function optionsFor(input, query) {
    expect(input.attributes('role')).toBe('combobox');
    input.element.focus();
    await input.setValue(query);
    await flushPromises();
    const list = document.getElementById(input.attributes('aria-controls'));
    expect(list?.getAttribute('role')).toBe('listbox');
    return [...list.querySelectorAll('[role="option"]')];
}

async function choose(input, query, expected) {
    const options = await optionsFor(input, query);
    expect(options).toHaveLength(1);
    expect(options[0].textContent).toContain(expected);
    options[0].click();
    await flushPromises();
    expect(input.element.value).toBe(expected);
    expect(input.attributes('aria-expanded')).toBe('false');
}

describe('text suggestions in account and editorial forms', () => {
    it('keeps the original field name, validation and free text for a suggested candidate field', async () => {
        const wrapper = await edit(CandidateFields, {
            fields: [
                { key: 'title', label: 'Job title', suggestions: [{ value: 'Project manager' }], maxlength: 60, required: true },
                { key: 'phone', label: 'Phone', type: 'tel' },
            ],
            modelValue: { title: '', phone: '' },
        });
        const title = wrapper.get('input[name="title"]');
        expect(title.element.required).toBe(true);
        expect(title.element.maxLength).toBe(60);
        await choose(title, 'pro', 'Project manager');
        expect(wrapper.props('modelValue').title).toBe('Project manager');
        await title.setValue('Team coordinator');
        expect(wrapper.props('modelValue')).toEqual({ title: 'Team coordinator', phone: '' });
        await wrapper.setProps({ readonly: true, errors: { title: ['Check this title.'] } });
        expect(title.element.readOnly).toBe(true);
        expect(title.attributes('aria-invalid')).toBe('true');
        expect(wrapper.get('input[name="phone"]').attributes('type')).toBe('tel');
    });

    it('uses the timezone text in the city editor and preserves manual IANA entries and numeric coordinates', async () => {
        const city = reactive({ timezone: '', latitude: 54.69 });
        const wrapper = await edit(GeographyEditorFields, { kind: 'city', errors: {}, initial: {}, modelValue: city });
        const timezone = wrapper.get('input[name="timezone"]');
        await choose(timezone, 'vilnius', 'Europe/Vilnius');
        expect(city.timezone).toBe('Europe/Vilnius');
        await timezone.setValue('Europe/Kyiv');
        expect(city).toEqual({ timezone: 'Europe/Kyiv', latitude: 54.69 });
        await wrapper.setProps({ busy: true });
        expect(timezone.element.disabled).toBe(true);
        await wrapper.setProps({ kind: 'region' });
        expect(wrapper.find('input[name="timezone"]').exists()).toBe(false);
    });

    it('can reuse an existing category or write a new one without altering other questions', async () => {
        const wrapper = await edit(FaqQuestionsEditor, { modelValue: writeFaq(rows), locale: 'en', disabled: false });
        const category = wrapper.get('#faq-current-category');
        await choose(category, 'inter', 'Interviews');
        expect(readFaq(wrapper.props('modelValue'))[0].category).toBe('Interviews');
        await category.setValue('New category');
        expect(readFaq(wrapper.props('modelValue'))).toEqual([{ ...rows[0], category: 'New category' }, ...rows.slice(1)]);
        expect(category.attributes('lang')).toBe('en');
    });

    it('dismisses suggestions inside a modal before the keyboard can close its FAQ editor', async () => {
        const open = ref(true);
        const model = ref(writeFaq(rows));
        const { wrapper } = await mountPage({
            render: () => h(UiModal, { open: open.value, title: 'FAQ', onClose: () => { open.value = false; } }, {
                default: () => h(FaqQuestionsEditor, {
                    locale: 'en', disabled: false, modelValue: model.value,
                    'onUpdate:modelValue': value => { model.value = value; },
                }),
            }),
        }, { attachTo: document.body });
        const category = wrapper.getComponent(FaqQuestionsEditor).get('#faq-current-category');
        const [suggestion] = await optionsFor(category, 'inter');
        const dialog = category.element.closest('dialog[open]');
        expect(dialog).not.toBeNull();
        expect(suggestion.closest('dialog[open]')).toBe(dialog);
        await category.trigger('keydown', { key: 'Escape' });
        await flushPromises();
        expect(category.attributes('aria-expanded')).toBe('false');
        expect(open.value).toBe(true);
        expect(document.activeElement).toBe(category.element);
        expect(readFaq(model.value)[0].category).toBe('inter');
        await category.trigger('keydown', { key: 'ArrowDown' });
        await category.trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(readFaq(model.value)[0].category).toBe('Interviews');
        expect(open.value).toBe(true);
    });

    it('finds an answer by its body, expands it after selection and keeps earlier answers expanded', async () => {
        const wrapper = await edit(FaqQuestions, {
            expanded: ['0'], entry: { locale: 'en', body_document: writeFaq(rows) },
        }, 'expanded');
        const input = wrapper.get('#faq-query');
        await choose(input, 'calendar', rows[1].question);
        expect(wrapper.get('.ui-accordion-trigger').attributes('aria-expanded')).toBe('true');
        expect(wrapper.props('expanded')).toEqual(['0', '1']);
        await input.setValue('resume library');
        expect(wrapper.get('.ui-accordion-trigger').text()).toContain(rows[0].question);
        await input.setValue('');
        expect(wrapper.findAll('.ui-accordion-trigger')).toHaveLength(rows.length);
    });

    it('scopes admin suggestions to the filtered category and keeps the original edit index', async () => {
        const wrapper = await edit(FaqDirectory, { rows, locale: 'fr', busy: false });
        await wrapper.get('#admin-faq-category').setValue('group:Interviews');
        const input = wrapper.get('#admin-faq-search');
        expect(input.attributes('lang')).toBe('fr');
        await choose(input, 'my', rows[1].question);
        await wrapper.get('.faq-admin-row button').trigger('click');
        expect(wrapper.emitted('edit')).toEqual([[1, 'edit']]);
    });
});
