import { expect, it } from 'vitest';
import { formatCurrency, formatDate, formatNumber, formatRelative, setDateFormats } from '@/localization/format';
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

it('uses the original number for plural selection and the interface locale for its display', () => {
    const i18n = createInterfaceI18n().global;
    i18n.setLocaleMessage('ar', messageFunctions({
        'notifications.unreadCount': '{count} notification | {count} notifications',
        'notifications.details': 'For {name}: {count}',
    }, 'ar', { 'notifications.unreadCount': 'en' }));
    i18n.locale.value = 'ar';
    const amount = new Intl.NumberFormat('ar').format(12345);

    expect(i18n.t('notifications.unreadCount', { count: 12345 })).toBe(`${amount} notifications`);
    expect(i18n.t('notifications.details', { count: 12345, name: 'Łukasz <CV>' })).toBe(`For Łukasz <CV>: ${amount}`);
});

it('keeps civil dates intact while formatting event instants in the selected calendar context', () => {
    const options = { dateStyle: 'medium', timeZone: 'America/Los_Angeles' };
    expect(formatDate('2026-03-15', options, 'en')).toBe('03/15/2026');
    expect(formatDate('2026-03-15T00:00:00Z', options, 'en')).toBe('03/14/2026');
    expect(formatDate('2026-02-31', options, 'en')).toBe('');
});

it('uses administrator-selected numeric date formats per interface locale', () => {
    setDateFormats({ lt: 'year_month_day_dash', en: 'month_day_year_slash', de: 'day_month_year_dot' });

    expect(formatDate('2026-03-15', { dateStyle: 'medium' }, 'lt')).toBe('2026-03-15');
    expect(formatDate('2026-03-15', { dateStyle: 'medium' }, 'en')).toBe('03/15/2026');
    expect(formatDate('2026-03-15', { dateStyle: 'medium' }, 'de')).toBe('15.03.2026');
    expect(formatDate('2026-03-15', { dateStyle: 'medium' }, 'xx')).toBe('15/03/2026');
    expect(formatDate('2026-03-15T12:30:00Z', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' }, 'lt'))
        .toBe('2026-03-15 12:30');

    setDateFormats({});
});
