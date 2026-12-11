import { afterEach, expect, it, vi } from 'vitest';
import { checkConnection } from '@/composables/pwa';

afterEach(() => {
    document.querySelector('meta[name="pwa-connection-url"]')?.remove();
    vi.unstubAllGlobals();
});

it('checks the server-provided URL with a credentialless HEAD request', async () => {
    const fetch = vi.fn().mockResolvedValue({ ok: true });
    vi.stubGlobal('fetch', fetch);
    const signal = new AbortController().signal;
    expect(await checkConnection(signal)).toBe(false);
    expect(fetch).not.toHaveBeenCalled();
    const meta = document.createElement('meta');
    meta.name = 'pwa-connection-url';
    meta.content = '/relocated-availability-check';
    document.head.append(meta);
    expect(await checkConnection(signal)).toBe(true);
    expect(fetch).toHaveBeenCalledWith(meta.content, { method: 'HEAD', credentials: 'omit', cache: 'no-store', signal });
});
