import { LocationKind } from '@/generated/enums';
import { geographicName } from './labels';

const kinds = { countries: LocationKind.Country, regions: LocationKind.Region, cities: LocationKind.City };

export function directoryEntry(row, branch, ancestors, text) {
    const kind = row.kind ?? kinds[branch];
    const parents = branch === 'search' ? [row.country, row.region].filter(Boolean) : ancestors;
    const trail = [...parents, row];
    const child = kind === LocationKind.City ? null
        : kind === LocationKind.Country && !row.allows_direct_cities ? 'regions' : 'cities';
    const blocked = parents.some(parent => !parent.is_active);
    const context = parents.map(geographicName);
    const label = geographicName(row);
    const value = kind + '-' + row.id;
    const code = trail[0]?.code;
    const description = [
        text(kind), ...context.slice().reverse(), !row.is_active && text('inactive'), blocked && text('parentInactive'),
    ].filter(Boolean).join(' · ');
    return {
        value, kind, trail, row, child, context, blocked, label, code,
        canAdd: Boolean(child && row.is_active && !blocked),
        expandable: Boolean(child && row.has_children),
        option: { value, label, code, description, trail },
    };
}
