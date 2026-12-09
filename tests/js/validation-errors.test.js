import { describe, expect, it } from 'vitest';
import { validationErrors, validationFieldId } from '@/components/forms/validationErrors';

describe('Laravel error envelope', () => {
    it('keeps array indices and multiple localized messages', () => {
        const errors = validationErrors({ response: { status: 422, data: { errors: {
            'languages.2.code': ['Pasirinkite kalbą.', 'Kalba jau pasirinkta.'],
            unknown: [null, ''],
        } } } });

        expect(errors).toEqual({ 'languages.2.code': ['Pasirinkite kalbą.', 'Kalba jau pasirinkta.'] });
        expect(validationFieldId('languages.2.code', { languages: 'language-list' })).toBe('language-list');
        expect(validationFieldId('languages.2.code', { 'languages.2.code': 'language-3', languages: 'language-list' })).toBe('language-3');
    });

    it('keeps network and forbidden responses outside the field envelope', () => {
        expect(validationErrors({})).toEqual({});
        expect(validationErrors({ response: { status: 403, data: { errors: { name: ['Forbidden'] } } } })).toEqual({});
    });
});
