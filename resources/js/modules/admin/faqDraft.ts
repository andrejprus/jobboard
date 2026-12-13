import { localizationApi } from '@/api/localization';
import { bundledMessages, hasBundledMessages } from '@/localization/messages';
import { faqSlug, starterQuestions, writeFaq } from '@/modules/public/content/faq';

export async function starterFaqDraft(locale: string, signal: AbortSignal) {
    if (!hasBundledMessages(locale)) {
        return { slug: faqSlug, locale, title: '', body_document: writeFaq([{ question: '', answer: '' }]) };
    }
    const groups = ['auth', 'home', 'faq'];
    const [{ entries }, response] = await Promise.all([
        bundledMessages(locale, groups),
        localizationApi.translations(locale, groups, signal, true),
    ]);
    const messages: Record<string, string> = { ...entries, ...response.data.data.entries };
    const text = (key: string) => messages[key];
    return { slug: faqSlug, locale, title: text('home.faq.title'), body_document: writeFaq(starterQuestions(text)) };
}
