import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { createSSRApp, h, nextTick, ref } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { ConfigProvider, TooltipProvider } from 'reka-ui';
import UiModal from '@/components/overlays/UiModal.vue';
import UiConfirmDialog from '@/components/overlays/UiConfirmDialog.vue';
import UiDrawer from '@/components/overlays/UiDrawer.vue';
import UiDropdown from '@/components/overlays/UiDropdown.vue';
import UiPopover from '@/components/overlays/UiPopover.vue';
import UiTooltip from '@/components/overlays/UiTooltip.vue';
import UiButton from '@/components/ui/UiButton.vue';

const render = (component, props = {}, slots = {}) => mount(component, {
    attachTo: document.body,
    global: { plugins: [createPinia()] },
    props,
    slots,
});
const surface = () => document.querySelector('dialog[open]');
const keydown = (key, target = document.activeElement) => {
    const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
    target.dispatchEvent(event);
    return event;
};

afterEach(() => {
    document.body.replaceChildren();
});

describe('Reka overlay adapters', () => {
    it('links the visible description and the accessible title when a custom header is present', async () => {
        const modal = render(UiModal, { open: true, title: 'Preview', description: 'Public fields', busy: true }, {
            header: () => h('h2', 'Preview'),
            default: () => h('input', { 'data-autofocus': '', name: 'title' }),
        });
        await flushPromises();
        const dialog = surface();
        expect(dialog.hasAttribute('data-dismissable-layer')).toBe(true);
        expect(dialog.parentElement).toBe(document.body);
        expect(document.getElementById(dialog.getAttribute('aria-labelledby')).textContent).toBe('Preview');
        expect(dialog.querySelectorAll('h2')).toHaveLength(1);
        expect(document.getElementById(dialog.getAttribute('aria-describedby')).textContent).toBe('Public fields');
        expect(document.activeElement.name).toBe('title');
        keydown('Escape');
        dialog.click();
        expect(modal.emitted('close')).toBeUndefined();
        await modal.setProps({ busy: false, description: '' });
        expect(dialog.hasAttribute('aria-describedby')).toBe(false);
        dialog.click();
        expect(modal.emitted('close')).toEqual([['backdrop']]);
        expect(modal.emitted('update:open')).toEqual([[false]]);
    });

    it('dismisses only the innermost confirmation and returns focus to its drawer', async () => {
        const showConfirm = ref(false);
        const drawer = render(UiDrawer, { open: true, side: 'left', title: 'Edit', closeOnBackdrop: false }, {
            default: () => [
                h(UiButton, { icon: 'delete', 'data-autofocus': '', onClick: () => { showConfirm.value = true; } }, () => 'Delete'),
                h(UiConfirmDialog, { open: showConfirm.value, title: 'Delete?', 'onUpdate:open': (value) => { showConfirm.value = value; } }),
            ],
        });
        await flushPromises();
        const opener = document.activeElement;
        expect(surface().dataset.placement).toBe('left');
        opener.click();
        await flushPromises();
        const confirmation = document.querySelector('dialog[role="alertdialog"]');
        expect(confirmation.contains(document.activeElement)).toBe(true);
        expect(document.activeElement.textContent).toBe('Cancel');
        confirmation.click();
        expect(showConfirm.value).toBe(true);
        keydown('Escape');
        await flushPromises();
        expect(showConfirm.value).toBe(false);
        expect(document.querySelectorAll('dialog[open]')).toHaveLength(1);
        expect(document.activeElement).toBe(opener);
        expect(drawer.emitted('close')).toBeUndefined();
    });

    it('enters a menu on its checked item and supports both entry arrows, disabled items and selection', async () => {
        const options = [
            { label: 'English', checked: false },
            { label: 'Hidden', checked: false, disabled: true },
            { label: 'Lietuvių', checked: true },
            { label: 'Polski', checked: false },
        ];
        const menu = render(UiDropdown, { items: options, focusChecked: true, fitViewport: true, placement: 'top-start' });
        const trigger = menu.get('button');
        await trigger.trigger('click');
        await flushPromises();
        const panel = menu.get('[role="menu"]');
        expect(panel.attributes('id')).toBe(trigger.attributes('aria-controls'));
        expect(panel.attributes('aria-labelledby')).toBe(trigger.attributes('id'));
        expect(panel.attributes('data-reka-menu-content')).toBeDefined();
        expect(document.activeElement.getAttribute('aria-checked')).toBe('true');
        keydown('ArrowUp');
        expect(document.activeElement.textContent).toBe('English');
        keydown('Escape');
        await vi.waitFor(() => expect(document.activeElement).toBe(trigger.element));
        await trigger.trigger('keydown', { key: 'ArrowUp' });
        await flushPromises();
        expect(document.activeElement.textContent).toBe('Polski');
        keydown('Escape');
        await vi.waitFor(() => expect(document.activeElement).toBe(trigger.element));
        await trigger.trigger('keydown', { key: 'ArrowDown' });
        await flushPromises();
        expect(document.activeElement.textContent).toBe('English');
        keydown('End');
        keydown('Enter');
        await flushPromises();
        expect(menu.emitted('select')).toEqual([[options.at(-1)]]);
        expect(menu.find('[role="menu"]').exists()).toBe(false);
    });

    it('respects disabled popovers, associates the custom trigger and restores focus on Escape', async () => {
        const popover = render(UiPopover, { readonly: true }, {
            trigger: ({ attrs }) => h(UiButton, { ...attrs, icon: 'view' }, () => 'Views'),
            default: ({ close }) => h(UiButton, { icon: 'confirm', onClick: close }, () => 'Done'),
        });
        const trigger = popover.get('button');
        await trigger.trigger('click');
        expect(popover.emitted('update:open')).toBeUndefined();
        await popover.setProps({ readonly: false });
        await trigger.trigger('click');
        await vi.dynamicImportSettled();
        await flushPromises();
        const panel = popover.get('[role="dialog"]');
        expect(panel.attributes('aria-labelledby')).toBe(trigger.attributes('id'));
        expect(panel.attributes('id')).toBe(trigger.attributes('aria-controls'));
        expect(panel.element.contains(document.activeElement)).toBe(true);
        keydown('Escape');
        await flushPromises();
        expect(popover.find('[role="dialog"]').exists()).toBe(false);
        expect(document.activeElement).toBe(trigger.element);
        expect(popover.emitted('update:open')).toEqual([[true], [false]]);
    });

    it.each([UiDropdown, UiPopover])('consumes Escape inside a native dialog before its cancel event', async (component) => {
        const modal = render(UiModal, { open: true, title: 'Search' }, {
            default: () => h(component, { label: 'Options', ...(component === UiDropdown ? { items: [{ label: 'Edit' }] } : {}) }),
        });
        await flushPromises();
        surface().querySelector('[aria-haspopup]').click();
        await vi.dynamicImportSettled();
        await flushPromises();
        expect(surface().querySelector('.ui-float-panel')).not.toBeNull();
        expect(keydown('Escape').defaultPrevented).toBe(true);
        await flushPromises();
        expect(surface().querySelector('.ui-float-panel')).toBeNull();
        expect(modal.emitted('close')).toBeUndefined();
    });

    it('uses the shared tooltip provider and preserves one visible, dismissible field description', async () => {
        const wrapper = render(TooltipProvider, { delayDuration: 0 }, {
            default: () => h(UiTooltip, { text: 'Private notes', label: 'Details' }),
        });
        const button = wrapper.get('button');
        const tooltip = wrapper.get('[role="tooltip"]');
        expect(button.attributes('aria-describedby')).toBe(tooltip.attributes('id'));
        expect(tooltip.isVisible()).toBe(false);
        await button.trigger('pointermove', { pointerType: 'mouse' });
        await vi.waitFor(() => expect(tooltip.isVisible()).toBe(true));
        expect(wrapper.findAll('[role="tooltip"]')).toHaveLength(1);
        keydown('Escape');
        await nextTick();
        expect(tooltip.isVisible()).toBe(false);
        button.element.focus();
        await nextTick();
        expect(tooltip.isVisible()).toBe(true);
        expect(keydown('Escape').defaultPrevented).toBe(true);
        await nextTick();
        expect(tooltip.isVisible()).toBe(false);
        expect(document.activeElement).toBe(button.element);
    });

    it('renders closed controls and the teleported dialog in a server renderer', async () => {
        const app = createSSRApp({
            render: () => h(ConfigProvider, { dir: 'rtl' }, () => [
                h(UiDropdown, { label: 'Options' }),
                h(UiPopover, { label: 'Details' }),
                h(UiTooltip, { label: 'Help', text: 'Help text' }),
                h(UiModal, { open: true, title: 'Preview' }),
            ]),
        }).use(createPinia());
        const context = {};
        const html = await renderToString(app, context);
        expect(html).toContain('aria-haspopup="menu"');
        expect(html).toContain('aria-haspopup="dialog"');
        expect(html).toContain('Help text');
        expect(context.teleports.body).toContain('<dialog');
        expect(context.teleports.body).toContain('Preview');
    });
});
