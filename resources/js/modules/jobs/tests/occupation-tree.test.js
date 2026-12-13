import { describe, expect, it, vi } from 'vitest';
import api from '@/api/client';
import OccupationFilterDialog from '@/components/forms/OccupationFilterDialog.vue';
import { deferred, flushPromises, mountPage } from '../../../../../tests/js/helpers';

vi.mock('@/api/client', async (importOriginal) => ({
    ...(await importOriginal()),
    default: { get: vi.fn() },
}));

const root = { id: 4, registry_id: 104, name: 'Engineering' };
const branches = Array.from({ length: 23 }, (_, index) => ({
    id: index + 10, parent_id: 104, category_id: 4, name: 'Branch ' + (index + 1),
}));

function references(children, respond) {
    const pages = [];
    api.get.mockImplementation(async (url, { params, signal }) => {
        if (url.endsWith('/categories')) return { data: { data: [root] } };
        if (params.ids) return { data: { data: children.filter(row => params.ids.includes(String(row.id))) } };
        if (params.q) return { data: { data: children.filter(row => row.name === params.q) } };
        pages.push([params.parent_id, params.page]);
        await respond?.(params.page, signal);
        const { page, per_page: size } = params;
        return { data: {
            data: children.slice((page - 1) * size, page * size),
            meta: { current_page: page, last_page: Math.ceil(children.length / size), total: children.length },
        } };
    });
    return pages;
}

async function picker(categories = [], subcategories = [], config = {}) {
    const { wrapper } = await mountPage(OccupationFilterDialog, {
        props: { filter: true, config: { multiple: true, ...config }, initial: { categories, subcategories } },
        stubs: { teleport: true },
    });
    const checkbox = id => wrapper.get('[data-occupation-id="' + id + '"]');
    const apply = () => wrapper.get('[data-test="occupation-filter-apply"]');
    const expand = async () => {
        await wrapper.get('[data-occupation-kind="categories"] button[aria-expanded="false"]').trigger('click');
        await flushPromises();
    };
    await vi.waitFor(() => expect(checkbox(root.id).attributes('disabled')).toBeUndefined());
    return { wrapper, apply, checkbox, expand };
}

describe('category selection in job searches', () => {
    it('never displays raw IDs or codes as names while a reference is missing', async () => {
        references([]);
        const { wrapper, apply } = await picker(['779810', 'branch-code'], [], {
            categoryKey: 'code', labels: { 'branch-code': 'branch-code' },
        });
        expect(wrapper.findAll('.form-chip')).toHaveLength(2);
        expect(wrapper.text()).not.toMatch(/779810|branch-code/);
        await apply().trigger('click');
        const draft = wrapper.emitted('apply')[0][0];
        expect(draft.categories).toEqual(['779810', 'branch-code']);
        expect(Object.values(draft.categoryLabels).join(' ')).not.toMatch(/779810|branch-code/);
        wrapper.unmount();
    });

    it('combines all individual ticks into a compact root and clears the last child without broadening the filter', async () => {
        references(branches.slice(0, 2));
        const { wrapper, expand, checkbox, apply } = await picker();
        await expand();
        await checkbox(10).setValue(true);
        await flushPromises();
        expect(checkbox(4).element.indeterminate).toBe(true);
        expect(checkbox(4).attributes('aria-checked')).toBe('mixed');
        await checkbox(11).setValue(true);
        await flushPromises();
        expect(checkbox(4).element.checked).toBe(true);
        expect(checkbox(4).element.indeterminate).toBe(false);
        await apply().trigger('click');
        expect(wrapper.emitted('apply')[0][0]).toMatchObject({ categories: ['4'], subcategories: [] });
        await checkbox(10).setValue(false);
        await flushPromises();
        expect(checkbox(4).element.indeterminate).toBe(true);
        await checkbox(11).setValue(false);
        await flushPromises();
        expect(checkbox(4).element.checked).toBe(false);
        expect(checkbox(4).element.indeterminate).toBe(false);
        await apply().trigger('click');
        expect(wrapper.emitted('apply').at(-1)[0]).toMatchObject({ categories: [], subcategories: [] });
        wrapper.unmount();
    });

    it('loads siblings by the registry ID from flat search and keeps the full draft until all pages succeed', async () => {
        const secondPage = deferred();
        let failures = 1;
        const pages = references(branches, page => {
            if (page === 2 && failures-- > 0) return secondPage.promise;
        });
        const { wrapper, checkbox, apply } = await picker(['4']);
        await wrapper.get('input[type="search"]').setValue('Branch 22');
        await vi.waitFor(() => expect(checkbox(31).element.checked).toBe(true));
        await checkbox(31).setValue(false);
        await flushPromises();
        expect(pages).toEqual([[104, 1], [104, 2]]);
        expect(apply().element.disabled).toBe(true);
        secondPage.reject(new Error('offline'));
        await flushPromises();
        expect(checkbox(31).element.checked).toBe(true);
        expect(apply().element.disabled).toBe(true);
        expect(wrapper.find('[role="alert"]').exists()).toBe(true);
        await wrapper.findAll('button').find(button => button.text() === 'Retry').trigger('click');
        await flushPromises();
        expect(pages.at(-1)).toEqual([104, 2]);
        expect(checkbox(31).element.checked).toBe(false);
        expect(checkbox(4).element.indeterminate).toBe(true);
        await apply().trigger('click');
        expect(wrapper.emitted('apply')[0][0]).toMatchObject({
            categories: ['4'], subcategories: branches.filter(branch => branch.id !== 31).map(branch => String(branch.id)),
        });
        wrapper.unmount();
    });

    it('restores a partial path or a compact root without changing selection after cancellation', async () => {
        references(branches);
        const { wrapper, expand, checkbox } = await picker(['4'], ['10']);
        expect(checkbox(4).element.indeterminate).toBe(true);
        await expand();
        expect(checkbox(10).element.checked).toBe(true);
        expect(checkbox(11).element.checked).toBe(false);
        await checkbox(4).setValue(true);
        expect(checkbox(11).element.checked).toBe(true);
        await wrapper.get('[data-test="occupation-filter-cancel"]').trigger('click');
        expect(wrapper.emitted('close')).toHaveLength(1);
        expect(wrapper.emitted('apply')).toBeUndefined();
        wrapper.unmount();
    });

    it('aborts pending sibling reads when the modal is discarded', async () => {
        const secondPage = deferred();
        let active;
        references(branches, (page, signal) => {
            active = signal;
            if (page === 2) return secondPage.promise;
        });
        const { wrapper, expand, checkbox } = await picker(['4']);
        await expand();
        await checkbox(10).setValue(false);
        await flushPromises();
        expect(active.aborted).toBe(false);
        wrapper.unmount();
        expect(active.aborted).toBe(true);
        secondPage.resolve();
        await flushPromises();
        expect(wrapper.emitted('apply')).toBeUndefined();
    });
});
