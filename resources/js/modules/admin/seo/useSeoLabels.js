import { useLanguageStore } from '@/stores/language';
import { formatDate } from '@/localization/format';

export function useSeoLabels(section) {
    const language = useLanguageStore();
    const { text: t } = language;
    const sectionLabel = (key) => t(`seo_admin.sections.${key}`, key);
    const fieldLabel = (key) => t(`seo_admin.fields.${key}`, key.replaceAll('_', ' '));

    function valueLabel(key, value) {
        if (value == null || value === '') return '—';
        if (typeof value === 'boolean') return t(value ? 'admin.ui.enabled' : 'admin.ui.disabled');
        if (key.endsWith('_at')) return formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }, language.current);
        if (key === 'section') return sectionLabel(value);
        if (key === 'type' && section === 'templates') return t(`seo_admin.types.${value}`, value);
        if (key === 'operation') return t(`seo_admin.operations.${value}`, value);
        if (key === 'check') return t(`seo_admin.checks.${value}`, value);
        if (key === 'status' && section === 'indexing') return t(`seo_admin.indexing_status.${value}`, value);
        if (key === 'status' && section === 'redirects') return t(`enums.seo_redirect_status.${value}.label`, String(value));
        return typeof value === 'object' ? JSON.stringify(value, null, 2) : String(value);
    }

    function rowLabel(row) {
        if (section === 'revisions') return `${valueLabel('operation', row.operation)} · ${sectionLabel(row.section)}`;
        if (section === 'templates') return `${valueLabel('type', row.type)} · ${row.locale}`;
        return row.title || row.path || row.source_path || row.url || row.site_name || row.locale || valueLabel('check', row.check);
    }

    return { fieldLabel, valueLabel, rowLabel, sectionLabel };
}
