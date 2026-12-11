import type { RouteLocationRaw } from 'vue-router';
import type { JobDiscoveryNode, JobDiscoveryResponse } from '@/types/openapi.generated';

type Kind = JobDiscoveryNode['kind'];
export type DiscoveryRoot = JobDiscoveryResponse['data']['root'];

export const discoveryRoots = {
    categories: { name: 'job-categories', path: '/job-categories', label: 'jobs.discovery.categories' },
    countries: { name: 'job-locations', path: '/job-locations', label: 'jobs.discovery.locations' },
} as const;

export const discoveryGroup = {
    categories: 'categories',
    subcategories: 'categories',
    professions: 'categories',
    countries: 'countries',
    regions: 'countries',
    cities: 'countries',
} as const satisfies Record<Kind, DiscoveryRoot>;

export function discoveryKind(value: unknown): value is Kind {
    return typeof value === 'string' && Object.hasOwn(discoveryGroup, value);
}

export function discoveryLink(root: DiscoveryRoot, locale?: string, node?: Pick<JobDiscoveryNode, 'id' | 'kind'>): RouteLocationRaw {
    const name = discoveryRoots[root].name;
    const query = locale ? { lang: locale } : {};
    return node ? { name: name + '-detail', params: { kind: node.kind, entry: node.id }, query } : { name, query };
}
