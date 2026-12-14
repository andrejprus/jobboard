import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import { flushPromises, mountApp, USERS } from '../../../../../tests/js/audiences/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

const base = '/v1/candidate';
const person = {
    name: 'Account name',
    email: 'account@example.test',
    profile: { first_name: 'Asta', last_name: 'Jonaitė', headline: 'Backend engineer', contact_email: 'work@example.test', city: 'Vilnius', country: 'Lithuania' },
    job_search_status: 'open_to_offers', skills: [], completion: { percent: 40, missing: [] },
};
const work = [
    { id: 2, type: 'work', details: { company_name: 'Orbit', job_title: 'Lead developer', start_date: '2025-01-01', currently_working: true } },
    { id: 1, type: 'work', details: { company_name: 'Studio', job_title: 'Backend developer', start_date: '2022-01-01', end_date: '2024-12-01' } },
];

function resources(url) {
    if (url === `${base}/profile`) return Promise.resolve({ data: { data: person } });
    if (url === `${base}/profile/entries`) return Promise.resolve({ data: { data: work, meta: { current_page: 1, last_page: 1 } } });
    return Promise.resolve({ data: { data: [] } });
}

describe('professional profile editors', () => {
    it('updates the signed-in avatar after removing a profile photo', async () => {
        const avatar = '/api/v1/candidate/profile/avatar';
        const user = { ...USERS.candidate, avatar, avatar_url: avatar };
        const account = { ...person, id: user.id };
        api.get.mockImplementation(async (url) => url === `${base}/profile`
            ? { data: { data: { ...account, profile: { ...account.profile, avatar } } } } : resources(url));
        api.delete.mockResolvedValue({ data: { data: account } });
        const { wrapper, auth } = await mountApp({ path: '/candidate/profile', user });
        const summary = wrapper.get('[aria-labelledby="candidate-profile-name"]');
        expect(summary.get('img').attributes('src')).toContain(avatar);
        expect(wrapper.get('[role=img][aria-label="Your profile photo"]').find('img').exists()).toBe(true);

        await wrapper.findAll('button').find((item) => item.text() === 'Remove photo').trigger('click');
        await flushPromises();

        expect(api.delete).not.toHaveBeenCalled();
        document.querySelector('[role=alertdialog] footer button:last-child').click();
        await flushPromises();

        expect(api.delete).toHaveBeenCalledWith(`${base}/profile/avatar`, undefined);
        expect(summary.find('img').exists()).toBe(false);
        expect(auth.user.avatar_url).toBeNull();
        expect(auth.user.avatar).toBeNull();
    });

    it('saves identity separately from verified account information', async () => {
        api.get.mockImplementation(resources);
        api.patch.mockResolvedValue({ data: { data: { ...person, profile: { ...person.profile, first_name: 'Aistė' } } } });
        const { wrapper, router } = await mountApp({ path: '/candidate/profile', user: USERS.candidate });

        const firstName = wrapper.get('input[name=first_name]');
        expect(firstName.element.value).toBe('Asta');
        const summary = wrapper.get('[aria-labelledby="candidate-profile-name"]');
        expect(summary.text()).toContain('Asta Jonaitė');
        expect(summary.text()).toContain('Vilnius, Lithuania');
        expect(summary.text()).toContain('Open to offers');
        expect(summary.get('progress').attributes('value')).toBe('40');
        expect(summary.text()).not.toContain('work@example.test');
        expect(wrapper.find('input[name=contact_email]').exists()).toBe(false);
        await firstName.setValue('Aistė');
        await wrapper.findAll('form').at(-1).trigger('submit');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith(`${base}/profile`, { first_name: 'Aistė' }, undefined);
        expect(wrapper.text()).toContain('Profile saved.');
        expect(summary.text()).toContain('Aistė Jonaitė');
        await router.push('/candidate/profile?section=contact');
        await flushPromises();
        expect(wrapper.get('input[name=contact_email]').element.value).toBe('work@example.test');
        expect(wrapper.text()).toContain('account@example.test');
        expect(wrapper.find('input[name=first_name]').exists()).toBe(false);
    });

    it('adds and saves professional links beyond the previous selection count', async () => {
        const links = Array.from({ length: 10 }, (_, index) => 'https://example.test/work/' + index);
        const account = (values) => ({ ...person, profile: { ...person.profile, additional_professional_links: values } });
        const extra = 'https://example.test/work/next';
        const updated = [...links, extra];
        api.get.mockImplementation(async (url) => url === base + '/profile'
            ? { data: { data: account(links) } } : resources(url));
        api.patch.mockResolvedValue({ data: { data: account(updated) } });
        const { wrapper } = await mountApp({ path: '/candidate/profile?section=contact', user: USERS.candidate });
        const input = wrapper.get('input[data-tag-input]');
        await input.setValue(extra);
        await input.trigger('keydown', { key: 'Enter' });
        await wrapper.findAll('form').at(-1).trigger('submit');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith(base + '/profile', { additional_professional_links: updated }, undefined);
        await wrapper.get('form .form-chip-list + button').trigger('click');
        expect(wrapper.findAll('form .form-chip').map((chip) => chip.get('span').text())).toEqual(updated);
    });

    it('uses the language code for the flag while retaining localized and legacy names', async () => {
        const records = [
            { id: 8, type: 'language', details: { language_code: 'lt', language: 'Lietuvių' }, catalog_labels: { language_code: 'Lithuanian' } },
            { id: 9, type: 'language', details: { language: 'British Sign Language' } },
        ];
        api.get.mockImplementation(async url => url === base + '/profile/entries'
            ? { data: { data: records, meta: { current_page: 1, last_page: 1 } } } : resources(url));
        const { wrapper } = await mountApp({ path: '/candidate/profile?section=language', user: USERS.candidate });
        const titles = wrapper.findAll('.candidate-record-card h3');
        expect(titles.map((title) => title.text())).toEqual(['Lithuanian', 'British Sign Language']);
        expect(titles[0].get('img.ui-country-flag').attributes('src')).toMatch(/\/lt\.svg$/);
        expect(titles[1].find('img.ui-country-flag').exists()).toBe(false);
    });

    it('moves focus into the named work editor and back to the same entry on cancel', async () => {
        api.get.mockImplementation(resources);
        const { wrapper } = await mountApp({ path: '/candidate/profile?section=work', user: USERS.candidate, attachTo: document.body });
        try {
            const item = wrapper.get('#candidate-work-1');
            const trigger = item.findAll('button').find((button) => button.text() === 'Edit');
            expect(trigger.attributes('aria-describedby')).toBe(item.get('h3').attributes('id'));
            trigger.element.focus();
            await trigger.trigger('click');
            await flushPromises();

            const form = wrapper.get('form[aria-labelledby]');
            expect(document.activeElement.id).toBe(form.attributes('aria-labelledby'));
            expect(form.element.contains(document.activeElement)).toBe(true);
            await form.findAll('button').find((button) => button.text() === 'Cancel').trigger('click');
            await flushPromises();
            expect(wrapper.find('form[aria-labelledby]').exists()).toBe(false);
            expect(document.activeElement).toBe(trigger.element);
        } finally {
            wrapper.unmount();
        }
    });

    it('reorders real work entries and clears the end date for a current position', async () => {
        api.get.mockImplementation(resources);
        api.put.mockResolvedValue({ data: { data: { saved: true } } });
        api.patch.mockResolvedValue({ data: { data: work[1] } });
        const { wrapper } = await mountApp({ path: '/candidate/profile?section=work', user: USERS.candidate });
        const item = () => wrapper.findAll('ol li').find((row) => row.text().includes('Backend developer'));

        await item().findAll('button').find((button) => button.text() === 'Move up').trigger('click');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith(`${base}/profile/experience/order`, { ids: [1, 2] }, undefined);

        await item().findAll('button').find((button) => button.text() === 'Edit').trigger('click');
        expect(wrapper.get('input[name=end_date]').element.value).toBe('2024-12-01');
        await wrapper.get('input[name=currently_working]').setValue(true);
        expect(wrapper.find('input[name=end_date]').exists()).toBe(false);
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(api.patch).toHaveBeenCalledWith(`${base}/profile/entries/1`, { data: expect.objectContaining({ currently_working: true, end_date: null }) }, undefined);
    });

    it('keeps the rich-text editor for previously formatted work achievements', async () => {
        const document = { type: 'doc', content: [{
            type: 'paragraph', content: [{ type: 'text', text: 'Led the release', marks: [{ type: 'bold' }] }],
        }] };
        const record = { ...work[0], details: { ...work[0].details, achievements: 'Led the release', achievements_document: document } };
        api.get.mockImplementation(async (url) => url === `${base}/profile/entries`
            ? { data: { data: [record], meta: { current_page: 1, last_page: 1 } } } : resources(url));
        api.patch.mockResolvedValue({ data: { data: record } });
        const { wrapper } = await mountApp({ path: '/candidate/profile?section=work', user: USERS.candidate });
        await wrapper.get('#candidate-work-2').findAll('button').find((item) => item.text() === 'Edit').trigger('click');
        await flushPromises();
        expect(wrapper.get('#candidate-entry-achievements').get('strong').text()).toBe('Led the release');
        expect(wrapper.find('#candidate-entry-achievement_items').exists()).toBe(false);
        await wrapper.get('input[name=job_title]').setValue('Staff developer');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith(`${base}/profile/entries/2`, { data: expect.objectContaining({ achievements_document: document }) }, undefined);
    });

    it('uses the dedicated portfolio editor and submits selected attachment data', async () => {
        api.get.mockImplementation(async (url) => url === `${base}/profile/entries`
            ? { data: { data: [], meta: { current_page: 1, last_page: 1 } } } : resources(url));
        api.post.mockResolvedValue({ data: { data: { id: 20 } } });
        const { wrapper } = await mountApp({ path: '/candidate/profile?section=portfolio', user: USERS.candidate });
        await wrapper.findAll('button').find((button) => button.text() === 'Add project').trigger('click');
        await wrapper.get('input[name=title]').setValue('Hiring workspace');
        const attachment = new File(['%PDF'], 'review.pdf', { type: 'application/pdf' });
        const input = wrapper.get('input[name=attachments]');
        Object.defineProperty(input.element, 'files', { configurable: true, value: [attachment] });
        await input.trigger('change');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        const payload = api.post.mock.calls.at(-1)[1];
        expect(api.post.mock.calls.at(-1)[0]).toBe(`${base}/profile/entries`);
        expect(payload.get('type')).toBe('portfolio');
        expect(payload.get('data[attachments][0]').name).toBe('review.pdf');
        expect(JSON.parse(payload.get('data_json'))).toMatchObject({ title: 'Hiring workspace', visibility: 'private' });
    });
    it('updates just the photograph of an existing project and preserves the rest of the draft', async () => {
        const record = { id: 8, type: 'portfolio', details: { title: 'Existing project', visibility: 'private' },
            assets: [{ id: 'existing', name: 'previous.webp', kind: 'image', url: '/photo' }] };
        const revised = { ...record, assets: [{ id: 'latest', name: 'new.webp', kind: 'image', url: '/new-photo' }] };
        api.get.mockImplementation(async url => url === `${base}/profile/entries`
            ? { data: { data: [record], meta: { current_page: 1, last_page: 1 } } } : resources(url));
        api.post.mockResolvedValue({ data: { data: revised } });
        const { wrapper } = await mountApp({ path: '/candidate/profile?section=portfolio', user: USERS.candidate });
        await wrapper.findAll('button').find(button => button.text() === 'Edit').trigger('click');
        const title = wrapper.get('input[name=title]');
        await title.setValue('Unsaved new title');
        const image = new File(['image'], 'new.webp', { type: 'image/webp' });
        wrapper.getComponent({ name: 'FormImageUpload' }).vm.$emit('ready', image);
        await flushPromises();

        const [endpoint, request] = api.post.mock.calls.at(-1);
        expect(endpoint).toBe(`${base}/profile/entries/8`);
        expect(request.get('_method')).toBe('PATCH');
        expect(request.get('data[image]').name).toBe('new.webp');
        expect(JSON.parse(request.get('data_json'))).toEqual({});
        expect(title.element.value).toBe('Unsaved new title');
        const remove = wrapper.get('#candidate-entry-assets input[type=checkbox]');
        await remove.setValue(true);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(api.patch).not.toHaveBeenCalled();
        document.querySelector('[role=alertdialog] footer button:last-child').click();
        await flushPromises();
        expect(api.patch).toHaveBeenCalledWith(endpoint,
            { data: expect.objectContaining({ title: 'Unsaved new title', remove_asset_ids: ['latest'] }) }, undefined);
    });

});
