// Observe loading boundaries, not ordinary edits, scrolling or reactive text changes.
export function observeContentArrival(root: HTMLElement) {
    const motion = window.matchMedia('(prefers-reduced-motion: no-preference) and (forced-colors: none)');
    const observer = new MutationObserver((records) => {
        if (document.hidden || !motion.matches) return;
        const ready = new Set<HTMLElement>();
        const replacements = new Set<Node>();
        for (const { type, target, oldValue, removedNodes } of records) {
            if (!(target instanceof HTMLElement) || !target.isConnected) continue;
            if (type === 'attributes') {
                if (oldValue === 'true' && target.matches('section, article, aside, div, ul, ol, table, tbody, [role="region"]')
                    && !target.closest('[aria-busy="true"]')) ready.add(target);
            } else if (removedNodes.length && Array.from(removedNodes).some(
                node => node instanceof HTMLElement && node.hasAttribute('data-ui-loading'),
            )) {
                replacements.add(target);
            }
        }
        // Vue may remove a skeleton and insert its replacement in separate mutations.
        if (replacements.size) {
            for (const { target, addedNodes } of records) {
                if (!replacements.has(target)) continue;
                addedNodes.forEach(node => {
                    if (node instanceof HTMLElement && node.isConnected && !node.closest('[data-ui-loading], [aria-busy="true"]')) ready.add(node);
                });
            }
        }
        for (const element of ready) {
            if (!element.closest('main, .ui-dialog-body') || element.matches('main, .ui-tab-panel')) continue;
            let parent = element.parentElement;
            while (parent && !ready.has(parent)) parent = parent.parentElement;
            if (!parent) element.dataset.contentArrival = element.dataset.contentArrival === 'a' ? 'b' : 'a';
        }
    });
    observer.observe(root, { subtree: true, childList: true, attributeOldValue: true, attributeFilter: ['aria-busy'] });
    return () => observer.disconnect();
}
