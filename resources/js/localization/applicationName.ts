/** Laravel publishes APP_NAME in the initial document even when the translation API is offline. */
export function applicationName(): string {
    return globalThis.document?.querySelector<HTMLMetaElement>('meta[name="application-name"]')?.content ?? '';
}

export function formatApplicationName(text: string): string {
    return text.replaceAll('{appName}', applicationName);
}
