import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { ApiError } from '@/api/errors';
import * as routes from '@/generated/apiRoutes';
import JobDetailContent from '@/components/jobs/JobDetailContent.vue';
import english from '@/localization/locales/en.json';
import { seedInterfaceMessages } from '@/localization/messages';
import defaults from '../../database/data/pages/job-details.json';
import { phpCatalogs, phpFrontendEntries } from '../../tools/localization/catalogs.mjs';
import { admin, flushPromises, freshApp, mountApp } from './audiences/helpers';
import { deferred, makeJob, mountPage } from './helpers';

vi.mock('@/api/client', async (original) => ({
    ...await original(),
    default: { get: vi.fn(), patch: vi.fn() },
}));

const messages = { ...english, ...Object.fromEntries(phpFrontendEntries(phpCatalogs(process.cwd(), true).catalogs.en)) };
const layout = () => ({ revision: 5, sections: defaults.map(key => ({ key, visible: true })) });
const response = data => ({ data: { data } });
const open = async (data = layout()) => {
    api.get.mockImplementation(async url => response(url === routes.audienceAdminPageSectionsJobDetailsShow() ? data : []));
    const { wrapper } = await mountApp({ path: '/admin/page-sections', user: admin, attachTo: document.body });
    return wrapper.get('.admin-main');
};
const row = (editor, key) => editor.get('[data-section-key="' + key + '"]');
const preview = editor => editor.findAll('[data-test="section-preview"] button');

beforeEach(() => seedInterfaceMessages(messages));

