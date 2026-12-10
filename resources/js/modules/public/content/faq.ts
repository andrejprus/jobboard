export interface FaqQuestion {
    question: string;
    answer: string;
}

export const faqSlug = 'faq';

export function starterQuestions(text: (key: string) => string): FaqQuestion[] {
    const questions = (topics: string[]) => topics.map((topic) => ({
        question: text(`faq.entries.${topic}.question`),
        answer: text(`faq.entries.${topic}.answer`),
    }));
    return [
        { question: text('home.faq.browseTitle'), answer: text('home.faq.browseText') },
        ...questions(['register', 'password', 'verification', 'language', 'security', 'filters', 'directories', 'saveJob', 'savedSearch', 'share', 'closing']),
        { question: text('home.faq.applyTitle'), answer: text('home.faq.applyText') },
        ...questions(['resume', 'resumeAccess', 'profileVisibility', 'applications', 'interviews', 'offers', 'privacyRequests']),
        { question: text('home.faq.publishTitle'), answer: text('home.faq.publishText') },
        ...questions(['invitation', 'switchCompany', 'manageJobs', 'pipeline', 'verifyCompany', 'findCandidates', 'reportJob', 'contact', 'changes']),
    ];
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

export function readFaq(value: unknown): FaqQuestion[] | null {
    const document = node(value);
    if (document?.type !== 'doc' || !Array.isArray(document.content)) return null;
    const rows: { question: string; paragraphs: string[] }[] = [];
    for (const value of document.content) {
        const block = node(value);
        if (block === null) return null;
        const text = inlineText(block);
        if (text === null) return null;
        if (block.type === 'heading' && node(block.attrs)?.level === 2) {
            rows.push({ question: text, paragraphs: [] });
        } else if (block.type === 'paragraph' && rows.length) {
            rows.at(-1)?.paragraphs.push(text);
        } else {
            return null;
        }
    }
    if (!rows.length || rows.some(({ paragraphs }) => !paragraphs.length)) return null;
    return rows.map(({ question, paragraphs }) => ({ question, answer: paragraphs.join('\n') }));
}

export function writeFaq(questions: FaqQuestion[]) {
    const content = (text: string) => text ? [{ type: 'text', text }] : undefined;
    return {
        type: 'doc',
        content: questions.flatMap(({ question, answer }) => [
            { type: 'heading', attrs: { level: 2 }, content: content(question) },
            ...answer.split('\n').map((line) => ({ type: 'paragraph', content: content(line) })),
        ]),
    };
}
