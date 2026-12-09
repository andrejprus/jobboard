/**
 * Return Laravel field errors in their original order, with dot paths preserved.
 * A transport or authorization error belongs to the form's general error state.
 */
export function validationErrors(error) {
    const response = error?.response;
    const values = response?.data?.errors;
    if (response?.status !== 422 || !values || typeof values !== 'object' || Array.isArray(values)) return {};

    return Object.fromEntries(Object.entries(values).flatMap(([field, messages]) => {
        const texts = (Array.isArray(messages) ? messages : [messages])
            .filter((message) => typeof message === 'string' && message.trim() !== '');
        return texts.length ? [[field, texts]] : [];
    }));
}

export function validationFieldId(path, fields) {
    let candidate = String(path ?? '');
    while (candidate) {
        if (Object.hasOwn(fields, candidate)) return fields[candidate];
        const separator = candidate.lastIndexOf('.');
        if (separator < 0) break;
        candidate = candidate.slice(0, separator);
    }
    return path;
}
