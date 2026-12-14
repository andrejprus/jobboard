import { computed, inject, onScopeDispose, provide, shallowRef, type InjectionKey, type ShallowRef } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import type { IconName } from '../icons/registry';

export type Breadcrumb = {
    id?: string | number;
    label: string;
    lang?: string;
    href?: string;
    to?: RouteLocationRaw;
    country?: string | null;
    icon?: IconName;
};

type Trail = { items: Breadcrumb[]; label?: string };
type ResolveTrail = (items: Breadcrumb[]) => Trail;
const pageTrail: InjectionKey<ShallowRef<ResolveTrail | undefined>> = Symbol('page-breadcrumbs');

// The active page may refine its own path using data that it already loaded.
export function provideBreadcrumbs(base: () => Breadcrumb[]) {
    const resolve = shallowRef<ResolveTrail>();
    provide(pageTrail, resolve);
    return computed(() => {
        const [home, ...items] = base();
        const trail = resolve.value?.(items);
        return { items: [home, ...(trail?.items ?? items)], label: trail?.label };
    });
}

export function useBreadcrumbs(resolve: ResolveTrail) {
    const active = inject(pageTrail, null);
    if (!active) return;
    active.value = resolve;
    onScopeDispose(() => {
        if (active.value === resolve) active.value = undefined;
    });
}
