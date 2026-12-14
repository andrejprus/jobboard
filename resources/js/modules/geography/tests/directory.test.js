import { mount, flushPromises } from '@vue/test-utils';
import { routeLocationKey } from 'vue-router';
import { createPinia } from 'pinia';
import { afterEach, describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import AdminGeographyView from '@/modules/admin/pages/AdminGeographyView.vue';

vi.mock('@/api/client', async (original) => ({ ...await original(), default: { get: vi.fn() } }));
const country = { id: 8, name: 'Latvia', code: 'LV', has_children: true, is_active: true };
const region = { id: 8, name: 'Riga region', kind: 'region', country, has_children: true, is_active: true };
const city = { id: 8, name: 'Riga', kind: 'city', country, region, type: 'city', is_active: true };
const response = (data, pages = 1) => ({ data: { data, meta: { total: data.length, last_page: pages } } });
const open = () => mount(AdminGeographyView, { global: { provide: { [routeLocationKey]: { name: 'admin.geography' } }, plugins: [createPinia()] } });
const reset = '[data-test="geography-reset"]';
const rows = '.geo-entry';
const filter = 'select[name="is_active"]';
const search = '#admin-geography-search';
const exportScope = '[data-test="geography-export"]';
let view;

afterEach(() => {
    view?.unmount();
    api.get.mockReset();
});

describe('Geography directory', () => {
    it('cancels the old request, shares one result with suggestions and ignores out-of-order responses', async () => {
        const late = Promise.withResolvers();
        api.get.mockReturnValueOnce(late.promise).mockResolvedValueOnce(response([city]));
        view = open();
        const signal = api.get.mock.calls[0][1].signal;
        await view.get(search).setValue('Riga');
        await flushPromises();
        expect(signal.aborted).toBe(true);
        late.resolve(response([country]));
        await flushPromises();
        expect(api.get).toHaveBeenCalledTimes(2);
        expect(view.get(rows).text()).toContain('Riga region');
        expect(view.get('[role="option"]').text()).toContain('Riga region');
        expect(view.findAll(rows)).toHaveLength(1);
    });

    it('keeps overlapping keys independent and only offers creation in active branches', async () => {
        const inactive = { ...country, is_active: false };
        api.get.mockResolvedValueOnce(response([country])).mockResolvedValueOnce(response([
            { ...country, kind: 'country' }, { ...region, country: inactive }, city,
        ])).mockResolvedValueOnce(response([region]));
        view = open();
        await flushPromises();
        await view.get(filter).setValue('1');
        await flushPromises();
        const [first, second, third] = view.findAll(rows);
        expect(first.find('button[aria-label="Add Region"]').exists()).toBe(true);
        expect(second.text()).toContain('Parent inactive');
        expect(second.find('button[aria-label="Add City"]').exists()).toBe(false);
        expect(third.find('button[aria-label="Edit Riga"]').exists()).toBe(true);
        await first.get('.geo-place-trigger').trigger('click');
        await flushPromises();
        expect(first.get('.geo-place-trigger').attributes('aria-expanded')).toBe('true');
        expect(second.get('.geo-place-trigger').attributes('aria-expanded')).toBe('false');
        expect(view.get(exportScope).text()).toContain('Latvia');
        expect(api.get.mock.calls.at(-1)[0]).toBe('/v1/admin/geography/countries/LV/regions');
    });

    it('recovers after a failed search, resets an inactive filter and offers a way out of empty results', async () => {
        api.get.mockResolvedValueOnce(response([country])).mockRejectedValueOnce(new Error())
            .mockResolvedValueOnce(response([])).mockResolvedValueOnce(response([country]));
        view = open();
        await flushPromises();
        await view.get(filter).setValue('0');
        await flushPromises();
        expect(view.text()).toContain('Locations could not be loaded.');
        await view.get('.geo-branch button').trigger('click');
        await flushPromises();
        expect(api.get.mock.calls.at(-1)[1].params.is_active).toBe('0');
        expect(view.text()).toContain('No matching locations.');
        await view.get('.geo-branch button').trigger('click');
        await flushPromises();
        expect(view.get(filter).element.value).toBe('');
        expect(view.get(reset).attributes('disabled')).toBeDefined();
        expect(view.get(rows).text()).toContain('Latvia');
    });

    it('preserves expanded pages on refresh and returns to a valid page when the last record moved', async () => {
        api.get.mockImplementation(async path => {
            if (path.endsWith('countries')) return response([country]);
            if (path.endsWith('regions')) return response([region]);
            return response([city], 2);
        });
        view = open();
        await flushPromises();
        for (const name of ['Latvia', 'Riga region']) {
            await view.findAll('.geo-place-trigger').find(item => item.text() === name).trigger('click');
            await flushPromises();
        }
        await view.get('[aria-label="Page 2"]').trigger('click');
        await flushPromises();
        await view.get('.geo-toolbar button').trigger('click');
        await flushPromises();
        expect(api.get.mock.calls.filter(([url]) => url.endsWith('cities')).map(([, config]) => config.params.page)).toEqual([1, 2, 2]);
        expect(view.get('[aria-label="Page 2"]').attributes('aria-current')).toBe('page');
        api.get.mockImplementation(async path => {
            if (path.endsWith('countries')) return response([country]);
            if (path.endsWith('regions')) return response([region]);
            return response([city]);
        });
        await view.get('.geo-toolbar button').trigger('click');
        await flushPromises();
        expect(api.get.mock.calls.at(-1)[1].params.page).toBe(1);
        expect(view.get('button[aria-label="Edit Riga"]').exists()).toBe(true);
    });
});
