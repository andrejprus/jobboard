import type { EditorField } from '@/components/editors/UiEditorFields.vue';

type Option = { value: string; label: string };
type Translate = (key: string) => string;

export function languageFields(t: Translate, directions: Option[], languages: Option[]): EditorField[] {
    const placeholder = t('translations.settings.automatic');
    return [
        { key: 'name', kind: 'text', icon: 'languages', label: t('admin.ui.language-name'), required: true, trim: true, max: 80 },
        { key: 'native_name', kind: 'text', icon: 'languages', label: t('translations.settings.native_name'), trim: true, max: 80 },
        { key: 'direction', kind: 'select', label: t('translations.settings.direction'), options: directions, placeholder, emptyValue: null },
        { key: 'fallback_locale', kind: 'select', label: t('translations.fields.fallback'), options: languages, flagKind: 'language', placeholder, emptyValue: null },
        { key: 'sort_order', kind: 'number', label: t('translations.settings.sort_order'), min: 0, max: 10000, required: true },
    ];
}

export function languageFlags(t: Translate): EditorField[] {
    return [
        { key: 'active', kind: 'flag', icon: 'verification', label: t('common.ui.active') },
        { key: 'is_default', kind: 'flag', icon: 'languages', label: t('admin.ui.default-language') },
        { key: 'is_required', kind: 'flag', icon: 'confirm', label: t('translations.settings.required') },
    ];
}
