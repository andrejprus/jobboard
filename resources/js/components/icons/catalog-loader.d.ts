declare module 'virtual:lucide-icon-loader' {
    import type { Component } from 'vue';

    export function resolveAlias(code: string): Promise<string | null>;
    export function loadIcon(code: string): Promise<{ glyph: Component; solid: boolean } | null>;
}

declare module 'virtual:lucide-icon-catalog' {
    export const records: readonly [name: string, iconName: string, category: string, tags: string[], aliases: string[]][];
}

declare module 'virtual:lucide-icon-aliases' {
    export const aliases: Readonly<Record<string, string>>;
}
