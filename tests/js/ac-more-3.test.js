import { describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import api from '@/api/client';
import FormAutocomplete from '@/components/forms/FormAutocomplete.vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import english from '@/localization/locales/en.json';
import lithuanian from '@/localization/locales/lt.json';
import { useLanguageStore } from '@/stores/language';
import { mountApp, USERS } from './audiences/helpers';
import { deferred, flushPromises, mountPage, networkError } from './helpers';

async function field(props) {
    const { wrapper, pinia } = await mountPage(FormAutocomplete, {
        attachTo: document.body,
        props: {
            name: 'q', type: 'search', modelValue: '', 'aria-label': 'Search', ...props,
            'onUpdate:modelValue': value => wrapper.setProps({ modelValue: value }),
        },
    });
    const input = wrapper.get('input[role="combobox"]');
    input.element.focus();
    const list = () => document.getElementById(input.attributes('aria-controls'));
    const status = () => list()?.querySelector('[role="status"]')?.textContent.trim();
    const active = () => document.getElementById(input.attributes('aria-activedescendant'));
    const key = async (name, init = {}) => {
        const event = new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true, ...init });
        input.element.dispatchEvent(event);
        await nextTick();
        return event.defaultPrevented;
    };
    return { wrapper, input, key, list, status, active, language: useLanguageStore(pinia) };
}

async function remoteField() {
    const requests = [];
    const control = await field({
        loadSuggestions(query, signal) {
            const request = deferred();
            requests.push({ ...request, query, signal });
            return request.promise;
        },
    });
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    const debounce = () => vi.advanceTimersByTimeAsync(searchDebounceMs);
    return { ...control, requests, debounce };
}

describe('autocomplete request lifetime', () => {
    it('retries in the new language and ignores a late failure while the replacement is still loading', async ({ onTestFinished }) => {
        const { wrapper, input, language, status, requests, debounce, key } = await remoteField();
        const changeLocale = (locale, entries) => language.prime({
            languages: [{ code: locale }], translations: { locale, groups: ['common', 'components'], entries },
        });
        onTestFinished(() => changeLocale('en', english));
        const text = '  Šiauliai + C++  ';
        await input.setValue(text);
        await debounce();
        expect(status()).toBe(english['common.ui.loading']);
        changeLocale('lt', lithuanian);
        await nextTick();
        expect(requests[0].signal.aborted).toBe(true);
        await debounce();
        expect(requests.map(request => request.query)).toEqual([text.trim(), text.trim()]);
        requests[0].reject(networkError());
        await flushPromises();
        expect(status()).toBe(lithuanian['common.ui.loading']);
        expect(input.attributes('aria-busy')).toBe('true');
        requests[1].reject(networkError());
        await flushPromises();
        expect(status()).toBe(lithuanian['common.reference.unavailable']);
        expect(input.attributes('aria-busy')).not.toBe('true');
        expect(await key('Enter')).toBe(false);
        expect(wrapper.emitted('submitText')).toHaveLength(1);
        expect(wrapper.emitted('select')).toBeUndefined();
        expect(wrapper.props('modelValue')).toBe(text);
        expect(input.element.value).toBe(text);
    });

    it('keeps a fresh empty response after dismissing and reopening the same search', async () => {
        const { input, list, key, status, requests, debounce } = await remoteField();
        await input.setValue('Vilnius');
        await debounce();
        expect(await key('Escape')).toBe(true);
        expect(requests[0].signal.aborted).toBe(true);
        expect(list()).toBeNull();
        await input.trigger('click');
        await debounce();
        expect(requests[1].signal.aborted).toBe(false);
        requests[1].resolve([]);
        await flushPromises();
        expect(status()).toBe(english['components.ui.no-matching-options']);
        requests[0].reject(networkError());
        await flushPromises();
        expect(status()).toBe(english['components.ui.no-matching-options']);
        expect(input.element.value).toBe('Vilnius');
    });

    it('cancels the timer, the cleared request and the unmounted request independently', async () => {
        const { wrapper, input, list, status, requests, debounce, key } = await remoteField();
        await input.setValue('XY');
        expect(await key('Tab', { shiftKey: true })).toBe(false);
        await debounce();
        expect(requests).toHaveLength(0);
        await input.setValue('XYZ');
        await debounce();
        await flushPromises();
        await wrapper.get('[data-input-action="clear"]').trigger('click');
        expect(requests[0].signal.aborted).toBe(true);
        expect(list()).toBeNull();
        expect(document.activeElement).toBe(input.element);
        expect(wrapper.props('modelValue')).toBe('');
        await input.setValue('New');
        await debounce();
        requests[0].resolve(['XYZ']);
        await flushPromises();
        expect(status()).toBe(english['common.ui.loading']);
        expect(list().textContent).not.toContain('XYZ');
        expect(input.element.value).toBe('New');
        wrapper.unmount();
        expect(requests[1].signal.aborted).toBe(true);
        requests[1].reject(networkError());
        await flushPromises();
        expect(document.querySelector('.form-autocomplete-panel')).toBeNull();
    });
});

