import { mount } from '@vue/test-utils';
import { BriefcaseBusiness, House, Search, X } from '@lucide/vue';
import { createPinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { iconRegistry } from '@/components/icons/registry';

describe('shared Lucide icons', () => {
    it('keeps stable navigation and action keys attached to the native Vue exports', () => {
        expect(iconRegistry.home).toBe(House);
        expect(iconRegistry['work-from-home']).toBe(House);
        expect(iconRegistry.jobs).toBe(BriefcaseBusiness);
        expect(iconRegistry.search).toBe(Search);
        expect(iconRegistry.close).toBe(X);
    });

    it('renders the workspace dashboard icon from the lazy semantic registry', async () => {
        expect(iconRegistry).not.toHaveProperty('dashboard');
        const icon = mount(UiIcon, { props: { name: 'dashboard' } });
        await vi.waitFor(() => expect(icon.find('svg.lucide-layout-dashboard').exists()).toBe(true));
        icon.unmount();
    });

    it('renders decorative or named SVGs through the same component', async () => {
        const icon = mount(UiIcon, {
            props: { name: 'resume', size: 'button' },
            attrs: { class: 'test-icon', color: 'red', 'stroke-width': '1.5' },
        });
        const svg = icon.get('svg');
        expect(svg.classes()).toContain('lucide-file-user');
        expect(svg.classes()).toContain('test-icon');
        expect(svg.attributes('data-size')).toBe('button');
        expect(svg.attributes('width')).toBe('18');
        expect(svg.attributes('height')).toBe('18');
        expect(svg.attributes('stroke')).toBe('currentColor');
        expect(svg.attributes('stroke-width')).toBe('2');
        expect(svg.attributes('focusable')).toBe('false');
        expect(svg.attributes('aria-hidden')).toBe('true');

        await icon.setProps({ label: 'Résumé attached' });
        expect(svg.attributes('role')).toBe('img');
        expect(svg.attributes('aria-label')).toBe('Résumé attached');
        expect(svg.attributes('aria-hidden')).toBeUndefined();
        await icon.setProps({ name: 'constructor' });
        expect(icon.find('svg').exists()).toBe(false);
    });

    it('sets a standard SVG size for each named role and its numeric equivalent', async () => {
        const icon = mount(UiIcon, { props: { name: 'search' } });
        const svg = icon.get('svg');
        for (const [pixels, role] of [[12, 'metadata'], [16, 'inline'], [18, 'button'], [20, 'navigation'], [24, 'primary'], [32, 'category'], [48, 'information'], [64, 'empty']]) {
            for (const size of [role, pixels]) {
                await icon.setProps({ size });
                expect(svg.attributes('data-size')).toBe(role);
                expect(svg.attributes('width')).toBe(String(pixels));
                expect(svg.attributes('height')).toBe(String(pixels));
            }
        }
        await icon.setProps({ size: 'text' });
        expect(svg.attributes('data-size')).toBe('inline');
        expect(svg.attributes('width')).toBe('16');
    });

    it('loads allowed native catalog icons on demand and preserves their variants', async () => {
        const icon = mount(UiIcon, { props: { name: 'tabler:acorn', size: 'lg', title: 'Acorn', stroke: 1.5, color: 'success' } });
        await vi.waitFor(() => expect(icon.find('svg.lucide-nut').exists()).toBe(true));
        expect(icon.get('svg').attributes('stroke-width')).toBe('1.5');
        expect(icon.get('svg').attributes('stroke')).toBe('var(--ui-color-success)');
        expect(icon.get('svg').attributes('aria-label')).toBe('Acorn');
        await icon.setProps({ name: 'favorites', variant: 'filled', decorative: true });
        expect(icon.get('svg').classes()).toContain('lucide-bookmark');
        expect(icon.get('svg').attributes('fill')).toBe('var(--ui-color-success)');
        expect(icon.get('svg').attributes('aria-hidden')).toBe('true');
        await icon.setProps({ loading: true, disabled: true });
        expect(icon.get('svg').classes()).toContain('lucide-loader-circle');
        expect(icon.get('svg').attributes('aria-busy')).toBe('true');
        expect(icon.get('svg').attributes('aria-disabled')).toBe('true');
        await icon.setProps({ loading: false, name: 'tabler:../payload' });
        expect(icon.find('svg').exists()).toBe(false);
    });

    it('limits stroke and fill to supported values when an older icon resolves late', async () => {
        const icon = mount(UiIcon, { props: { name: 'tabler:acorn' } });
        await icon.setProps({ name: 'search', variant: 'filled', stroke: 7 });
        expect(icon.get('svg').attributes('stroke-width')).toBe('3');
        expect(icon.get('svg').attributes('fill')).toBe('none');
        const { loadIcon } = await import('virtual:lucide-icon-loader');
        await loadIcon('tabler:acorn');
        expect(icon.get('svg').classes()).toContain('lucide-search');
        await icon.setProps({ name: 'lucide:star-filled', stroke: 0 });
        expect(icon.get('svg').attributes('fill')).toBe('currentColor');
        expect(icon.get('svg').attributes('stroke-width')).toBe('1');
        await icon.setProps({ variant: 'outline', stroke: Number.NaN });
        expect(icon.get('svg').attributes('stroke-width')).toBe('2');
        expect(icon.get('svg').attributes('fill')).toBe('none');
        icon.unmount();
    });

    it('uses the dismiss icon while keeping the notice action accessible', async () => {
        const notice = mount(FlashNotice, {
            global: { plugins: [createPinia()] },
            props: {
                notices: [
                    { id: 8, type: 'success', message: 'Saved' },
                    { id: 9, type: 'error', message: 'Could not save' },
                ],
                dismissLabel: 'Dismiss notification',
            },
        });
        const status = notice.get('[role="status"]');
        expect(status.text()).toContain('Saved');
        expect(status.get('svg.lucide-circle-check').attributes('aria-hidden')).toBe('true');
        const problem = notice.get('[role="alert"]');
        expect(problem.text()).toContain('Could not save');
        expect(problem.get('svg.lucide-circle-exclamation-point').attributes('aria-hidden')).toBe('true');
        const button = notice.get('button[aria-label="Dismiss notification"]');
        expect(button.get('svg.lucide-x').attributes('aria-hidden')).toBe('true');
        expect(button.text()).toBe('');
        await button.trigger('click');
        expect(notice.emitted('dismiss')).toEqual([[8]]);
    });
});
