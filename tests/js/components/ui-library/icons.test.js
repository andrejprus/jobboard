import { mount } from '@vue/test-utils';
import * as lucide from 'lucide-vue-next';
import { createPinia } from 'pinia';
import { describe, expect, it } from 'vitest';
import FlashNotice from '@/components/feedback/FlashNotice.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { iconRegistry } from '@/components/icons/registry';

const required = {
    home: 'House',
    'work-from-home': 'House',
    dashboard: 'LayoutDashboard',
    jobs: 'BriefcaseBusiness',
    search: 'Search',
    'advanced-search': 'SlidersHorizontal',
    filters: 'Filter',
    candidates: 'UsersRound',
    candidate: 'UserRound',
    'candidate-search': 'UserRoundSearch',
    companies: 'Building2',
    resume: 'FileUser',
    documents: 'FileText',
    upload: 'Upload',
    download: 'Download',
    attachment: 'Paperclip',
    view: 'Eye',
    hide: 'EyeOff',
    edit: 'Pencil',
    delete: 'Trash2',
    archive: 'Archive',
    draft: 'FilePenLine',
    pause: 'CirclePause',
    add: 'Plus',
    close: 'X',
    confirm: 'Check',
    success: 'CircleCheck',
    error: 'CircleX',
    warning: 'TriangleAlert',
    info: 'Info',
    help: 'CircleHelp',
    settings: 'Settings',
    security: 'ShieldCheck',
    password: 'LockKeyhole',
    favorites: 'Bookmark',
    notifications: 'Bell',
    messages: 'MessageCircle',
    send: 'Send',
    phone: 'Phone',
    email: 'Mail',
    location: 'MapPin',
    map: 'Map',
    remote: 'Laptop',
    salary: 'Wallet',
    calendar: 'CalendarDays',
    time: 'Clock',
    education: 'GraduationCap',
    skills: 'Wrench',
    portfolio: 'FolderOpen',
    analytics: 'ChartNoAxesCombined',
    statistics: 'ChartColumn',
    interview: 'CalendarCheck',
    languages: 'Languages',
    website: 'Globe',
    external: 'ExternalLink',
    copy: 'Copy',
    share: 'Share2',
    sort: 'ArrowUpDown',
    refresh: 'RefreshCw',
    more: 'Ellipsis',
    menu: 'Menu',
    back: 'ArrowLeft',
    forward: 'ArrowRight',
    expand: 'ChevronDown',
    collapse: 'ChevronUp',
    logout: 'LogOut',
    login: 'LogIn',
    register: 'UserRoundPlus',
    drag: 'GripVertical',
    'keyboard-help': 'Keyboard',
    ats: 'Kanban',
    tasks: 'ListChecks',
    verification: 'BadgeCheck',
    admin: 'ShieldCheck',
    monitoring: 'Activity',
    history: 'History',
    backup: 'DatabaseBackup',
    'chevron-left': 'ChevronLeft',
    'chevron-right': 'ChevronRight',
    'sidebar-close': 'PanelLeftClose',
    'sidebar-open': 'PanelLeftOpen',
    'trend-up': 'ArrowUp',
    'trend-down': 'ArrowDown',
};

describe('shared Lucide icons', () => {
    it('matches each required key to the precise export in the installed Vue package', () => {
        expect(Object.keys(iconRegistry).sort()).toEqual(Object.keys(required).sort());
        for (const [key, exportName] of Object.entries(required)) {
            expect(lucide[exportName], exportName).toBeDefined();
            expect(iconRegistry[key], key).toBe(lucide[exportName]);
        }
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
        for (const [pixels, role] of [[16, 'inline'], [18, 'button'], [20, 'navigation'], [24, 'primary']]) {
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
        expect(problem.get('svg.lucide-circle-x').attributes('aria-hidden')).toBe('true');
        const button = notice.get('button[aria-label="Dismiss notification"]');
        expect(button.get('svg.lucide-x').attributes('aria-hidden')).toBe('true');
        expect(button.text()).toBe('');
        await button.trigger('click');
        expect(notice.emitted('dismiss')).toEqual([[8]]);
    });
});
