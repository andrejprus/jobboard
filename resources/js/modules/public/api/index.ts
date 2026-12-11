import api from '@/api/client';
import type { RequestOptions } from '@/api/client';
import type { ContactMessageRequest, ContactReceiptResponse, PublishedLegalContentResponse, PublicHomeResponse } from '@/types/openapi.generated';

export const loadPublicSettings = (...request: [options?: RequestOptions]) =>
    api.get('/v1/public/settings', ...request);

export const loadPublicHome = (options: RequestOptions) => api.get<PublicHomeResponse>('/v1/public/home', options);

export type PublicPolicy = 'privacy' | 'terms' | 'cookies' | 'accessibility';

export const loadPublicContent = (slug: PublicPolicy | 'faq', options?: RequestOptions) =>
    api.get<PublishedLegalContentResponse>(`/v1/public/content/${slug}`, options);

export const loadLegalDocument = (slug: PublicPolicy, options?: RequestOptions) => loadPublicContent(slug, { ...options, cache: false });

export function sendContactMessage(input: ContactMessageRequest, options: RequestOptions) {
    return api.post<ContactReceiptResponse>('/v1/public/contact', input, options);
}
