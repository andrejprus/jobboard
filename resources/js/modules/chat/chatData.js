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

export function attachmentError(files) {
    if (files.length > uploadLimits.count) return 'You can attach up to five files.';
    if (files.reduce((total, file) => total + file.size, 0) > uploadLimits.total) return 'Attachments must total 50 MB or less.';
    for (const file of files) {
        const extension = file.name.split('.').at(-1).toLowerCase();
        if (!Object.hasOwn(fileTypes, extension) || (file.type && fileTypes[extension] !== file.type)) {
            return `${file.name} must be a PDF, DOCX, JPEG, PNG or WebP file.`;
        }
        if (file.size === 0) return `${file.name} is empty.`;
        if (file.size > uploadLimits.each) return `${file.name} exceeds 10 MB.`;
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
    const format = (value) => new Intl.NumberFormat(undefined, { maximumFractionDigits: 1 }).format(value);
    if (size >= 1024 * 1024) return `${format(size / (1024 * 1024))} MB`;
    if (size >= 1024) return `${format(size / 1024)} KB`;
    return `${format(size)} B`;
}

export function displayDate(value, options = { dateStyle: 'medium' }) {
    const timestamp = typeof value === 'string' && /^\d{4}-\d{2}-\d{2} \d/.test(value) ? `${value.replace(' ', 'T')}Z` : value;
    if (!timestamp) return '';
    const date = new Date(timestamp);
    return Number.isNaN(date.valueOf()) ? '' : new Intl.DateTimeFormat(document.documentElement.lang || undefined, options).format(date);
}

export const messageTime = (value) => displayDate(value, { hour: '2-digit', minute: '2-digit' });

export function dateGroups(messages) {
    const groups = [];
    for (const message of messages) {
        const date = displayDate(message.created_at, { year: 'numeric', month: 'long', day: 'numeric' }) || 'Earlier';
        if (groups.at(-1)?.date !== date) groups.push({ date, messages: [] });
        groups.at(-1).messages.push(message);
    }

    return groups;
}
