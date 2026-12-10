import { publicEnumChoices } from '@/generated/enums';
import type { PublicEnumGroup } from '@/generated/enums';

type EnumValue<Group extends PublicEnumGroup> = (typeof publicEnumChoices)[Group][number];
type Translate = (key: string, value: string) => string | undefined;

export interface EnumOptionRestrictions {
    allowed?: readonly string[];
    excluded?: readonly string[];
    disabled?: readonly string[];
}

export function enumLabel(group: PublicEnumGroup, value: string, translate: Translate): string {
    return translate(`enums.${group}.${value.toLowerCase()}`, value) ?? value;
}

export function enumOptions<Group extends PublicEnumGroup>(
    group: Group,
    translate: Translate,
    restrictions: EnumOptionRestrictions = {},
) {
    const values: readonly EnumValue<Group>[] = publicEnumChoices[group];

    return values.filter((value) => (!restrictions.allowed || restrictions.allowed.includes(value))
        && !restrictions.excluded?.includes(value))
        .map((value) => ({
            value,
            label: enumLabel(group, value, translate),
            disabled: restrictions.disabled?.includes(value) ?? false,
        }));
}
