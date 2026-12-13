import type { PlatformThemeTokens, PlatformThemeTypography } from '@/types/openapi.generated';

export const tokenLabels = {
    primary: 'platform_theme.colors.primary',
    'primary-hover': 'platform_theme.colors.primary-hover',
    'primary-active': 'platform_theme.colors.primary-active',
    'on-primary': 'platform_theme.colors.on-primary',
    canvas: 'platform_theme.colors.canvas',
    surface: 'platform_theme.colors.surface',
    'surface-muted': 'platform_theme.colors.surface-muted',
    text: 'platform_theme.colors.text',
    'text-secondary': 'platform_theme.colors.text-secondary',
    'text-muted': 'platform_theme.colors.text-muted',
    'input-border': 'platform_theme.colors.input-border',
} as const satisfies Record<keyof PlatformThemeTokens, string>;
export const roles = Object.keys(tokenLabels) as Array<keyof PlatformThemeTokens>;
export const colorGroups = [
    { label: 'platform_theme.groups.actions', roles: ['primary', 'primary-hover', 'primary-active', 'on-primary'] },
    { label: 'platform_theme.groups.surfaces', roles: ['canvas', 'surface', 'surface-muted'] },
    { label: 'platform_theme.groups.content', roles: ['text', 'text-secondary', 'text-muted', 'input-border'] },
] as const satisfies readonly { label: string; roles: readonly (keyof PlatformThemeTokens)[] }[];
export const typographyFields = {
    page_heading: { label: 'platform_theme.typography.page_heading', property: '--ui-font-page' },
    section_heading: { label: 'platform_theme.typography.section_heading', property: '--ui-font-section' },
    card_heading: { label: 'platform_theme.typography.card_heading', property: '--ui-font-card' },
    body_text: { label: 'platform_theme.typography.body_text', property: '--ui-font-body' },
} as const satisfies Record<keyof PlatformThemeTypography, { label: string; property: string }>;
export const typographyRoles = Object.keys(typographyFields) as Array<keyof PlatformThemeTypography>;
export const minimumTypeSize = 100;
export const maximumTypeSize = 125;
export const defaultTypography = {
    page_heading: minimumTypeSize,
    section_heading: minimumTypeSize,
    card_heading: minimumTypeSize,
    body_text: minimumTypeSize,
};
export function validTypeSize(value: number | null): value is number {
    return typeof value === 'number' && Number.isInteger(value) && value >= minimumTypeSize && value <= maximumTypeSize;
}

export function validColor(value: string | undefined): value is string {
    return typeof value === 'string' && /^#[0-9a-f]{6}$/iu.test(value);
}
