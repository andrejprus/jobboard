const configured = Number(import.meta.env.VITE_SEARCH_DEBOUNCE_MS);

export const searchDebounceMs = Number.isInteger(configured) && configured >= 250 && configured <= 400
    ? configured : 300;
