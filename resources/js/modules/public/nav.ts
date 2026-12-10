import { discoveryRoots } from '@/modules/jobs/utils/discoveryRoutes';
import type { IconName } from '@/components/icons/registry';
import changelogCopy from '@/localization/fixed/changelog.lt.json';

type PublicNavLink = { id: string; to: string; labelKey: string; icon: IconName };

export const publicLinks = {
    home: { id: 'home', to: '/', labelKey: 'navigation.public.home', icon: 'home' },
    jobs: { id: 'jobs', to: '/jobs', labelKey: 'navigation.public.jobs', icon: 'jobs' },
    companies: { id: 'companies', to: '/companies', labelKey: 'navigation.public.companies', icon: 'companies' },
    about: { id: 'about', to: '/about', labelKey: 'navigation.public.about', icon: 'info' },
    contact: { id: 'contact', to: '/contact', labelKey: 'navigation.public.contact', icon: 'email' },
} as const satisfies Record<string, PublicNavLink>;

export const publicNav = Object.values(publicLinks);

export const guestLinks = {
    login: { to: '/login', labelKey: 'navigation.login' },
    register: { to: '/register', labelKey: 'navigation.register' },
};

export const legalDocuments = [
    { slug: 'privacy', to: '/privacy', labelKey: 'navigation.public.privacy' },
    { slug: 'terms', to: '/terms', labelKey: 'navigation.public.terms' },
] as const;

export const faqLink = { to: '/faq', labelKey: 'navigation.footer.help' } as const;

export const publicHelp = [
    faqLink,
    { to: '/?section=candidate', labelKey: 'navigation.footer.candidates' },
    { to: '/?section=employer', labelKey: 'navigation.footer.employers' },
] as const;

export const publicDiscoveryLinks = Object.values(discoveryRoots).map(({ path, label }) => ({ to: path, labelKey: label }));
export const changelogLink = { to: '/changelog', label: changelogCopy.title, lang: 'lt' } as const;

export const footerGroups = [
    { labelKey: 'navigation.footer.findWork', links: [publicLinks.jobs, publicLinks.companies, ...publicDiscoveryLinks] },
    { labelKey: 'navigation.footer.support', links: [...publicHelp, publicLinks.contact] },
    { labelKey: 'navigation.footer.aboutPlatform', links: [publicLinks.about, ...legalDocuments] },
] as const;
