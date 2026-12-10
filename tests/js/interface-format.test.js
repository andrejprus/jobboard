import { expect, it } from 'vitest';
import { formatCurrency, formatDate, formatNumber, formatRelative } from '@/localization/format';
import { createInterfaceI18n, messageFunctions } from '@/localization/messages';

it('formats dates, relative periods, precise amounts and numbers in the selected locale', () => {
    expect(formatNumber(1234.56, undefined, 'de')).toBe('1.234,56');
    expect(formatCurrency('15.5', 'EUR', undefined, 'de')).toContain('15,50');
    expect(formatDate('2026-03-15', { dateStyle: 'medium' }, 'de')).toBe('15.03.2026');
    expect(formatRelative(-1, 'day', 'ru')).toBe('вчера');
    expect(formatDate('invalid', { dateStyle: 'medium' }, 'en')).toBe('');
});

it('selects plural categories for the current locale while preserving named values', () => {
    const i18n = createInterfaceI18n().global;
    i18n.setLocaleMessage('ru', messageFunctions({
        'messages.summary': '{count} письмо | {count} письма | {count} писем | {count} письма',
    }, 'ru'));
    i18n.locale.value = 'ru';

    expect([1, 2, 5, 21].map((count) => i18n.t('messages.summary', { count })))
        .toEqual(['1 письмо', '2 письма', '5 писем', '21 письмо']);
});
