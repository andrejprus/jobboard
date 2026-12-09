const allowedTags = new Set(['P', 'BR', 'H2', 'H3', 'STRONG', 'B', 'EM', 'I', 'UL', 'OL', 'LI', 'BLOCKQUOTE', 'A']);
const allowedNodes = new Set(['doc', 'paragraph', 'text', 'hardBreak', 'heading', 'bulletList', 'orderedList', 'listItem', 'blockquote']);
const allowedMarks = new Set(['bold', 'italic', 'link']);

export function safeRichTextUrl(value) {
    if (typeof value !== 'string' || !/^https?:\/\//i.test(value.trim())) return null;
    try {
        const url = new URL(value.trim());
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password ? url.href : null;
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
        for (const attribute of [...element.attributes]) element.removeAttribute(attribute.name);
        if (href) {
            element.setAttribute('href', href);
        } else if (element.tagName === 'A') {
            element.replaceWith(...element.childNodes);
        }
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

export function sanitizeRichTextDocument(node) {
    if (!node || !allowedNodes.has(node.type)) return undefined;
    const value = { type: node.type };
    if (node.type === 'text') {
        if (typeof node.text !== 'string' || !node.text) return undefined;
        value.text = node.text;
    }
    if (node.type === 'heading') value.attrs = { level: Number(node.attrs?.level) === 3 ? 3 : 2 };
    if (node.type === 'orderedList' && Number.isSafeInteger(node.attrs?.start) && node.attrs.start > 0) {
        value.attrs = { start: node.attrs.start };
    }
    if (Array.isArray(node.content)) value.content = node.content.map(sanitizeRichTextDocument).filter(Boolean);
    if (Array.isArray(node.marks)) {
        value.marks = node.marks.flatMap((mark) => {
            if (!allowedMarks.has(mark?.type)) return [];
            if (mark.type !== 'link') return [{ type: mark.type }];
            const href = safeRichTextUrl(mark.attrs?.href);
            return href ? [{ type: 'link', attrs: { href } }] : [];
        });
    }

    return value;
}
