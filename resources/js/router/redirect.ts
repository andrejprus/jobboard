import { fromPageUrl } from './pageAddress';

// Where to go after logging in: only same-site paths ("/profile"), never another origin
// ("//evil.example", "https://evil.example", "/\evil.example").
export function safeRedirect(target: unknown, fallback = '/jobs'): string {
    if (typeof target !== 'string' || !target.startsWith('/') || target.startsWith('//')
        || target.startsWith('/\\') || /\p{Cc}/u.test(target)) {
        return fallback;
    }
    return fromPageUrl(target);
}
