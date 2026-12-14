import { describe, expect, it } from 'vitest';
import LocationDirectory from '@/modules/jobs/components/LocationDirectory.vue';
import { mountPage } from './helpers';

const nodes = ['Žagarė', 'Anykščiai', 'Švenčionys', 'Švenčionėliai', 'Žagarė'].map((name, index) => ({
    name, id: index + 1, kind: 'cities', country_code: 'LT', jobs_count: index === 2 ? 3 : null,
}));

async function directory(items = nodes) {
    return mountPage(LocationDirectory, {
        attachTo: document.body, path: '/job-locations/regions/39?lang=lt',
        props: { nodes: items, localizedUrl: 'lt' },
    });
}

describe('full location directory', () => {
    it('keeps namesakes, flags and localized links, groups by initial and moves keyboard focus', async () => {
        const { wrapper } = await directory();
        try {
            const links = wrapper.findAll('.discovery-branch');
            expect(links).toHaveLength(nodes.length);
            expect(wrapper.findAll('.location-index .ui-country-flag')).toHaveLength(nodes.length);
            expect(wrapper.findAll('.discovery-branch-copy .discovery-branch-count')).toHaveLength(nodes.length);
            expect(wrapper.get('.discovery-branch-count[data-active="false"]').text()).toContain('0');
            expect(wrapper.get('.discovery-branch-count[data-active="true"]').text()).toContain('3');
            expect(links.filter(link => link.get('.location-name').text() === 'Žagarė').map(link => link.attributes('href')))
                .toEqual(['/job-locations/cities/1?lang=lt', '/job-locations/cities/5?lang=lt']);
            await wrapper.get('a[href="#location-Ž"]').trigger('click');
            expect(document.activeElement.id).toBe('location-Ž');
            await wrapper.get('.location-letter button').trigger('click');
            expect(document.activeElement.id).toBe('location-query');
        } finally {
            wrapper.unmount();
        }
    });

    it('combines diacritic-insensitive search and openings, recovers from empty results and restores all links', async () => {
        const { wrapper } = await directory();
        try {
            const field = wrapper.get('input[type="search"]');
            const vacancies = wrapper.get('input[type="checkbox"]');
            const names = () => wrapper.findAll('.discovery-branch').map(row => row.get('.location-name').text());
            await field.setValue('  svEnCIoN ');
            expect(names()).toEqual(['Švenčionėliai', 'Švenčionys']);
            await vacancies.setValue(true);
            expect(names()).toEqual(['Švenčionys']);
            await wrapper.get('form').trigger('submit');
            expect(document.activeElement.dataset.locationId).toBe('3');
            await field.setValue('zaga');
            expect(names()).toEqual([]);
            expect(wrapper.find('.location-letters').exists()).toBe(false);
            expect(wrapper.get('[role="status"]').text()).toMatch(/0.*5/u);
            await wrapper.get('form + div button').trigger('click');
            expect(names()).toHaveLength(nodes.length);
            expect(vacancies.element.checked).toBe(false);
            expect(document.activeElement).toBe(field.element);
            await field.setValue('other');
            await field.trigger('keydown', { key: 'Escape' });
            expect(field.element.value).toBe('other');
            expect(field.attributes('aria-expanded')).toBe('false');
            await field.trigger('keydown', { key: 'Escape' });
            expect(names()).toHaveLength(nodes.length);
        } finally {
            wrapper.unmount();
        }
    });

    it('does not offer an empty vacancies filter when a region has no vacancies', async () => {
        const { wrapper } = await directory(nodes.filter(node => !node.jobs_count));
        try {
            expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false);
            expect(wrapper.findAll('.discovery-branch')).toHaveLength(4);
        } finally {
            wrapper.unmount();
        }
    });
});