describe('autocomplete keyboard editing', () => {
    it('returns to free text when moving the caret with the keyboard or pointer', async () => {
        const { wrapper, input, key, active } = await field({ suggestions: ['UX researcher'] });
        await input.setValue('UX');
        await flushPromises();
        for (const action of ['ArrowLeft', 'ArrowRight', 'Home', 'End', 'click']) {
            await key('ArrowDown');
            expect(active()?.textContent.trim()).toBe('UX researcher');
            if (action === 'click') {
                await input.trigger('pointerdown');
                await input.trigger('click');
            } else expect(await key(action)).toBe(false);
            expect(active(), action).toBeNull();
        }
        expect(await key('Enter')).toBe(false);
        expect(wrapper.emitted('select')).toBeUndefined();
        expect(wrapper.emitted('submitText')).toHaveLength(1);
        expect(input.element.value).toBe('UX');
    });

    it('opens and dismisses with Alt without accepting a selection or blocking text selection', async () => {
        const { wrapper, input, key, active } = await field({ modelValue: 'UX', suggestions: ['UX researcher'] });
        expect(await key('ArrowDown', { altKey: true })).toBe(true);
        await flushPromises();
        expect(input.attributes('aria-expanded')).toBe('true');
        expect(active()).toBeNull();
        await key('ArrowDown');
        expect(active()?.textContent.trim()).toBe('UX researcher');
        expect(await key('ArrowDown', { shiftKey: true })).toBe(false);
        expect(active()).toBeNull();
        await key('ArrowDown');
        expect(active()?.textContent.trim()).toBe('UX researcher');
        expect(await key('ArrowUp', { altKey: true })).toBe(true);
        expect(input.attributes('aria-expanded')).toBe('false');
        expect(wrapper.emitted('select')).toBeUndefined();
        expect(input.element.value).toBe('UX');
    });

    it('leaves IME confirmation and legacy key code 229 to the keyboard', async () => {
        const { wrapper, input, key } = await field({ suggestions: ['東京駅'] });
        await input.setValue('東');
        await key('ArrowDown');
        expect(await key('Enter', { keyCode: 229 })).toBe(false);
        await input.trigger('compositionstart');
        input.element.value = '東京';
        await input.trigger('input', { isComposing: true });
        expect(await key('ArrowDown', { isComposing: true })).toBe(false);
        expect(await key('Enter', { isComposing: true })).toBe(false);
        expect(wrapper.emitted('submitText')).toBeUndefined();
        expect(wrapper.emitted('select')).toBeUndefined();
        await input.trigger('compositionend');
        await flushPromises();
        expect(wrapper.props('modelValue')).toBe('東京');
        expect(await key('Enter')).toBe(false);
        expect(wrapper.emitted('submitText')).toHaveLength(1);
        expect(input.element.value).toBe('東京');
    });

    it('uses modified Home and End for navigation and drops the active option when results change', async () => {
        const { wrapper, input, key, active } = await field({ suggestions: ['C++ developer', 'C++ engineer'] });
        await input.setValue('C++');
        await flushPromises();
        expect(await key('End', { ctrlKey: true })).toBe(true);
        expect(active()?.textContent.trim()).toBe('C++ engineer');
        expect(await key('Home', { metaKey: true })).toBe(true);
        expect(active()?.textContent.trim()).toBe('C++ developer');
        await wrapper.setProps({ suggestions: ['C++ consultant'] });
        await flushPromises();
        expect(active()).toBeNull();
        expect(await key('Enter')).toBe(false);
        expect(wrapper.emitted('select')).toBeUndefined();
        expect(wrapper.emitted('submitText')).toHaveLength(1);
        expect(input.element.value).toBe('C++');
    });
});

