import { mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { describe, expect, it } from 'vitest';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import WorkspaceStatus from '@/components/feedback/WorkspaceStatus.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';

const render = (component, props, slots) => mount(component, {
    props, slots, global: { plugins: [createPinia()] },
});

describe('loading feedback', () => {
    it.each(['list', 'panel', 'detail', 'cards', 'form', 'dashboard'])('announces one status for %s and hides placeholders', (layout) => {
        const loading = render(UiLoadingState, { layout, label: 'Getting vacancies' });
        expect(loading.findAll('[role="status"]')).toHaveLength(1);
        expect(loading.get('[role="status"]').text()).toBe('Getting vacancies');
        const placeholders = loading.findAll('.ui-skeleton');
        expect(placeholders.length).toBeGreaterThan(0);
        for (const placeholder of placeholders) expect(placeholder.attributes('aria-hidden')).toBe('true');
        expect(loading.find('.ui-spinner').exists()).toBe(false);
    });

    it('keeps content mounted during a refresh and removes the indicator after recovery', async () => {
        const workspace = render(WorkspaceStatus, { loading: true }, { default: '<article>Saved choices</article>' });
        expect(workspace.find('article').exists()).toBe(false);
        expect(workspace.find('.ui-skeleton').exists()).toBe(true);
        await workspace.setProps({ loading: false });
        const content = workspace.get('article').element;
        await workspace.setProps({ refreshing: true, loading: true });
        expect(workspace.get('article').element).toBe(content);
        expect(workspace.findAll('[role="status"]')).toHaveLength(1);
        expect(workspace.get('[role="status"]').text()).not.toBe('');
        expect(workspace.get('.ui-spinner').attributes('aria-hidden')).toBe('true');
        expect(workspace.find('.ui-skeleton').exists()).toBe(false);
        await workspace.setProps({ refreshing: false, loading: false });
        expect(workspace.get('article').element).toBe(content);
        expect(workspace.find('[role="status"]').exists()).toBe(false);
        expect(workspace.find('.ui-spinner').exists()).toBe(false);
    });

    it('preserves active table rows and never renders a second loading state over a custom slot', async () => {
        const table = render(UiDataTable, {
            columns: [{ key: 'name', label: 'Name' }], caption: 'Applicants', loading: true, loadingText: 'Refreshing',
        }, { loading: '<span role="status">Getting applicants</span>' });
        expect(table.get('[role="status"]').text()).toBe('Getting applicants');
        expect(table.find('.ui-skeleton').exists()).toBe(false);
        await table.setProps({ rows: [{ id: 1, name: 'Taylor' }], loading: false, refreshing: true });
        expect(table.text()).toContain('Taylor');
        expect(table.findAll('[role="status"]')).toHaveLength(1);
        expect(table.get('[role="status"]').text()).toBe('Refreshing');
        expect(table.get('[role="status"] .ui-spinner').attributes('aria-hidden')).toBe('true');
        await table.setProps({ refreshing: false });
        expect(table.find('.ui-spinner').exists()).toBe(false);
    });
});
