import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import * as routes from '@/generated/apiRoutes';
import english from '@/localization/locales/en.json';
import { seedInterfaceMessages } from '@/localization/messages';
import { phpCatalogs, phpFrontendEntries } from '../../../../../tools/localization/catalogs.mjs';
import { TranslationPermission } from '@/generated/enums';
import { admin, flushPromises, mountApp } from '../../../../../tests/js/audiences/helpers';
import defaults from '../../../../../database/data/pages/job-details.json';
import lightTheme from '../../../../../database/data/design/light-theme.json';
import { defaultTypography, roles } from '@/modules/settings/components/themeFields';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), put: vi.fn(), patch: vi.fn() },
}));

const messages = { ...english, ...Object.fromEntries(phpFrontendEntries(phpCatalogs(process.cwd(), true).catalogs.en)) };
beforeEach(() => seedInterfaceMessages(messages));

const ok = (data, meta) => Promise.resolve({ data: { data, meta } });
function respond(endpoint, data) {
    api.get.mockImplementation(path => ok(path === endpoint ? data : []));
}

describe('admin panel integration', () => {
    it('keeps focus on a moved section and publishes the new order and visibility', async () => {
        const sections = defaults.map(key => ({ key, visible: true }));
        respond(routes.audienceAdminPageSectionsJobDetailsShow(), { revision: 3, sections });
        api.patch.mockImplementation((_, payload) => ok({ ...payload, revision: 4 }));
        const { wrapper } = await mountApp({ path: '/admin/page-sections', user: admin, attachTo: document.body });
        const section = wrapper.get('[data-section-key="requirements"]');
        const up = section.findAll('button')[0];
        await up.trigger('click');
        await flushPromises();
        expect(document.activeElement === up.element).toBe(true);
        expect(wrapper.get('[data-section-key]').attributes('data-section-key')).toBe('requirements');
        await section.get('input[type="checkbox"]').setValue(false);
        await wrapper.get('.admin-main form').trigger('submit');
        await flushPromises();
        expect(api.patch).not.toHaveBeenCalled();
        document.querySelector('dialog[role="alertdialog"] footer button:last-child').click();
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith(routes.audienceAdminPageSectionsJobDetailsUpdate(), {
            revision: 3, sections: [{ key: 'requirements', visible: false }, sections[0], ...sections.slice(2)],
        }, expect.objectContaining({ signal: expect.any(AbortSignal) }));
    });

    it('keeps edited theme tokens and typography in the preview and draft submission', async () => {
        const tokens = Object.fromEntries(roles.map(role => [role, lightTheme[role]]));
        const workspace = { revision: 2, tokens, typography: defaultTypography, publication: null, history: [], history_page: 1, history_has_next: false };
        respond(routes.audienceAdminThemesShow(), workspace);
        api.patch.mockImplementation((_, payload) => ok({ ...workspace, ...payload, revision: 3 }));
        const { wrapper } = await mountApp({ path: '/admin/themes', user: admin });
        const form = wrapper.get('.admin-main form');
        await form.get('input[name="tokens.primary"]').setValue('#154BA8');
        await form.get('input[name="typography.body_text"]').setValue('110');
        expect(form.get('input[type="color"]').element.value).toBe('#154ba8');
        const previewId = wrapper.get('[data-test="theme-preview"]').attributes('id');
        const css = document.adoptedStyleSheets.flatMap(sheet => [...sheet.cssRules]).find(rule => rule.selectorText === '#' + CSS.escape(previewId));
        expect(css.style.getPropertyValue('--ui-color-primary')).toBe('#154BA8');
        expect(css.style.getPropertyValue('--ui-font-body')).toContain('1.1');
        await form.trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith(routes.audienceAdminThemesUpdate(), {
            revision: 2, tokens: { ...tokens, primary: '#154BA8' }, typography: { ...defaultTypography, body_text: 110 },
        }, undefined);
    });

    it('limits dataset links to the current administrator and renders missing keys', async () => {
        const dataset = { version: null, expected: 2, present: 1, missing_count: 1, missing_keys: ['fixture.missing'] };
        respond(routes.audienceAdminPlatformQualityShow(), {
            observed_at: '2026-01-05T15:00:00Z', latest_report: null,
            datasets: [{ ...dataset, code: 'settings' }, { ...dataset, code: 'languages' }],
        });
        const user = { ...admin, abilities: ['admin.quality', 'admin.settings'] };
        const { wrapper } = await mountApp({ path: '/admin/platform-quality', user });
        const panel = wrapper.get('[data-test="settings-section"]');
        expect(panel.get('details code').text()).toBe('fixture.missing');
        expect(panel.get('a').attributes('href')).toBe('/admin/settings');
        expect(panel.find('a[href="/admin/languages"]').exists()).toBe(false);
    });

    it('submits the translator account, chosen locales and domains under the correct permission', async () => {
        api.get.mockImplementation(path => {
            if (path === routes.audienceAdminUsersIndex()) return ok([{ id: 72, name: 'Translator' }], { last_page: 1 });
            return ok(path === routes.audienceAdminLanguagesIndex() ? [{ code: 'lt', name: 'Lithuanian' }, { code: 'en', name: 'English' }] : []);
        });
        api.put.mockImplementation(() => ok({}));
        const { wrapper } = await mountApp({ path: '/admin/languages', user: admin });
        const grant = wrapper.get('details form');
        await grant.get('input[role="combobox"]').setValue('Trans');
        await vi.waitFor(() => expect(grant.get('[role="option"]').text()).toBe('Translator'));
        await grant.get('[role="option"]').trigger('click');
        expect(new FormData(grant.element).get('user_id')).toBe('72');
        await grant.get('#grant-locales-en').setValue(true);
        await grant.get('#grant-locales-lt').setValue(true);
        await grant.get('#grant-locales-en').setValue(false);
        await grant.get('#grant-domains-frontend').setValue(true);
        await grant.trigger('submit');
        await flushPromises();
        expect(api.put).not.toHaveBeenCalled();
        document.querySelector('dialog[role="alertdialog"] footer button:last-child').click();
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith(routes.audienceAdminTranslationGrantsUpdate(72), { locales: ['lt'], domains: ['frontend'] }, undefined);
        expect(grant.get('p[role="status"]').text()).toBe(messages['translations.settings.access_saved']);
        wrapper.unmount();
        const limited = await mountApp({ path: '/admin/languages', user: { ...admin, abilities: [TranslationPermission.ManageLanguages] } });
        expect(limited.wrapper.find('input[name="user_id"]').exists()).toBe(false);
        expect(limited.wrapper.get('.admin-main').text()).toContain('Lithuanian');
    });

    it('returns focus to the success notice after resolving a message', async () => {
        const message = { id: 21, name: 'Fixture', email: 'fixture@example.com', message: 'A question', resolved_at: null };
        let open = true;
        api.get.mockImplementation(path => path === routes.audienceAdminContactMessagesIndex()
            ? ok(open ? [message] : [], { current_page: 1, last_page: 1 }) : ok([]));
        api.patch.mockImplementation(() => {
            open = false;
            return ok({ ...message, resolved_at: '2026-01-05T15:00:00Z' });
        });
        const { wrapper } = await mountApp({ path: '/admin/contact-messages', user: admin, attachTo: document.body });
        await wrapper.get('.admin-main article button').trigger('click');
        await vi.waitFor(() => {
            const notice = wrapper.get('.admin-main [tabindex="-1"] > [role="status"]');
            expect(notice.text()).toContain(messages['admin.contact.resolveSuccess']);
            expect(document.activeElement === notice.element.parentElement).toBe(true);
        });
        expect(api.patch).toHaveBeenCalledWith(routes.audienceAdminContactMessagesResolve(21), undefined, expect.any(Object));
        expect(wrapper.find('.admin-main article').exists()).toBe(false);
    });
});
