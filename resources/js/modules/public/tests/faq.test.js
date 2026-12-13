import { describe, expect, it } from 'vitest';
import { readFaq, starterQuestions, writeFaq } from '../content/faq';
import topics from '../content/faq-topics.json';

const catalogs = import.meta.glob('../../../localization/locales/*.json', { eager: true, import: 'default' });

describe('FAQ publications', () => {
    it.each(Object.entries(catalogs))('provides a complete editable translation for %s', (_, messages) => {
        const rows = starterQuestions((key) => messages[key]);
        const titles = Object.keys(topics).map((id) => messages['faq.categories.' + id]);
        expect(new Set(titles).size).toBe(titles.length);
        expect(rows).toHaveLength(Object.values(topics).flat().length);
        expect(new Set(rows.map((item) => item.question)).size).toBe(rows.length);
        expect(rows.every((item) => item.category?.trim() && item.question?.trim() && item.answer?.trim())).toBe(true);
        const document = writeFaq(rows);
        expect(readFaq(document)).toEqual(rows);
        expect(document.content.filter((item) => item.attrs?.level === 2)).toHaveLength(titles.length);
        expect(document.content.map((block) => block.content[0].text).join('\n').length).toBeLessThanOrEqual(20000);
    });

    it('can regroup a legacy document without losing answers, blank lines or ungrouped questions', () => {
        const rows = [{ question: 'Q', answer: 'First\n\nLast' }, { question: 'Q2', answer: 'A2' }];
        const legacy = writeFaq(rows);
        expect(legacy.content.filter((item) => item.attrs?.level === 2)).toHaveLength(2);
        expect(readFaq(legacy)).toEqual(rows);
        const mixed = [{ ...rows[0], category: 'Topic' }, rows[1], { ...rows[1], question: 'Q3', category: 'Topic' }];
        expect(readFaq(writeFaq(mixed))).toEqual(mixed);
    });

    it('keeps unsupported rich text in the original editor without discarding formatting', () => {
        const document = writeFaq([{ question: 'Q', answer: 'A' }]);
        document.content[1].content[0].marks = [{ type: 'bold' }];
        expect(readFaq(document)).toBeNull();
        expect(readFaq({ type: 'doc', content: [document.content[0]] })).toBeNull();
    });
});
