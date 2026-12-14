const localMedia = /^\/api\/v1\/(?:public\/media\/images\/[0-9a-f]{64}|public\/company-media\/\d+\/[0-9a-f-]+\.(?:jpg|png|webp)|(?:public|employer)\/candidates\/\d+\/(?:avatar|cover)|candidate\/profile\/(?:avatar|cover)|auth\/(?:avatar|avatars\/\d+)|admin\/candidates\/\d+\/avatar|admin\/avatar-media\/assets\/\d+\/preview)$/u;

export function imageVariant(source: string, width: number): string {
    if (!localMedia.test(source.split(/[?#]/u, 1)[0])) return source;
    const url = new URL(source, 'http://jobboard.local');
    url.searchParams.set('w', String(width));
    return url.pathname + url.search;
}

export function responsiveMedia(source: string, widths: readonly number[]) {
    const src = imageVariant(source, widths[0]);
    return {
        src,
        srcset: src === source ? undefined : widths.map((width) => `${imageVariant(source, width)} ${width}w`).join(', '),
    };
}
