import type { IconName } from '@/components/icons/registry';

type PublicNavLink = { id: string; to: string; labelKey: string; icon: IconName };

export const publicNav = [
    { id: 'home', to: '/', labelKey: 'navigation.public.home', icon: 'home' },
    { id: 'jobs', to: '/jobs', labelKey: 'navigation.public.jobs', icon: 'jobs' },
    { id: 'companies', to: '/companies', labelKey: 'navigation.public.companies', icon: 'companies' },
    { id: 'about', to: '/about', labelKey: 'navigation.public.about', icon: 'info' },
    { id: 'contact', to: '/contact', labelKey: 'navigation.public.contact', icon: 'email' },
] as const satisfies readonly PublicNavLink[];
