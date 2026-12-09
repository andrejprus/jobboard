const allowedTags = new Set(['P', 'BR', 'H2', 'H3', 'STRONG', 'B', 'EM', 'I', 'UL', 'OL', 'LI', 'BLOCKQUOTE', 'A']);
const allowedNodes = new Set(['doc', 'paragraph', 'text', 'hardBreak', 'heading', 'bulletList', 'orderedList', 'listItem', 'blockquote']);
const allowedMarks = new Set(['bold', 'italic', 'link']);

export function safeRichTextUrl(value) {
    if (typeof value !== 'string') return null;
    const address = value.trim();
    if (!/^https?:\/\//i.test(address) || /[\x00-\x20\x7f\\]/.test(address) || address.length > 2048) return null;
    try {
        const url = new URL(address);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password && url.href.length <= 2048
            ? url.href : null;
    } catch {
        return null;
    }
}

export function sanitizeRichText(html) {
    const fragment = document.createElement('template');
    fragment.innerHTML = String(html ?? '');
    for (const element of fragment.content.querySelectorAll('script, style, template, iframe, object, embed, svg, math')) {
        element.remove();
    }
    for (const element of [...fragment.content.querySelectorAll('*')].reverse()) {
        if (!allowedTags.has(element.tagName)) {
            element.replaceWith(...element.childNodes);
            continue;
        }
        const href = element.tagName === 'A' ? safeRichTextUrl(element.getAttribute('href')) : null;
        const start = element.tagName === 'OL' ? Number(element.getAttribute('start')) : null;
        for (const attribute of [...element.attributes]) element.removeAttribute(attribute.name);
        if (href) {
            element.setAttribute('href', href);
        } else if (element.tagName === 'A') {
            element.replaceWith(...element.childNodes);
        }
        if (Number.isSafeInteger(start) && start > 1 && start <= 1000) element.setAttribute('start', String(start));
    }

    return fragment.innerHTML;
}

export function inputRichText(value) {
    if (typeof value !== 'string' || !value) return '';
    if (/<\/?[a-z][^>]*>/i.test(value)) return sanitizeRichText(value);

    // Pre-editor descriptions were plain text. Keep their paragraph breaks when opening them.
    const element = document.createElement('div');
    for (const line of value.split(/\r?\n/)) {
        const paragraph = document.createElement('p');
        paragraph.textContent = line;
        element.append(paragraph);
    }

    return element.innerHTML;
}

export function richTextFromPlain(text) {
    const paragraphs = typeof text === 'string' ? text.split(/\r\n|[\n\r\v\f\x85\u2028\u2029]/) : [''];
    return {
        type: 'doc',
        content: paragraphs.map((line) => line
            ? { type: 'paragraph', content: [{ type: 'text', text: line }] }
            : { type: 'paragraph' }),
    };
}

export function richTextPlain(value) {
    if (typeof value === 'string') return value;
    if (value?.type === 'text') return typeof value.text === 'string' ? value.text : '';
    if (value?.type === 'hardBreak') return '\n';
    const children = Array.isArray(value?.content) ? value.content : [];
    return children.map(richTextPlain).join(['paragraph', 'heading'].includes(value?.type) ? '' : '\n');
}

export function sanitizeRichTextDocument(document) {
    if (document?.type !== 'doc') return undefined;
    let remaining = 2500;
    const root = cleanNode(document, 0);
    return root?.content?.length ? root : richTextFromPlain('');

    function cleanNode(node, depth) {
        if (!node || !allowedNodes.has(node.type) || depth > 12 || remaining-- <= 0) return undefined;
        const value = { type: node.type };
        if (node.type === 'heading') value.attrs = { level: Number(node.attrs?.level) === 3 ? 3 : 2 };
        if (node.type === 'orderedList') {
            const start = node.attrs?.start;
            value.attrs = { start: Number.isSafeInteger(start) && start > 0 && start <= 1000 ? start : 1 };
        }
        if (node.type === 'text') {
            if (typeof node.text !== 'string' || !node.text) return undefined;
            value.text = node.text;
            const marks = new Map();
            for (const mark of (Array.isArray(node.marks) ? node.marks.slice(0, 3) : [])) {
                if (!allowedMarks.has(mark?.type) || marks.has(mark.type)) continue;
                const href = mark.type === 'link' ? safeRichTextUrl(mark.attrs?.href) : null;
                if (href) marks.set(mark.type, { type: 'link', attrs: { href } });
                else if (mark.type !== 'link') marks.set(mark.type, { type: mark.type });
            }
            if (marks.size) value.marks = [...marks.values()];
        } else if (Array.isArray(node.content) && node.type !== 'hardBreak') {
            const children = node.content.slice(0, remaining).map((child) => cleanNode(child, depth + 1)).filter(Boolean);
            if (children.length) value.content = children;
        }

        return value;
    }
}