async function companySearch(path, data) {
    const requests = [];
    vi.spyOn(api, 'get').mockImplementation(async (url, options) => {
        if (url !== '/v1/candidate/companies') return { data: { data: url === '/v1' + path ? data : [] } };
        const request = deferred();
        requests.push({ ...request, query: options.params.search, signal: options.signal });
        return { data: { data: await request.promise } };
    });
    const save = vi.spyOn(api, 'patch').mockRejectedValue(networkError());
    const grant = vi.spyOn(api, 'post').mockRejectedValue(networkError());
    const { wrapper } = await mountApp({ path, user: USERS.candidate, attachTo: document.body });
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    return { wrapper, requests, save, grant };
}

describe('manual company searches in candidate forms', () => {
    it('never restores an earlier privacy result or submits an empty lookup with Enter', async () => {
        const { wrapper, requests, save } = await companySearch('/candidate/privacy', {
            profile_audience: 'public', hidden_company_ids: [], visible_contacts: [], field_visibility: {},
        });
        const input = wrapper.get('main input[role="combobox"][type="search"]');
        input.element.focus();
        const enter = () => input.trigger('keydown', { key: 'Enter' });
        await input.setValue('   ');
        await enter();
        expect(requests).toHaveLength(0);
        await input.setValue('Old');
        await enter();
        expect(requests[0].query).toBe('Old');
        await input.setValue('New');
        expect(requests[0].signal.aborted).toBe(true);
        requests[0].resolve([{ id: 8, name: 'Old company' }]);
        await flushPromises();
        expect(wrapper.text()).not.toContain('Old company');
        await enter();
        expect(requests[1].query).toBe('New');
        requests[1].resolve([{ id: 9, name: 'New company' }]);
        await flushPromises();
        expect(wrapper.text()).toContain('Hide from New company');
        await wrapper.get('main .form-autocomplete [data-input-action="clear"]').trigger('click');
        expect(wrapper.text()).not.toContain('New company');
        expect(save).not.toHaveBeenCalled();
    });

    it('removes a selected résumé recipient as soon as the search text changes', async () => {
        const { wrapper, requests, grant } = await companySearch('/candidate/resumes', [{
            id: 3, title: 'Engineer', language: 'en', visibility: 'discoverable', grants: [],
            versions: [{ id: 7, version: 1, format: 'pdf', size_bytes: 4200 }],
        }]);
        await wrapper.findAll('button').find(button => button.text() === english['resumes.ui.manage-sharing']).trigger('click');
        const input = wrapper.get('main input[name="search"]');
        input.element.focus();
        const search = wrapper.findAll('form').find(form => form.element === input.element.form);
        await input.setValue('Old');
        await search.trigger('submit');
        await flushPromises();
        expect(requests[0].query).toBe('Old');
        requests[0].resolve([{ id: 8, name: 'Old company' }]);
        await flushPromises();
        const recipient = 'select[name="company_id"]';
        await wrapper.get(recipient).setValue('8');
        expect(wrapper.get(recipient).element.value).toBe('8');
        await input.setValue('New');
        expect(wrapper.find(recipient).exists()).toBe(false);
        await search.trigger('submit');
        await flushPromises();
        expect(requests[1].query).toBe('New');
        await input.setValue('Different');
        expect(requests[1].signal.aborted).toBe(true);
        requests[1].resolve([{ id: 9, name: 'New company' }]);
        await flushPromises();
        expect(wrapper.find(recipient).exists()).toBe(false);
        expect(input.element.value).toBe('Different');
        expect(grant).not.toHaveBeenCalled();
    });
});
