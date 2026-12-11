export function safeWebUrl(value) {
    if (typeof value !== 'string') return null;
    const address = value.trim();
    if (!/^https?:\/\//i.test(address) || /[\x00-\x20\x7f\\]/.test(address) || address.length > 2048) return null;
    try {
        const url = new URL(address);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password && url.href.length <= 2048
            ? url.href : null;
    } catch {
        return null;
    }
}
