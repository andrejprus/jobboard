import { nextTick, onBeforeUnmount, shallowRef, useId } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { descriptionIds } from './formContext';
import { fieldGuidance, fieldIssue, fieldPath, validationValues } from './liveRules';

export const liveFormKey = Symbol('live form validation');
const missingClickTimeout = 1000;
const hintText = text => text.normalize().trim().replace(/\s+/gu, ' ').replace(/[.…]+$/u, '').toLowerCase();

export function useLiveValidation(root, schema = () => ({}), model = () => undefined, localIssues = () => ({})) {
    const prefix = useId();
    const language = useLanguageStore();
    const issues = shallowRef([]);
    const guidance = shallowRef(null);
    const revision = shallowRef(0);
    const touched = new Map();
    const changes = new Map();
    const anchors = new Map();
    let submitted;
    let submittedRevision;
    let active;
    let sequence = 0;
    let pending = false;
    let disposed = false;
    let pointer;

    function detach(element, entry) {
        const removeId = (name) => {
            const ids = (element.getAttribute(name) ?? '').split(/\s+/u).filter((value) => value && value !== entry.id);
            if (ids.length) element.setAttribute(name, ids.join(' '));
            else element.removeAttribute(name);
        };
        removeId('aria-describedby');
        removeId('aria-errormessage');
        if (!element.hasAttribute('aria-errormessage') && element.getAttribute('aria-invalid') === 'true') {
            if (entry.invalid == null) element.removeAttribute('aria-invalid');
            else element.setAttribute('aria-invalid', entry.invalid);
        }
        entry.anchor.remove();
        anchors.delete(element);
    }

    function anchorFor(element, invalid = true) {
        const existing = anchors.get(element);
        if (existing?.error === invalid) return existing;
        if (existing) detach(element, existing);
        const anchor = element.ownerDocument.createElement('span');
        const id = prefix + '-hint-' + (++sequence);
        const entry = { id, anchor, invalid: element.getAttribute('aria-invalid'), error: invalid };
        (element.closest('label') ?? element.closest('.form-input-layout') ?? element).after(anchor);
        element.setAttribute('aria-describedby', descriptionIds(element.getAttribute('aria-describedby'), id));
        if (invalid) {
            if (!element.hasAttribute('aria-errormessage')) element.setAttribute('aria-errormessage', id);
            element.setAttribute('aria-invalid', 'true');
        }
        anchors.set(element, entry);
        return entry;
    }

    function refresh(all = false) {
        if (!root.value || disposed || (!all && (pointer || (!touched.size && !active && !guidance.value)))) return [];
        const { controls, get } = validationValues(root.value, model(), (element) => all || touched.has(element) || element === active);
        const current = new Set(controls);
        for (const element of touched.keys()) if (!current.has(element)) touched.delete(element);
        const next = [];
        for (const element of controls) {
            if (all) touched.set(element, true);
            if (!touched.has(element)) continue;
            const custom = localIssues()?.[fieldPath(element)];
            const issue = (custom ? { message: Array.isArray(custom) ? custom[0] : custom } : null)
                ?? fieldIssue(element, schema(), get, touched.get(element));
            if (!issue) continue;
            const group = element.closest('[data-form-field]');
            const ownError = element.ownerDocument.getElementById(element.getAttribute('aria-errormessage'));
            const announced = ownError?.hasAttribute('data-control-error') && ownError.textContent.trim() === issue.message;
            next.push({ element, group, issue, announced, ...(!group && !announced ? anchorFor(element) : {}) });
        }
        const invalid = new Set(next.map((entry) => entry.element));
        let advice = null;
        if (active && current.has(active) && !invalid.has(active)) {
            const group = active.closest('[data-form-field]');
            const described = (active.getAttribute('aria-describedby') ?? '').split(/\s+/u).some((id) => {
                const note = active.ownerDocument.getElementById(id);
                return note?.textContent.trim() && !note.matches('[data-live-guidance], .form-error, .form-affix');
            });
            const issue = described ? null : fieldGuidance(active, schema(), get);
            const placeholder = active.getAttribute('placeholder');
            if (issue && (!placeholder || hintText(placeholder) !== hintText(language.text(issue.key, undefined, issue.values)))) {
                advice = { element: active, group, issue, ...(!group ? anchorFor(active, false) : {}) };
            }
        }
        if (guidance.value?.element !== advice?.element || JSON.stringify(guidance.value?.issue) !== JSON.stringify(advice?.issue)) guidance.value = advice;
        const anchored = new Set(next.filter((entry) => entry.anchor).map((entry) => entry.element));
        if (advice?.anchor) anchored.add(advice.element);
        for (const [element, entry] of anchors) if (!anchored.has(element)) detach(element, entry);
        if (next.length !== issues.value.length || next.some((entry, index) => {
            const old = issues.value[index];
            return old.element !== entry.element || old.group !== entry.group || old.announced !== entry.announced || JSON.stringify(old.issue) !== JSON.stringify(entry.issue);
        })) issues.value = next;
        return next;
    }

    function schedule() {
        if (disposed || pending || pointer) return;
        pending = true;
        queueMicrotask(() => nextTick(() => { pending = false; refresh(); }));
    }

    function edit(event) {
        const element = event.target;
        if (event.isComposing || element.composing || !element.matches?.('input, textarea, select, [contenteditable="true"], button[data-picker-control]')) return;
        const path = fieldPath(element);
        const groupPath = element.closest('[data-form-field]')?.dataset.formField;
        for (const name of new Set([path, groupPath].filter(Boolean))) changes.set(name, ++revision.value);
        touched.set(element, touched.has(element) || submitted !== undefined || event.type === 'change');
        schedule();
    }

    function blur(event) {
        if (!event.target.matches?.('input, textarea, select, [contenteditable="true"], button[data-picker-control]')) return;
        if (active === event.target) active = undefined;
        root.value?.ownerDocument.removeEventListener('pointerdown', externalPointer, true);
        if (!event.target.hasAttribute('data-picker-control')) touched.set(event.target, true);
        schedule();
    }

    function action(event) {
        const keyboard = event.type === 'keydown';
        if (keyboard && (event.isComposing || !event.target.matches?.('[role="combobox"], [data-tag-input]')
            || !['Enter', ',', 'Backspace', 'Delete', ' '].includes(event.key))) return;
        const target = keyboard ? event.target : event.target.closest?.('button, [role="option"]');
        if (!target || target.type === 'submit') return;
        const group = target.closest('[data-form-field]') ?? target.closest('.form-combobox, .form-stack, .form-input-layout');
        const input = keyboard ? target : group?.querySelector('input:not([type="hidden"]), select, textarea, [contenteditable="true"], button[data-picker-control]');
        if (!input?.matches('input, textarea, select, [contenteditable="true"], button[data-picker-control]')) return;
        const path = fieldPath(input);
        const type = schema()[path]?.type;
        const before = validationValues(root.value, model()).get(path, input, type);
        queueMicrotask(() => nextTick(() => {
            if (disposed || !root.value) return;
            const after = validationValues(root.value, model()).get(path, input, type);
            if (!Object.is(before, after) && (!Array.isArray(before) || !Array.isArray(after) || before.length !== after.length
                || before.some((value, index) => value !== after[index]))) edit({ target: input, type: 'change' });
            else schedule();
        }));
    }

    function finishPointer() {
        pointer?.abort();
        pointer = undefined;
        schedule();
    }

    function externalPointer(event) {
        if (!root.value?.contains(event.target)) startPointer(event);
    }

    function enter(event) {
        if (!event.target.matches?.('input, textarea, select, [contenteditable="true"], button[data-picker-control]')) return;
        active = event.target;
        root.value.ownerDocument.addEventListener('pointerdown', externalPointer, true);
        schedule();
    }

    function startPointer(event) {
        if (event.isPrimary === false || event.button > 0) return;
        pointer?.abort();
        const controller = new AbortController();
        pointer = controller;
        const host = root.value.ownerDocument;
        const options = { capture: true, signal: controller.signal };
        // A touch release and its click may be separate tasks. Keep the layout fixed until
        // the browser has chosen a click target, even when that target stops propagation.
        host.addEventListener('click', finishPointer, options);
        host.addEventListener('keydown', finishPointer, options);
        host.defaultView?.addEventListener('blur', finishPointer, { signal: controller.signal });
        host.addEventListener('pointercancel', end => {
            if (end.pointerId === event.pointerId) finishPointer();
        }, options);
        host.addEventListener('pointerup', end => {
            if (end.pointerId !== event.pointerId) return;
            // Dragging away or releasing on a disabled control can suppress click altogether.
            const timeout = setTimeout(finishPointer, missingClickTimeout);
            controller.signal.addEventListener('abort', () => clearTimeout(timeout), { once: true });
        }, options);
    }

    const events = { input: edit, change: edit, compositionend: edit, focusout: blur, clickCapture: action, keydownCapture: action,
        drop(event) {
            const file = event.target.closest?.('.form-file-drop')?.querySelector('input[type="file"]:not(:disabled)');
            if (file && event.dataTransfer?.files?.length) edit({ target: file, type: 'change' });
        },
        pointerdownCapture: startPointer, focusin: enter };

    function beginSubmission() {
        submitted = new Map(changes);
        submittedRevision = ++revision.value;
    }

    function stale(path) {
        void revision.value;
        if (!path || !submitted) return false;
        return [...changes].some(([name, value]) => (name === path || name.startsWith(path + '.') || path.startsWith(name + '.'))
            && value !== submitted.get(name));
    }

    function reset() {
        pointer?.abort();
        pointer = undefined;
        root.value?.ownerDocument.removeEventListener('pointerdown', externalPointer, true);
        touched.clear();
        changes.clear();
        submitted = undefined;
        active = undefined;
        guidance.value = null;
        revision.value++;
        for (const [element, entry] of anchors) detach(element, entry);
        issues.value = [];
    }

    function focus(element) {
        element?.focus();
    }

    onBeforeUnmount(() => { disposed = true; reset(); });
    const editedSinceSubmission = () => submitted !== undefined && revision.value !== submittedRevision;
    return { issues, guidance, events, refresh, schedule, beginSubmission, editedSinceSubmission, stale, reset, focus };
}
