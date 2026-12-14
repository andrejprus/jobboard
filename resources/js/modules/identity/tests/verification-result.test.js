import { expect, it, vi } from 'vitest';
import VerifyEmailView from '../pages/VerifyEmailView.vue';
import { mountPage, seeker, employer } from '../../../../../tests/js/helpers';

it.each([
    [null, '/login'],
    [seeker, '/candidate/onboarding'],
    [employer, '/employer/onboarding'],
])('offers one next step after confirmation without rendering a form or email (%s)', async (account, url) => {
    const marker = document.createElement('meta');
    marker.name = 'email-verification';
    marker.content = 'complete';
    document.head.append(marker);
    const user = account && { ...account, email_verified_at: '2026-01-01T10:00:00Z' };
    const { wrapper } = await mountPage(VerifyEmailView, {
        user, path: '/email/verified', props: { verified: true },
        before: auth => { vi.spyOn(auth, 'fetchUser').mockResolvedValue(user); },
    });
    expect(wrapper.get('h1').text()).toBe('Email verified');
    expect(wrapper.findAll('form, input, textarea, select')).toHaveLength(0);
    expect(wrapper.findAll('a, button')).toHaveLength(1);
    expect(wrapper.get('a').attributes('href')).toBe(url);
    expect(wrapper.get('[role="status"]').text()).not.toContain('@');
    expect(marker.isConnected).toBe(false);
    if (user) expect(wrapper.text()).not.toContain(user.email);
});

it('does not trust a verification claim in the address bar', async () => {
    const { wrapper } = await mountPage(VerifyEmailView, { user: null, path: '/email/verified?verified=1', props: { verified: true } });
    expect(wrapper.get('h1').text()).not.toBe('Email verified');
    expect(wrapper.get('a').attributes('href')).toBe('/login');
});
