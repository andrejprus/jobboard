import * as routes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import api from '@/api/client';
import type { RequestOptions } from '@/api/client';

const accounts = {
    store: routes.audienceAdminUsersStore, replace: routes.audienceAdminUsersReplace,
};
export const editorRoutes = {
    users: accounts, candidates: accounts,
    moderation: {
        store: routes.audienceAdminModerationStore, replace: routes.audienceAdminModerationReplace,
        destroy: routes.audienceAdminModerationDestroy,
    },
    companies: {
        store: routes.audienceAdminCompaniesStore, replace: routes.audienceAdminCompaniesReplace,
        destroy: routes.audienceAdminCompaniesDestroy,
    },
    jobs: {
        store: routes.audienceAdminJobsStore, replace: routes.audienceAdminJobsReplace,
        destroy: routes.audienceAdminJobsDestroy,
    },
};

export function saveCatalogRecord(kind: keyof typeof editorRoutes, id: number | null, fields: object, key: string, signal: AbortSignal) {
    const route = editorRoutes[kind];
    const options = { signal, headers: { 'Idempotency-Key': key } };
    return id ? adminApi.put(route.replace(id), fields, options) : adminApi.post(route.store(), fields, options);
}

export function removeCatalogRecord(kind: 'companies' | 'jobs' | 'moderation', id: number, signal: AbortSignal) {
    return adminApi.delete(editorRoutes[kind].destroy(id), { signal });
}

export function removeCompanyReview(id: number, signal: AbortSignal) {
    return adminApi.delete(routes.audienceAdminCompaniesReviewDestroy(id), { signal });
}

export function deleteApprovedAccount(id: number, data: { privacy_request_id: number; justification: string }) {
    return adminApi.delete(routes.audienceAdminUsersDestroy(id), { data });
}

export function fetchJobTypes(options: RequestOptions) {
    return api.get<{ id: number; name: string }[]>(routes.audiencePublicJobTypesIndex(), options).then(response => response.data);
}
