import { pagePath, type PageName } from '../../router/pagePath.ts';
import type { IconName } from '@/components/icons/registry';
import type { RouteLocationRaw } from 'vue-router';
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
    const { route, labelKey, icon } = publicNavigation.links[id];
    return { id, get to() { return pagePath(route as PageName); }, labelKey, icon: icon as IconName };
});
export const publicLinks = Object.fromEntries(publicNav.map(item => [item.id, item])) as Record<PublicNavId, PublicNavLink>;

export function orderPublicNavigation(value: unknown): PublicNavLink[] {
    if (!Array.isArray(value) || value.length !== publicNavIds.length || new Set(value).size !== publicNavIds.length
        || !value.every((id) => typeof id === 'string' && Object.hasOwn(publicLinks, id))) return publicNav;
    return value.map((id: PublicNavId) => publicLinks[id]);
}

export const guestLinks = {
    login: { to: pagePath('login'), labelKey: 'navigation.login', icon: 'login' as const },
    register: { to: pagePath('register'), labelKey: 'navigation.register', icon: 'register' as const },
};

export const legalDocuments = [
    { slug: 'privacy', to: pagePath('privacy'), labelKey: 'navigation.public.privacy', icon: 'privacy' as const },
    { slug: 'terms', to: pagePath('terms'), labelKey: 'navigation.public.terms', icon: 'document' as const },
] as const;
