import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import UiAvatar from '@/components/data-display/UiAvatar.vue';

describe('UiAvatar', () => {
    it('does not request malformed URLs or embedded credentials', () => {
        for (const src of ['javascript:alert(1)', 'https://secret:token@invalid.example/avatar', 'data:text/html,test', 'https://[bad-url']) {
            const avatar = mount(UiAvatar, { props: { name: 'Živilė Vaičiūtė', src } });
            expect(avatar.find('img').exists()).toBe(false);
            expect(avatar.text()).toBe('ŽV');
        }
    });

    it('recognizes same-origin absolute API URLs and omits the page address from remote requests', async () => {
        const path = '/api/v1/auth/avatar?revision=7';
        const avatar = mount(UiAvatar, { props: { src: window.location.origin + path, name: 'Dana' } });
        expect(avatar.get('img').attributes('srcset')).toBe(path + '&w=40 1x, ' + path + '&w=80 2x');
        await avatar.setProps({ src: 'https://images.example/logo.webp' });
        expect(avatar.get('img').attributes('referrerpolicy')).toBe('same-origin');
        expect(avatar.get('img').attributes('srcset')).toBeUndefined();
    });

    it('loads deferred images when visible or when the caller clears the deferral flag', async () => {
        const disconnect = vi.fn();
        const observe = vi.fn();
        vi.stubGlobal('IntersectionObserver', class {
            observe = observe;
            disconnect = disconnect;
        });
        try {
            const avatar = mount(UiAvatar, { props: { src: '/api/v1/auth/avatar', name: 'Sara', loadWhenVisible: true } });
            expect(observe).toHaveBeenCalledOnce();
            expect(avatar.find('img').exists()).toBe(false);
            await avatar.setProps({ loadWhenVisible: false });
            expect(avatar.get('img').attributes('src')).toBe('/api/v1/auth/avatar?w=40');
            expect(disconnect).toHaveBeenCalled();
            avatar.unmount();
        } finally {
            vi.unstubAllGlobals();
        }
    });

    it.each([24, 32, 40, 48, 64, 96, 128, 160])('uses the %ipx local avatar and a double-density variant', (size) => {
        const source = '/api/v1/employer/candidates/25/avatar?company_id=12';
        const avatar = mount(UiAvatar, { props: { name: 'Taylor', src: source, size } });
        const image = avatar.get('img');

        expect(image.attributes('src')).toBe(`${source}&w=${size}`);
        expect(image.attributes('srcset')).toBe(`${source}&w=${size} 1x, ${source}&w=${size * 2} 2x`);
        expect(image.attributes('width')).toBe(String(size));
        expect(image.attributes('height')).toBe(String(size));
        expect(image.attributes('loading')).toBe('lazy');
        expect(image.attributes('decoding')).toBe('async');
        expect(image.attributes('alt')).toBe('');
    });

    it.each([['sm', 32], ['md', 40], ['lg', 64], ['xl', 96], ['2xl', 128]])('keeps the %s size alias', (size, width) => {
        const avatar = mount(UiAvatar, { props: { src: '/photo.webp', size } });
        expect(avatar.get('img').attributes('width')).toBe(String(width));
        expect(avatar.attributes('data-size')).toBe(size);
    });

    it.each(['/api/v1/auth/avatar', '/api/v1/auth/avatars/7', '/api/v1/admin/avatar-media/assets/7/preview'])('requests variants for %s', (src) => {
        const avatar = mount(UiAvatar, { props: { src, size: '48' } });
        expect(avatar.get('img').attributes('srcset')).toBe(`${src}?w=48 1x, ${src}?w=96 2x`);
    });

    it('retries a changed source after a failed image and preserves its accessible name', async () => {
        const avatar = mount(UiAvatar, { props: { name: ' Rūta Žemaitė ', src: '/unavailable.webp' } });
        expect(avatar.get('img').attributes('width')).toBe('40');
        expect(avatar.get('img').attributes('srcset')).toBeUndefined();
        await avatar.get('img').trigger('error');

        expect(avatar.find('img').exists()).toBe(false);
        expect(avatar.text()).toBe('RŽ');
        expect(avatar.attributes('role')).toBe('img');
        expect(avatar.attributes('aria-label')).toBe(' Rūta Žemaitė ');

        await avatar.setProps({ src: '/replacement.webp', decorative: true });
        expect(avatar.get('img').attributes('src')).toBe('/replacement.webp');
        expect(avatar.attributes('aria-hidden')).toBe('true');
        expect(avatar.attributes('aria-label')).toBeUndefined();
    });
});
