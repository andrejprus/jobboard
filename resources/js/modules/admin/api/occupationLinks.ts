import { adminApi } from '@/api/admin';
import type { RequestOptions } from '@/api/client';
import type { AdminOccupationLinksInput, AdminOccupationLinksResponse } from '@/types/openapi.generated';

export const loadOccupationLinks = (profession: number, kind: string, options?: RequestOptions) =>
    adminApi.get<AdminOccupationLinksResponse>(`/references/professions/${profession}/links/${kind}`, { ...options, cache: false });

export const saveOccupationLinks = (profession: number, kind: string, input: AdminOccupationLinksInput) =>
    adminApi.patch<AdminOccupationLinksResponse>(`/references/professions/${profession}/links/${kind}`, input);
