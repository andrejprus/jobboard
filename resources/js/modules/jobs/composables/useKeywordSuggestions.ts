import { computed } from 'vue';
import { searchReferenceNames } from '@/api/references';
import { searchSkills } from '@/api/skills';
import { useLanguageStore } from '@/stores/language';
import { selectedIds, type SearchSelection } from '../utils/searchFilters';

export function useKeywordSuggestions(filters: () => SearchSelection | undefined) {
    const language = useLanguageStore();
    const scope = computed(() => {
        const selected = filters() ?? {};
        const categories = selectedIds(selected, 'category_id');
        const branches = selectedIds(selected, 'subcategory_id');
        return {
            category_ids: categories.length ? categories : undefined,
            subcategory_ids: branches.length ? branches : undefined,
        };
    });
    const contextKey = computed(() => JSON.stringify(scope.value));

    async function loadSuggestions(query: string, signal: AbortSignal) {
        // The reference API accepts shorter queries than the free-text job search.
        if (signal.aborted || Array.from(query).length > 100) return [];
        const locale = language.current;
        const [professions, skills] = await Promise.allSettled([
            searchReferenceNames(query, locale, signal, { kind: 'professions', scope: scope.value }),
            searchSkills(query, locale, signal),
        ]);
        if (signal.aborted || locale !== language.current) return [];
        const suggestions = [];
        if (professions.status === 'fulfilled') {
            const group = language.text('jobs.discovery.professions');
            for (const name of professions.value) suggestions.push({ value: name, group, icon: 'briefcase' });
        }
        if (skills.status === 'fulfilled') {
            const group = language.text('common.ui.skills');
            for (const { name } of skills.value) suggestions.push({ value: name, group, icon: 'skills' });
        }
        // Keep usable matches when only one directory is down.
        if (!suggestions.length) {
            if (professions.status === 'rejected') throw professions.reason;
            if (skills.status === 'rejected') throw skills.reason;
        }
        return suggestions;
    }

    return { contextKey, loadSuggestions };
}
