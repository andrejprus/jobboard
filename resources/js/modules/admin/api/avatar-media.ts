import * as apiRoutes from '@/generated/apiRoutes';
import api, { type RequestOptions } from '@/api/client';

export interface AvatarAsset {
    id: number;
    name: string;
    key: string;
    source: string;
    width: number;
    height: number;
    mime: string;
    assignable: boolean;
    assignments_count?: number;
    preview_url: string;
}

interface AvatarAssignment {
    id: number;
    name: string;
    avatar: AvatarAsset | null;
}

interface AuditIssue {
    id: number;
    key: string;
}

interface Audit {
    total: number;
    unassigned: number;
    duplicates: { sha256: string; ids: number[] }[];
    missing: AuditIssue[];
    corrupt: AuditIssue[];
}

interface SyncResult {
    dry_run: boolean;
    total: number;
    created: number;
    unchanged: number;
    repaired: number;
}

interface Page<T> {
    data: T[];
    meta: { current_page: number; last_page: number; total: number };
}

export const listAvatars = (options?: RequestOptions) => api.get<Page<AvatarAsset>>(apiRoutes.audienceAdminAvatarMediaIndex(), { ...options, cache: false })
    .then(({ data }) => data);

export const listAvatarAssignments = (options?: RequestOptions) => api.get<Page<AvatarAssignment>>(apiRoutes.audienceAdminAvatarMediaAssignments(), { ...options, cache: false })
    .then(({ data }) => data);

export function uploadAvatarImage(image: File) {
    const form = new FormData();
    form.append('image', image);
    return api.post<{ data: AvatarAsset }>(apiRoutes.audienceAdminAvatarMediaStore(), form).then(({ data }) => data.data);
}

export const deleteUploadedAvatar = (assetId: number) => api.delete(apiRoutes.audienceAdminAvatarMediaDestroy(assetId));

export const assignAvatar = (userId: number, assetId: number | null) => api.put<{ data: AvatarAssignment }>(
    apiRoutes.audienceAdminAvatarMediaAssign(userId), { avatar_asset_id: assetId },
).then(({ data }) => data.data);

export const auditAvatarMedia = () => api.get<{ data: Audit }>(apiRoutes.audienceAdminAvatarMediaAudit(), { cache: false, timeout: 120_000 })
    .then(({ data }) => data);

export const synchronizeTablerAvatars = (dryRun: boolean) => api.post<{ data: SyncResult }>(
    apiRoutes.audienceAdminAvatarMediaSync(), { dry_run: dryRun }, { timeout: 120_000 },
).then(({ data }) => data.data);

export const downloadAvatarMediaReport = () => api.get<Blob>(apiRoutes.audienceAdminAvatarMediaReport(), { responseType: 'blob', timeout: 120_000 })
    .then(({ data }) => data);

export interface PublicLibraryImage {
    id: number;
    name: string;
    size_bytes: number;
    alt_text: Record<string, string>;
    source: string;
    license: string;
    usage: number;
    can_delete: boolean;
    image: { url: string; width: number; height: number; alt: string; synthetic: boolean };
}

export const listPublicImages = (options?: RequestOptions) => api.get<Page<PublicLibraryImage>>(apiRoutes.audienceAdminAvatarMediaImagesIndex(), { ...options, cache: false })
    .then(({ data }) => data);

export function uploadPublicImage(image: File, locale: string, alt: string) {
    const form = new FormData();
    form.append('image', image);
    if (alt.trim()) form.append(`alt_text[${locale}]`, alt.trim());
    return api.post(apiRoutes.audienceAdminAvatarMediaImagesStore(), form);
}

export const attachPublicImage = (image: number, kind: string, targetId: number) => api.put(
    apiRoutes.audienceAdminAvatarMediaImagesAssign(image), { kind, target_id: targetId },
);

export const deletePublicImage = (image: number) => api.delete(apiRoutes.audienceAdminAvatarMediaImagesDestroy(image));

export const updatePublicImage = (image: number, name: string, locale: string, alt: string) => api.patch(
    apiRoutes.audienceAdminAvatarMediaImagesUpdate(image), { name, locale, alt_text: alt.trim() || null },
);
