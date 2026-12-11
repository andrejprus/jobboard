import { pageTemplates } from '../generated/pagePaths.ts';

export type PageName = keyof typeof pageTemplates;

/** Used by menus and callers that need an href before a Vue Router instance exists. */
export function pagePath(name: PageName, params: Record<string, string | number> = {}): string {
    return pageTemplates[name].replace(/:([a-zA-Z]\w*)/gu, (_, key: string) => {
        if (params[key] == null || params[key] === '') {
            throw new Error('ROUTE_PARAMETER_MISSING', { cause: { routeName: name, parameter: key } });
        }
        return encodeURIComponent(String(params[key]));
    });
}
