import { describe, expect, it } from 'vitest';
import { PublicEnumGroup } from '@/generated/enums';
import { enumOptions } from '@/components/forms/enumOptions';

describe('Enum options', () => {
    it('uses the public choices, preserves order and applies workflow availability', () => {
        const options = enumOptions(PublicEnumGroup.ResumeVisibility, (key) => 'localized '+key.split('.').at(-1), {
            allowed: ['private', 'discoverable', 'shared'],
            disabled: ['discoverable'],
        });

        expect(options).toEqual([
            { value: 'private', label: 'localized private', disabled: false },
            { value: 'discoverable', label: 'localized discoverable', disabled: true },
        ]);
    });

    it('can exclude an option for a particular form', () => {
        const options = enumOptions(PublicEnumGroup.ResumeTemplate, () => undefined, {
            excluded: ['modern'],
        });

        expect(options.map(({ value, label }) => [value, label])).toEqual([
            ['classic', 'classic'], ['compact', 'compact'],
        ]);
    });
});
