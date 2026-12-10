import { formatDate, formatNumber } from '@/localization/format';

export const messageBodyLimit = 10000;

export function messageBodyLength(body) {
    return [...body.trim()].length;
}

export const uploadLimits = {
    each: 10 * 1024 * 1024,
    total: 50 * 1024 * 1024,
    count: 5,
};
const fileTypes = {
    pdf: 'application/pdf',
    docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    jpg: 'image/jpeg',
    jpeg: 'image/jpeg',
    png: 'image/png',
    webp: 'image/webp',
};

export const attachmentAccept = Object.keys(fileTypes).map((suffix) => `.${suffix}`).join(',');

export function attachmentError(files, translate) {
    if (files.length > uploadLimits.count) return translate('messages.attachments.countLimit');
    if (files.reduce((total, file) => total + file.size, 0) > uploadLimits.total) return translate('messages.attachments.totalLimit');
    for (const file of files) {
        const values = { name: file.name };
        const extension = file.name.slice(file.name.lastIndexOf('.') + 1).toLowerCase();
        const reportedType = file.type;
        const supportedType = !reportedType || reportedType === 'application/octet-stream' || reportedType === fileTypes[extension]
            || (extension === 'docx' && reportedType === 'application/zip');
        if (!file.name.includes('.') || !Object.hasOwn(fileTypes, extension) || !supportedType) {
            return translate('messages.attachments.invalidType', undefined, values);
        }
        if (file.size === 0) return translate('messages.attachments.emptyFile', undefined, values);
        if (file.size > uploadLimits.each) return translate('messages.attachments.fileLimit', undefined, values);
    }

    return '';
}

export function asId(value) {
    if (typeof value !== 'string' && typeof value !== 'number') return null;
    const id = Number(value);
    return /^\d+$/.test(String(value)) && Number.isSafeInteger(id) && id > 0 ? id : null;
}

export function conversationPartner(conversation, userId) {
    if (!conversation) return {};
    return conversation.contact ?? (Number(conversation.seeker_id) === Number(userId) ? conversation.employer : conversation.seeker) ?? {};
}

export function mergeMessages(current, page) {
    const merged = new Map(current.map((message) => [message.id, message]));
    for (const message of page) merged.set(message.id, message);
    return [...merged.values()].sort((first, second) => first.id - second.id);
}

export function safeAttachmentLink(url) {
    if (typeof url !== 'string' || !url.trim()) return null;
    try {
        const link = new URL(url, window.location.origin);
        const path = /^\/api\/v1\/(?:candidate|employer)\/messages\/\d+\/attachments\/\d+$/;
        return link.origin === window.location.origin && path.test(link.pathname)
            ? link.pathname + link.search : null;
    } catch {
        return null;
    }
}

export function safeAvatar(url) {
    if (typeof url !== 'string' || !url.trim()) return undefined;
    try {
        const target = new URL(url, window.location.origin);
        return ['http:', 'https:'].includes(target.protocol) && !target.username && !target.password ? target.href : undefined;
    } catch {
        return undefined;
    }
}

export function fileSize(bytes) {
    const size = Number(bytes);
    if (!Number.isFinite(size) || size < 0) return '';
    const format = (value, unit) => formatNumber(value, { maximumFractionDigits: 1, style: 'unit', unit });
    if (size >= 1024 * 1024) return format(size / (1024 * 1024), 'megabyte');
    if (size >= 1024) return format(size / 1024, 'kilobyte');
    return format(size, 'byte');
}

export function displayDate(value, options = { dateStyle: 'medium' }, locale) {
    const timestamp = typeof value === 'string' && /^\d{4}-\d{2}-\d{2} \d/.test(value) ? `${value.replace(' ', 'T')}Z` : value;
    return formatDate(timestamp, options, locale);
}

export const messageTime = (value) => displayDate(value, { hour: '2-digit', minute: '2-digit' });

export function dateGroups(messages, locale) {
    const groups = [];
    for (const message of messages) {
        const date = displayDate(message.created_at, { year: 'numeric', month: 'long', day: 'numeric' }, locale);
        if (groups.at(-1)?.date !== date) groups.push({ date, messages: [] });
        groups.at(-1).messages.push(message);
    }

    return groups;
}

export function createMessageNonce() {
    if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}
