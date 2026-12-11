import { describe, expect, it } from 'vitest';
import { readableValue } from '../../resources/js/modules/admin/workbench';

describe('administrator catalog and record labels', () => {
    const entries = {
        'enums.report_reason.misleading.label': 'Klaidinanti informacija',
        'enums.report_priority.urgent.label': 'Skubus',
        'enums.profile_audience.applications_only.label': 'Įmonės, į kurias kandidatavau',
        'enums.company_size.10_49.label': '10–49 darbuotojai',
    };
    const language = { current: 'lt', text: (key) => entries[key] };

    it('resolves moderation, profile access and company size through their respective catalogs', () => {
        expect(readableValue('reason', 'misleading', language)).toBe(entries['enums.report_reason.misleading.label']);
        expect(readableValue('priority', 'urgent', language)).toBe(entries['enums.report_priority.urgent.label']);
        expect(readableValue('visibility', 'applications_only', language)).toBe(entries['enums.profile_audience.applications_only.label']);
        expect(readableValue('size', '10-49', language)).toBe(entries['enums.company_size.10_49.label']);
        expect(readableValue('size', 'Apie dvidešimt darbuotojų', language)).toBe('Apie dvidešimt darbuotojų');
    });
});
