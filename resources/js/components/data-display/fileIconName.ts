import type { IconName } from '@/components/icons/registry';

const mimeIcons = new Map<string, IconName>([
    ['application/pdf', 'file-pdf'],
    ['application/msword', 'file-word'],
    ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'file-word'],
    ['application/vnd.oasis.opendocument.text', 'file-word'],
    ['application/rtf', 'file-word'],
    ['application/vnd.ms-excel', 'file-spreadsheet'],
    ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'file-spreadsheet'],
    ['application/vnd.oasis.opendocument.spreadsheet', 'file-spreadsheet'],
    ['application/vnd.ms-powerpoint', 'file-presentation'],
    ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'file-presentation'],
    ['application/vnd.oasis.opendocument.presentation', 'file-presentation'],
    ['application/zip', 'file-archive'],
    ['application/x-zip-compressed', 'file-archive'],
    ['application/gzip', 'file-archive'],
    ['application/x-tar', 'file-archive'],
    ['application/x-7z-compressed', 'file-archive'],
    ['application/vnd.rar', 'file-archive'],
    ['application/json', 'file-code'],
    ['application/xml', 'file-code'],
    ['text/xml', 'file-code'],
    ['text/javascript', 'file-code'],
    ['text/css', 'file-code'],
    ['text/html', 'file-code'],
    ['text/csv', 'file-csv'],
]);

const extensionGroups: ReadonlyArray<[IconName, string]> = [
    ['file-pdf', 'pdf'],
    ['file-word', 'doc docx odt rtf'],
    ['file-spreadsheet', 'xls xlsx ods'],
    ['file-presentation', 'ppt pptx odp'],
    ['file-text', 'txt log md'],
    ['file-csv', 'csv tsv'],
    ['file-image', 'jpg jpeg png gif webp avif heic svg bmp ico tiff'],
    ['file-audio', 'mp3 wav oga ogg flac aac m4a opus'],
    ['file-video', 'mp4 webm mov avi mkv m4v'],
    ['file-archive', 'zip rar 7z tar gz bz2 xz'],
    ['file-code', 'json jsonl xml js ts css html php py vue'],
];
const extensionIcons = new Map(extensionGroups.flatMap(([icon, group]) => group.split(' ').map((extension) => [extension, icon] as const)));

export function fileIconName(mime?: string | null, filename?: string | null, extension?: string | null): IconName {
    const type = mime?.split(';', 1)[0].trim().toLowerCase() ?? '';
    const suffix = (extension ?? filename?.match(/\.([^.]+)$/u)?.[1])?.trim().toLowerCase().replace(/^\./u, '');
    const knownMime = mimeIcons.get(type);
    if (knownMime) return knownMime;
    if (type.startsWith('image/')) return 'file-image';
    if (type.startsWith('audio/')) return 'file-audio';
    if (type.startsWith('video/')) return 'file-video';
    return extensionIcons.get(suffix ?? '') ?? (type.startsWith('text/') ? 'file-text' : 'file');
}
