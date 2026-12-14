import { describe, expect, it } from 'vitest';
import { accountPayload, accountValues, reportValues } from '../catalogFields';
import { catalogTabs, tabItems } from '../catalogTabs';
import { navSections } from '../nav';

const language = { text: key => key };

describe('administrative catalog filters', () => {
    it('keeps administrators last and distinguishes zero from an outstanding request', () => {
        const counts = { all: 8, candidate: 7, employer: 0, admin: 1 };
        const items = tabItems(catalogTabs.users, ['blocked'], { role_counts: counts }, language);
        expect(items.map(item => item.id)).toEqual(['all', 'candidate', 'employer', 'admin']);
        expect(items.map(item => item.count)).toEqual([8, 7, 0, 1]);
        expect(tabItems(catalogTabs.users, [], null, language)[0].count).toBeUndefined();
        expect(items.every(item => item.icon && item.label)).toBe(true);
    });

    it('keeps verification decisions independent from company status', () => {
        const items = tabItems(catalogTabs.verification, ['verified'], { company_status_counts: { draft: 5 } }, language);
        expect(items.find(item => item.id === 'draft')?.count).toBe(5);
        expect(items.some(item => item.id === 'verified')).toBe(false);
        expect(tabItems(catalogTabs.jobs, ['active'], { status_counts: { active: 3 } }, language)[1].count).toBe(3);
    });

    it('keeps the direct route to avatar media and hides its navigation entry', () => {
        expect(navSections.flatMap(section => section.items).find(item => item.id === 'avatar-media'))
            .toMatchObject({ hidden: true, to: '/admin/avatar-media' });
    });
});

describe('editable catalog fields', () => {
    it('sends only changed fields of the nested candidate profile, without read-only access metadata', () => {
        const record = { first_name: 'Ada', last_name: 'Test', email: 'ada@example.test', country_code: 'LT',
            preferred_locale: 'lt', role: 'candidate', profile: { headline: 'Manager', preferences: { salary_min: 1300, currency: 'EUR' } } };
        const form = accountValues(record);
        expect(form.contacts).toBeNull();
        form.profile.headline = '';
        form.profile.preferences.salary_min = 1500;
        form.initialContacts = { phone: '123' };
        form.contacts = { phone: '123' };
        expect(accountPayload(form, record)).toEqual({ first_name: 'Ada', last_name: 'Test',
            profile: { headline: null, preferences: { salary_min: 1500 } } });
        expect(record.profile.preferences.salary_min).toBe(1300);
        form.contacts.phone = '';
        expect(accountPayload(form, record).profile.phone).toBeNull();
        form.role = 'employer';
        expect(accountPayload(form, record)).toEqual({ first_name: 'Ada', last_name: 'Test' });
    });

    it('leaves decision provenance to the server', () => {
        const values = reportValues({ reporter_id: 8, target_id: 11, resolved_by: 3, resolved_at: 'yesterday' });
        expect(values).toMatchObject({ reporter_id: 8, target_id: 11, status: 'open' });
        expect(values).not.toHaveProperty('resolved_by');
        expect(values).not.toHaveProperty('resolved_at');
    });
});
