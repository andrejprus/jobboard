export const tableDensities = ['compact', 'comfortable', 'spacious'];
export const columnWidths = ['narrow', 'standard', 'wide'];
export const defaultTableDensity = 'comfortable';
export const tableViewNameLimit = 40;
export const tableViewLimit = 10;

const viewNamePattern = /^[\p{L}\p{N}][\p{L}\p{N}\p{M} .,'’()_-]*$/u;
const storageLengthLimit = 32768;

export function tablePreferenceKey(userId, tableKey) {
    return userId != null && tableKey
        ? `jobboard:table:v1:${encodeURIComponent(userId)}:${encodeURIComponent(tableKey)}` : '';
}

export function tableViewName(value) {
    if (typeof value !== 'string') return '';
    const name = value.trim().normalize('NFC');
    return name.length <= tableViewNameLimit && viewNamePattern.test(name) ? name : '';
}

function allowedKeys(value, columns) {
    return Array.isArray(value) ? [...new Set(value.filter((key) => columns.has(key)))] : [];
}

function normalizeTablePreferences(value, columns) {
    const all = new Set(columns.map(({ id }) => id));
    const optional = new Set(columns.filter(({ enableHiding }) => enableHiding).map(({ id }) => id));
    const adjustable = columns.filter(({ enablePinning }) => enablePinning);
    const presentation = (source) => {
        const hidden = allowedKeys(source?.hidden, optional);
        const sizes = Object.fromEntries(adjustable.flatMap(({ id }) =>
            columnWidths.includes(source?.sizes?.[id]) ? [[id, source.sizes[id]]] : []));
        const pinned = adjustable.some(({ id }) => id === source?.pinned) && !hidden.includes(source.pinned)
            ? source.pinned : '';
        return {
            order: allowedKeys(source?.order, all),
            hidden,
            density: tableDensities.includes(source?.density) ? source.density : defaultTableDensity,
            ...(Object.keys(sizes).length ? { sizes } : {}),
            ...(pinned ? { pinned } : {}),
        };
    };
    const current = presentation(value);
    const views = [];
    const names = new Set();
    for (const candidate of Array.isArray(value?.views) ? value.views.slice(0, tableViewLimit) : []) {
        const name = tableViewName(candidate?.name);
        if (!name || names.has(name.toLowerCase())) continue;
        views.push({ name, ...presentation(candidate) });
        names.add(name.toLowerCase());
    }
    const active = views.find(({ name }) => name === value?.active);
    const sameKeys = (first, second) => first.length === second.length && first.every((key, index) => key === second[index]);
    return {
        ...current,
        views,
        active: active?.density === current.density && active.pinned === current.pinned
            && sameKeys(active.order, current.order) && sameKeys(active.hidden, current.hidden)
            && JSON.stringify(active.sizes) === JSON.stringify(current.sizes)
            ? active.name : '',
    };
}

export function readTablePreferences(key, columns) {
    try {
        const raw = key ? localStorage.getItem(key) : null;
        if (raw && raw.length <= storageLengthLimit) return normalizeTablePreferences(JSON.parse(raw), columns);
    } catch { /* Invalid or unavailable storage falls back to the default layout. */ }
    return normalizeTablePreferences(null, columns);
}

export function writeTablePreferences(key, preferences, columns) {
    if (!key) return false;
    try {
        const value = JSON.stringify(normalizeTablePreferences(preferences, columns));
        if (value.length > storageLengthLimit) return false;
        localStorage.setItem(key, value);
        return true;
    } catch {
        return false;
    }
}
