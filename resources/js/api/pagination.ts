type PaginationResponse = { headers?: unknown };

export function nextPageParameters(response: PaginationResponse | null | undefined): Record<string, string> | null {
    const headers = response?.headers;
    if (!headers || typeof headers !== 'object') return null;
    const value = 'get' in headers && typeof headers.get === 'function' ? headers.get('link') : undefined;
    const link = value ?? ('link' in headers ? headers.link : undefined);
    const next = typeof link === 'string' ? /<([^>]+)>;\s*rel="next"/i.exec(link)?.[1] : null;
    if (!next) return null;

    try {
        return Object.fromEntries(new URL(next, 'https://pagination.invalid').searchParams);
    } catch {
        return null;
    }
}
