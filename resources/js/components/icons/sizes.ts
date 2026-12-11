export const iconSizes = {
    metadata: 12,
    inline: 16,
    button: 18,
    navigation: 20,
    primary: 24,
    category: 32,
    information: 48,
    empty: 64,
} as const;

export type IconSizeRole = keyof typeof iconSizes;
export type IconSize = IconSizeRole | typeof iconSizes[IconSizeRole] | 'xs' | 'sm' | 'md' | 'lg' | 'xl';

const aliases = { xs: 'metadata', sm: 'inline', md: 'navigation', lg: 'primary', xl: 'category' } as const;
const roles = Object.keys(iconSizes) as IconSizeRole[];

export function iconSizeRole(size: IconSize): IconSizeRole {
    if (typeof size === 'string' && Object.hasOwn(aliases, size)) return aliases[size as keyof typeof aliases];
    return roles.find((role) => role === size || iconSizes[role] === size) ?? 'inline';
}
