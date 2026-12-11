import * as apiRoutes from '@/generated/apiRoutes';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

interface ImageText {
    title?: string | null;
    description?: string | null;
    caption?: string | null;
    alt_text?: string | null;
}

export interface CompanyMediaMetadata extends ImageText {
    visibility?: 'public' | 'private';
    focal_x?: number | null;
    focal_y?: number | null;
    sort_order?: number;
    location_id?: number | null;
    department_id?: number | null;
    translations?: Record<string, ImageText>;
}

export interface CompanyMediaItem extends CompanyMediaMetadata {
    id: string;
    type: string;
    url: string;
}

export const updateCompanyImageMetadata = (file: string, metadata: CompanyMediaMetadata, options?: RequestOptions) =>
    employerApi.patch<{ data: CompanyMediaItem }>(apiRoutes.audienceEmployerCompanyMediaUpdate(file), metadata, options);
