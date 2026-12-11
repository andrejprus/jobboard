export const isCallingCode = (value) => typeof value === 'string' && /^\+[1-9]\d{0,3}$/u.test(value);

export function withCallingCode(value, code, availableCodes) {
    const text = String(value ?? '').trim();
    if (!isCallingCode(code)) return text;
    if (!text.startsWith('+')) return text ? `${code} ${text}` : code;

    const previous = [...availableCodes].filter(isCallingCode)
        .sort((first, second) => second.length - first.length).find((option) => text.startsWith(option));
    if (!previous || previous === code) return text;
    const local = text.slice(previous.length).trim();
    return local ? `${code} ${local}` : code;
}

export function safePhoneUri(value) {
    if (typeof value !== 'string' || !/^\+?\d[\d ().-]*\d$/u.test(value.trim())) return undefined;
    const number = value.replace(/[^+\d]/gu, '');
    return /^\+?\d{6,15}$/u.test(number) ? `tel:${number}` : undefined;
}
