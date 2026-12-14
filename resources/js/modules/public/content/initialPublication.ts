import { fromPageUrl } from '@/router/pageAddress';
import type { PublishedLegalContentResponse } from '@/types/openapi.generated';
import type { PublicPolicy } from '../api';

type Publication = PublishedLegalContentResponse['data'];

// undefined asks the API, null is a confirmed absence (built-in FAQ or editorial notice).
export function takeInitialPublication(slug: PublicPolicy | 'faq', locale: string): Publication | null | undefined {
    const node = document.getElementById('initial-publication');
    if (!node) return;
    node.remove();
    if (node.dataset.path !== fromPageUrl(location.pathname).split('?')[0] || node.dataset.locale !== locale) return;
    try {
        const payload = JSON.parse(node.textContent ?? '');
        if (payload?.slug !== slug) return;
        const entry = payload.entry;
        if (entry === null) return null;
        if (entry?.slug !== slug || typeof entry.locale !== 'string' || typeof entry.title !== 'string'
            || typeof entry.body !== 'string' || (entry.body_document !== null && !Array.isArray(entry.body_document?.content))) return;
        return entry;
    } catch { /* Retry through the API on malformed or incomplete JSON. */ }
}
