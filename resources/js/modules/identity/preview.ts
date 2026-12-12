import { setApiSession } from '@/api/client';

const roles = ['admin', 'candidate', 'employer'] as const;
export type DemoAccounts = Record<typeof roles[number], { email: string; password: string }>;

export function previewAccounts(): DemoAccounts | null {
    const payload = document.getElementById('preview-sign-in')?.textContent;
    if (!payload) return null;
    try {
        const accounts = JSON.parse(payload);
        if (!accounts || Object.keys(accounts).length !== roles.length) return null;
        return roles.every(role => accounts[role]?.email === role + '@preview.invalid'
            && typeof accounts[role].password === 'string' && accounts[role].password.length > 0) ? accounts : null;
    } catch {
        return null;
    }
}

export function inPreview(): boolean {
    return typeof document !== 'undefined' && document.cookie.split('; ').includes('jobboard_demo=1');
}

export function setPreview(enabled: boolean) {
    if (enabled === inPreview()) return;
    document.cookie = enabled
        ? 'jobboard_demo=1; Path=/; Secure; SameSite=Lax'
        : 'jobboard_demo=; Max-Age=0; Path=/; Secure; SameSite=Lax';
    // Never share cached responses or a pending CSRF request across the two sessions.
    setApiSession(null, true);
}
