import { describe, expect, it } from 'vitest';
import { takeInitialPublication } from '@/modules/public/content/initialPublication';

const entry = { slug: 'privacy', title: 'Privacy', body: 'Policy', body_document: null, locale: 'en' };

function embed(text, path = location.pathname, locale = 'en') {
    const node = document.createElement('script');
    node.id = 'initial-publication';
    node.type = 'application/json';
    node.dataset.path = path;
    node.dataset.locale = locale;
    node.textContent = text;
    document.head.append(node);
}

describe('first document publication', () => {
    it('consumes the matching document once, including a confirmed absence', () => {
        for (const document of [entry, null]) {
            embed(JSON.stringify({ slug: 'privacy', entry: document }));
            expect(takeInitialPublication('privacy', 'en')).toEqual(document);
            expect(takeInitialPublication('privacy', 'en')).toBeUndefined();
        }
    });

    it('requests fresh data when the path, language or document has changed or data is incomplete', () => {
        const payload = JSON.stringify({ slug: 'privacy', entry });
        for (const args of [
            [payload, '/elsewhere'], [payload, location.pathname, 'lt'], ['{'], ['{}'],
            [JSON.stringify({ slug: 'terms', entry })],
            [JSON.stringify({ slug: 'privacy', entry: { ...entry, slug: 'terms' } })],
            [JSON.stringify({ slug: 'privacy', entry: { ...entry, body_document: {} } })],
        ]) {
            embed(...args);
            expect(takeInitialPublication('privacy', 'en')).toBeUndefined();
            expect(document.getElementById('initial-publication')).toBeNull();
        }
    });
});
