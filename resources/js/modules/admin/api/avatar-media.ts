import api, { type RequestOptions } from '@/api/client';

const endpoint = '/v1/admin/avatar-media';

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

interface DemoAssignment {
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

export const listAvatars = (options?: RequestOptions) => api.get<Page<AvatarAsset>>(endpoint, { ...options, cache: false })
    .then(({ data }) => data);

export const listAvatarAssignments = (options?: RequestOptions) => api.get<Page<DemoAssignment>>(`${endpoint}/assignments`, { ...options, cache: false })
    .then(({ data }) => data);

export function uploadAvatarImage(image: File) {
    const form = new FormData();
    form.append('image', image);
    return api.post<{ data: AvatarAsset }>(endpoint, form).then(({ data }) => data.data);
}

export const deleteUploadedAvatar = (assetId: number) => api.delete(`${endpoint}/assets/${assetId}`);

export const assignDemoAvatar = (userId: number, assetId: number | null) => api.put<{ data: DemoAssignment }>(
    `${endpoint}/assignments/${userId}`, { avatar_asset_id: assetId },
).then(({ data }) => data.data);

export const auditAvatarMedia = () => api.get<{ data: Audit }>(`${endpoint}/audit`, { cache: false, timeout: 120_000 })
    .then(({ data }) => data);

export const synchronizeTablerAvatars = (dryRun: boolean) => api.post<{ data: SyncResult }>(
    `${endpoint}/sync`, { dry_run: dryRun }, { timeout: 120_000 },
).then(({ data }) => data.data);

export const downloadAvatarMediaReport = () => api.get<Blob>(`${endpoint}/report`, { responseType: 'blob', timeout: 120_000 })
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

export const listPublicImages = (options?: RequestOptions) => api.get<Page<PublicLibraryImage>>(`${endpoint}/images`, { ...options, cache: false })
    .then(({ data }) => data);

export function uploadPublicImage(image: File, locale: string, alt: string) {
    const form = new FormData();
    form.append('image', image);
    if (alt.trim()) form.append(`alt_text[${locale}]`, alt.trim());
    return api.post(`${endpoint}/images`, form);
}

export const attachPublicImage = (image: number, kind: string, targetId: number) => api.put(
    `${endpoint}/images/${image}/placement`, { kind, target_id: targetId },
);

export const deletePublicImage = (image: number) => api.delete(`${endpoint}/images/${image}`);

export const updatePublicImage = (image: number, name: string, locale: string, alt: string) => api.patch(
    `${endpoint}/images/${image}`, { name, locale, alt_text: alt.trim() || null },
);
