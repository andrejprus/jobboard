declare module 'virtual:tabler-icon-loader' {
    import type { Component } from 'vue';

    export function loadIcon(code: string): Promise<Component | null>;
    export function loadFilled(name: string): Promise<Component | null> | null;
}


declare module 'virtual:tabler-icon-catalog' {
    export const records: readonly [name: string, iconName: string, category: string, tags: string[], aliases: string[]][];
}
