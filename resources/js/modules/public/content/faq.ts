import topics from './faq-topics.json';

export interface FaqQuestion {
    category?: string;
    question: string;
    answer: string;
}

export const faqSlug = 'faq';

export function starterQuestions(t: (key: string) => string): FaqQuestion[] {
    return Object.entries(topics).flatMap(([group, entries]) => {
        const category = t('faq.categories.' + group);
        return entries.map((topic) => {
            if (topic.startsWith('home.faq.')) {
                const name = topic.slice('home.faq.'.length);
                return { category, question: t(`home.faq.${name}Title`), answer: t(`home.faq.${name}Text`) };
            }
            if (topic.startsWith('auth.registration.')) return { category, question: t(topic + 'Question'), answer: t(topic + 'Answer') };
            return { category, question: t(`faq.entries.${topic}.question`), answer: t(`faq.entries.${topic}.answer`) };
        });
    });
}

function node(value: unknown): Record<string, unknown> | null {
    return value !== null && typeof value === 'object' && !Array.isArray(value) ? value as Record<string, unknown> : null;
}

function inlineText(block: Record<string, unknown>): string | null {
    if (block.content === undefined) return '';
    if (!Array.isArray(block.content)) return null;
    const parts: string[] = [];
    for (const value of block.content) {
        const segment = node(value);
        if (segment?.type !== 'text' || typeof segment.text !== 'string' || segment.marks !== undefined) return null;
        parts.push(segment.text);
    }
    return parts.join('');
}

function level(block: Record<string, unknown> | null) {
    return block?.type === 'heading' ? node(block.attrs)?.level : undefined;
}

// Previously a level-two heading was a question. Only a following level-three
// heading turns it into a category, so existing publications remain editable.
export function readFaq(value: unknown): FaqQuestion[] | null {
    const document = node(value);
    if (document?.type !== 'doc' || !Array.isArray(document.content)) return null;
    const rows: FaqQuestion[] = [];
    let category: string | undefined;
    let answer: string[] | undefined;
    for (const [index, raw] of document.content.entries()) {
        const block = node(raw);
        if (!block) return null;
        const text = inlineText(block);
        if (text === null) return null;
        if (block.type === 'paragraph' && answer) {
            answer.push(text);
            continue;
        }
        if (answer) {
            if (!answer.length) return null;
            rows[rows.length - 1].answer = answer.join('\n');
            answer = undefined;
        }
        if (level(block) === 2) {
            if (level(node(document.content[index + 1])) === 3) {
                category = text;
                continue;
            }
            category = undefined;
        } else if (level(block) !== 3 || category === undefined) return null;
        rows.push({ ...(category !== undefined && { category }), question: text, answer: '' });
        answer = [];
    }
    if (!answer?.length) return null;
    rows[rows.length - 1].answer = answer.join('\n');
    return rows;
}

export function writeFaq(questions: FaqQuestion[]) {
    const content = (text: string) => text ? [{ type: 'text', text }] : undefined;
    const heading = (level: number, text: string) => ({ type: 'heading', attrs: { level }, content: content(text) });
    return {
        type: 'doc',
        content: questions.flatMap(({ category, question, answer }, index) => [
            ...(category && questions[index - 1]?.category !== category ? [heading(2, category)] : []),
            heading(category ? 3 : 2, question),
            ...answer.split('\n').map((line) => ({ type: 'paragraph', content: content(line) })),
        ]),
    };
}

export function isFaqComplete(value: unknown): boolean {
    const rows = readFaq(value);
    return rows === null || rows.every(({ question, answer }) => Boolean(question.trim() && answer.trim()));
}
