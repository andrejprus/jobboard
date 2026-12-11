import { ContactMessageCategory } from '@/generated/enums';

export const contactCategories = Object.values(ContactMessageCategory);

export type ContactCategory = typeof contactCategories[number];

export function contactCategory(value: unknown): ContactCategory | '' {
    return contactCategories.find((category) => category === value) ?? '';
}
