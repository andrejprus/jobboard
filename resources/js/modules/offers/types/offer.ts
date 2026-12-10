import type { PageMeta } from '@/types/api';

export interface OfferVersion {
    id: number;
    version: number;
    revision?: number;
    title: string;
    status: string;
    terms: string;
    terms_document?: Record<string, unknown> | null;
    expires_on: string;
    sent_at?: string | null;
}

export type OfferPageMeta = PageMeta;
