import { discoveryRoots } from '@/modules/jobs/utils/discoveryRoutes';
import type { IconName } from '@/components/icons/registry';
import type { RouteLocationRaw } from 'vue-router';
import changelogCopy from '@/localization/fixed/changelog.lt.json';
import publicNavigation from '../../../../database/data/navigation/public.json';

type PublicNavId = keyof typeof publicNavigation.links;
export type HeaderLink = { to: RouteLocationRaw; labelKey: string; icon: IconName };
type PublicNavLink = HeaderLink & { id: PublicNavId; to: string };

export const publicNavIds = Object.keys(publicNavigation.links) as PublicNavId[];
export const hideablePublicHeaderIds = publicNavigation.hideable as readonly PublicNavId[];

export function hiddenPublicHeaderLinks(value: unknown): PublicNavId[] {
    return Array.isArray(value) ? hideablePublicHeaderIds.filter((id) => value.includes(id)) : [];
}

export const publicNav = publicNavIds.map((id): PublicNavLink => {
    const { to, labelKey, icon } = publicNavigation.links[id];
    return { id, to, labelKey, icon: icon as IconName };
});
export const publicLinks = Object.fromEntries(publicNav.map(item => [item.id, item])) as Record<PublicNavId, PublicNavLink>;

export function orderPublicNavigation(value: unknown): PublicNavLink[] {
    if (!Array.isArray(value) || value.length !== publicNavIds.length || new Set(value).size !== publicNavIds.length
        || !value.every((id) => typeof id === 'string' && Object.hasOwn(publicLinks, id))) return publicNav;
    return value.map((id: PublicNavId) => publicLinks[id]);
}

export const guestLinks = {
    login: { to: '/login', labelKey: 'navigation.login', icon: 'login' as const },
    register: { to: '/register', labelKey: 'navigation.register', icon: 'register' as const },
};

export const legalDocuments = [
    { slug: 'privacy', to: '/privacy', labelKey: 'navigation.public.privacy', icon: 'privacy' as const },
    { slug: 'terms', to: '/terms', labelKey: 'navigation.public.terms', icon: 'document' as const },
] as const;

export const faqLink = { to: '/faq', labelKey: 'navigation.footer.help', icon: 'help' as const } as const;
export const helpLink = { to: '/help', labelKey: 'navigation.footer.helpCenter', icon: 'messages' as const } as const;
export const reportLink = { to: '/report-content', labelKey: 'navigation.footer.reportContent', icon: 'flag' as const } as const;
export const cookieLink = { to: '/cookies', labelKey: 'navigation.footer.cookieSettings', icon: 'settings' as const } as const;
export const accessibilityLink = { to: '/accessibility', labelKey: 'navigation.footer.accessibilityStatement', icon: 'tabler:accessible' as const } as const;

export const publicHelp = [
    helpLink,
    faqLink,
    reportLink,
    { to: '/?section=candidate', labelKey: 'navigation.footer.candidates', icon: 'candidates' as const },
    { to: '/?section=employer', labelKey: 'navigation.footer.employers', icon: 'companies' as const },
] as const;

export const publicDiscoveryLinks = Object.values(discoveryRoots).map(({ path, label }) => ({ to: path, labelKey: label, icon: path === '/job-locations' ? 'location' as const : 'category' as const }));
export const changelogLink = { to: '/changelog', label: changelogCopy.title, lang: 'lt' } as const;

export const footerGroups = [
    { labelKey: 'navigation.footer.findWork', links: [publicLinks.jobs, publicLinks.companies, ...publicDiscoveryLinks] },
    { labelKey: 'navigation.footer.support', links: [...publicHelp, publicLinks.contact] },
    { labelKey: 'navigation.footer.aboutPlatform', links: [publicLinks.about, ...legalDocuments, cookieLink, accessibilityLink] },
] as const;
