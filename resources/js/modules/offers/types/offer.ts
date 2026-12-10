import type { OfferStatus } from '@/generated/enums';
import type { PageMeta } from '@/types/api';

export interface OfferVersion {
    id: number;
    version: number;
    revision?: number;
    title: string;
    status: OfferStatus;
    terms: string;
    terms_document?: Record<string, unknown> | null;
    expires_on: string;
    sent_at?: string | null;
}

export type OfferPageMeta = PageMeta;
