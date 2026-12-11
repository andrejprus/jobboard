import * as apiRoutes from '@/generated/apiRoutes';
import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';
import type { AdminOccupationLinksInput, AdminOccupationLinksResponse } from '@/types/openapi.generated';

export const loadOccupationLinks = (profession: number, kind: string, options?: RequestOptions) =>
    adminApi.get<AdminOccupationLinksResponse>(apiRoutes.audienceAdminReferencesProfessionsLinksShow(profession, kind), { ...options, cache: false });

export const saveOccupationLinks = (profession: number, kind: string, input: AdminOccupationLinksInput) =>
    adminApi.patch<AdminOccupationLinksResponse>(apiRoutes.audienceAdminReferencesProfessionsLinksUpdate(profession, kind), input);
