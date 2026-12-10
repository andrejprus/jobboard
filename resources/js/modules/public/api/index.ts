import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { ContactMessageRequest, ContactReceiptResponse, PublicHomeResponse } from '@/types/openapi.generated';
import type { ApiEnvelope } from '@/types/api';

export const loadPublicSettings = (...request: [options?: RequestOptions]) =>
    api.get('/v1/public/settings', ...request);

export const loadPublicHome = (options: RequestOptions) => api.get<PublicHomeResponse>('/v1/public/home', options);

type LegalDocument = { title: string; body: string; body_document: Record<string, unknown> | null; locale: string };

export const loadLegalDocument = (slug: 'privacy' | 'terms', options?: RequestOptions) =>
    api.get<ApiEnvelope<LegalDocument>>(`/v1/public/content/${slug}`, options);

export function sendContactMessage(input: ContactMessageRequest, options: RequestOptions) {
    return api.post<ContactReceiptResponse>('/v1/public/contact', input, options);
}