describe('vacancy section composer', () => {
    it('renders only registered, populated slots once and keeps fixed content outside the saved order', async () => {
        const job = makeJob({ form: {
            responsibilities: ['Coordinate projects'], requirements: ['Mentoring'],
            benefits: ['Health insurance'], preferred_qualifications: [' '],
        } });
        const { wrapper } = await mountPage(JobDetailContent, { props: {
            job, showSectionNavigation: true, sectionOrder: ['description', 'requirements', 'requirements',
                'preferred', 'application', '../External.vue', 'constructor', '__proto__', 'benefits'],
        } });
        const headings = () => wrapper.findAll('h2').map(node => node.attributes('id'));
        expect(headings()).toEqual(['job-description', 'job-requirements', 'job-benefits']);
        expect(wrapper.findAll('nav a').map(link => link.attributes('href'))).toEqual(headings().map(id => '#' + id));
        expect(wrapper.text()).toContain('Health insurance');
        expect(wrapper.text()).not.toContain('Coordinate projects');
        await wrapper.setProps({ sectionOrder: [] });
        expect(headings()).toEqual(['job-description']);
        expect(wrapper.find('nav').exists()).toBe(false);
    });

    it('uses the seeded order for every populated slot and the same anchors for the table of contents', async () => {
        const job = makeJob({ form: {
            responsibilities: ['Plan releases'], requirements: ['Documentation'], preferred_qualifications: ['Mentoring'],
            certificates: ['First aid'], education_level: 'degree', languages: [{ language: 'en', level: 'C1' }],
            conditions: { contract_type: 'permanent', schedule: 'Monday to Friday' },
            benefits: ['Training'], work_format: 'hybrid', location: { city_name: 'Vilnius', country: 'LT' },
            hiring_process: 'Phone interview', contact: { name: 'Team' },
        } });
        const wrapper = mount(JobDetailContent, {
            props: { job, showSectionNavigation: true, companySectionTitle: 'Company', references: {} },
            slots: { company: '<section><h2 id="job-company">Company</h2></section>' },
            global: { plugins: freshApp(null).plugins },
        });
        const ids = ['job-description', ...defaults.map(key => key === 'languages' ? 'job-language-requirements' : 'job-' + key)];
        expect(wrapper.findAll('h2').map(node => node.attributes('id'))).toEqual(ids);
        expect(wrapper.findAll('nav a').map(link => link.attributes('href'))).toEqual(ids.map(id => '#' + id));
        expect(wrapper.get('[aria-labelledby="job-skills"]').text()).toContain('PHP');
        expect(wrapper.get('[aria-labelledby="job-certificates"]').text()).toContain('First aid');
        await wrapper.setProps({ sectionOrder: ['company', 'languages'] });
        expect(wrapper.findAll('h2').map(node => node.attributes('id'))).toEqual(['job-description', 'job-company', 'job-language-requirements']);
    });

    it('refuses an unrecognized admin layout before any unsupported sections can be saved', async () => {
        const invalid = layout();
        invalid.sections[0].key = 'application';
        const editor = await open(invalid);
        expect(editor.text()).toContain(messages['errors.genericFailure']);
        expect(editor.find('[data-section-key]').exists()).toBe(false);
        expect(api.patch).not.toHaveBeenCalled();
    });

    it('moves a focused section, updates the live preview, and returns focus to the matching checkbox', async () => {
        const editor = await open();
        const section = row(editor, 'requirements');
        const [up, down] = section.findAll('button');
        up.element.focus();
        await up.trigger('keydown', { key: 'ArrowRight' });
        expect(document.activeElement).toBe(down.element);
        await down.trigger('keydown', { key: 'Home' });
        expect(document.activeElement).toBe(up.element);
        const checkbox = section.get('input[type="checkbox"]');
        checkbox.element.focus();
        await checkbox.trigger('keydown', { key: 'ArrowUp', altKey: true });
        expect(editor.get('[data-section-key]').attributes('data-section-key')).toBe('requirements');
        expect(document.activeElement).toBe(checkbox.element);
        expect(checkbox.attributes('name')).toBe('sections.0.visible');
        expect(up.attributes('aria-disabled')).toBe('true');
        expect(preview(editor)[0].get('span.min-w-0').text()).toBe('Required qualifications');
        expect(editor.get('.settings-section-announcement').text()).toContain('Required qualifications');
        preview(editor)[0].element.focus();
        await preview(editor)[0].trigger('keydown', { key: 'ArrowDown' });
        expect(document.activeElement).toBe(preview(editor)[1].element);
        await preview(editor)[1].trigger('keydown', { key: 'ArrowUp' });
        expect(document.activeElement).toBe(preview(editor)[0].element);
        await preview(editor)[0].trigger('click');
        expect(document.activeElement).toBe(checkbox.element);
        await checkbox.setValue(false);
        expect(preview(editor).map(item => item.get('span.min-w-0').text())).not.toContain('Required qualifications');
        await editor.get('[data-test="settings-actions"] button').trigger('click');
        expect(preview(editor)[1].get('span.min-w-0').text()).toBe('Required qualifications');
        expect(checkbox.element.checked).toBe(true);
        expect(api.patch).not.toHaveBeenCalled();
    });

    it('can restore all hidden slots and undo the draft without publishing', async () => {
        const hidden = layout();
        for (const section of hidden.sections) section.visible = false;
        const editor = await open(hidden);
        const panel = editor.get('[data-test="section-preview"]');
        expect(preview(editor)).toHaveLength(1);
        await panel.get('button').trigger('click');
        expect(preview(editor)).toHaveLength(defaults.length);
        const undo = editor.findAll('[data-test="settings-actions"] button').find(button => button.text() === messages['editor.undo']);
        await undo.trigger('click');
        expect(panel.find('[role="toolbar"]').exists()).toBe(false);
        expect(api.patch).not.toHaveBeenCalled();
    });

    async function publish(editor) {
        const sent = api.patch.mock.calls.length;
        await editor.get('form').trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledTimes(sent);
        document.querySelector('dialog[role="alertdialog"] footer button:last-child').click();
        await flushPromises();
    }

    it('focuses the invalid visibility field without losing the selection and clears the error after correction', async () => {
        const editor = await open();
        const field = row(editor, 'requirements').get('input');
        await field.setValue(false);
        api.patch.mockRejectedValueOnce(new ApiError('http', 422, undefined, undefined, undefined,
            { 'sections.1.visible': ['Review this visibility change.'] }));
        await publish(editor);
        expect(document.activeElement).toBe(field.element);
        expect(field.element.checked).toBe(false);
        expect(field.attributes('aria-invalid')).toBe('true');
        await field.setValue(true);
        expect(editor.text()).not.toContain('Review this visibility change.');
        expect(field.attributes('aria-invalid')).toBeUndefined();
    });

    it('locks the draft during publication and reuses the saved revision without leaking UI metadata', async () => {
        const editor = await open();
        const request = deferred();
        api.patch.mockReturnValueOnce(request.promise);
        const section = row(editor, 'requirements');
        await section.findAll('button')[0].trigger('click');
        await section.get('input').setValue(false);
        await publish(editor);
        const saved = layout();
        saved.sections.splice(0, 2, { key: 'requirements', visible: false }, saved.sections[0]);
        expect(api.patch).toHaveBeenCalledWith(routes.audienceAdminPageSectionsJobDetailsUpdate(), saved, expect.anything());
        expect(section.get('input').element.disabled).toBe(true);
        expect(section.get('button').element.disabled).toBe(true);
        expect(editor.text()).not.toContain(messages['platform_sections.published']);
        request.resolve(response({ ...saved, revision: 6 }));
        await flushPromises();
        expect(editor.text()).toContain(messages['platform_sections.published']);
        await editor.get('[data-test="settings-actions"] button').trigger('click');
        api.patch.mockRejectedValueOnce(new ApiError('http', 409));
        await publish(editor);
        expect(api.patch).toHaveBeenLastCalledWith(routes.audienceAdminPageSectionsJobDetailsUpdate(),
            { ...layout(), revision: 6 }, expect.anything());
        expect(section.get('input').element.checked).toBe(true);
        expect(editor.text()).toContain(messages['admin.settings.conflict']);
        await editor.get('form').trigger('submit');
        expect(api.patch).toHaveBeenCalledTimes(2);
    });
});
