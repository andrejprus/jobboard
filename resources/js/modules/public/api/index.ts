import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { ContactMessageRequest, ContactReceiptResponse, PublishedLegalContentResponse, PublicHomeResponse } from '@/types/openapi.generated';

export const loadPublicSettings = (...request: [options?: RequestOptions]) =>
    api.get('/v1/public/settings', ...request);

export const loadPublicHome = (options: RequestOptions) => api.get<PublicHomeResponse>('/v1/public/home', options);

export const loadPublicContent = (slug: 'privacy' | 'terms' | 'faq', options?: RequestOptions) =>
    api.get<PublishedLegalContentResponse>(`/v1/public/content/${slug}`, options);

export const loadLegalDocument = (slug: 'privacy' | 'terms', options?: RequestOptions) => loadPublicContent(slug, options);

export function sendContactMessage(input: ContactMessageRequest, options: RequestOptions) {
    return api.post<ContactReceiptResponse>('/v1/public/contact', input, options);
}
