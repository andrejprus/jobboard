import { describe, expect, it } from 'vitest';
import CompanyOfficeMap from '@/components/geography/CompanyOfficeMap.vue';
import { mountPage } from '../helpers';

describe('public office map', () => {
    it('places a marker on the local street map and opens the exact office coordinates', async () => {
        const { wrapper } = await mountPage(CompanyOfficeMap, { props: { latitude: 54.6858, longitude: 25.2878 } });
        expect(wrapper.get('image').attributes('href')).toBe('/maps/vilnius.webp');
        expect(wrapper.get('foreignObject').attributes('x')).toBe('378');
        expect(wrapper.get('figcaption a').attributes('href')).toContain('#map=17/54.6858/25.2878');
    });

    it('renders the world map for zero coordinates and omits invalid coordinates', async () => {
        const { wrapper } = await mountPage(CompanyOfficeMap, { props: { latitude: 0, longitude: 0 } });
        expect(wrapper.get('image').attributes('href')).toBe('/maps/world.webp');
        expect(wrapper.get('figcaption a').attributes('href')).toContain('#map=17/0/0');
        await wrapper.setProps({ latitude: 91 });
        expect(wrapper.find('figure').exists()).toBe(false);
    });
});
