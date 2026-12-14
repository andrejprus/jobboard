import { computed } from 'vue';
import { searchReferenceNames, type ProfessionScope } from '@/api/references';
import { useLanguageStore } from '@/stores/language';

type Category = string | number | null;
interface TitleFilters { category_id?: Category; subcategory_id?: Category }

export function useProfessionalSuggestions(options: {
    filters?: () => TitleFilters;
    profession?: () => number | undefined;
} = {}) {
    const language = useLanguageStore();
    const scope = computed<ProfessionScope>(() => {
        const { category_id, subcategory_id } = options.filters?.() ?? {};
        return {
            category_ids: category_id ? [category_id] : undefined,
            subcategory_ids: subcategory_id ? [subcategory_id] : undefined,
        };
    });
    const titleScope = computed(() => JSON.stringify(scope.value));
    type Source = Parameters<typeof searchReferenceNames>[3];
    const loader = (source: () => Source) => (term: string, signal: AbortSignal) =>
        searchReferenceNames(term, language.current, signal, source());
    const loadTitles = loader(() => ({ kind: 'professions', scope: scope.value }));
    const loadPositions = loader(() => ({ kind: 'positions', parentId: options.profession?.() }));
    const loadCertificates = loader(() => ({ kind: 'certifications' }));

    function forField(key: string) {
        switch (key) {
        case 'job_title':
        case 'profession':
        case 'headline':
            return { icon: 'jobs', loadSuggestions: loadTitles, contextKey: titleScope.value };
        case 'specialization':
            return { icon: 'briefcase', loadSuggestions: loadPositions, contextKey: options.profession?.() };
        case 'certificate':
            return { icon: 'verification', loadSuggestions: loadCertificates };
        }
    }

    return { loadTitles, titleScope, forField };
}
