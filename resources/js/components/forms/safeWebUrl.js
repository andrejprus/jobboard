import { hasUnsafeUrlCharacters } from '@/utils/url';

export function safeWebUrl(value) {
    if (typeof value !== 'string') return null;
    const address = value.trim();
    if (address.length > 2048 || !/^https?:\/\//i.test(address) || hasUnsafeUrlCharacters(address) || address.includes('\x7f')) return null;
    try {
        const url = new URL(address);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password && url.href.length <= 2048
            ? url.href : null;
    } catch {
        return null;
    }
}
