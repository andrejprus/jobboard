let legacyCode = '';

export function rememberLegacyInvitation(fragment: string): void {
    legacyCode = /^#[0-9a-f]{64}$/.test(fragment) ? fragment.slice(1) : '';
}

export function consumeLegacyInvitation(): string {
    const code = legacyCode;
    legacyCode = '';
    return code;
}
