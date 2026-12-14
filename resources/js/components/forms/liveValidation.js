import { nextTick, onBeforeUnmount, shallowReactive, shallowRef, useId } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { descriptionIds } from './formContext';
import { fieldGuidance, fieldIssue, fieldPath, isFormControl, validationValues } from './liveRules';
import { availableControl, normalizeFieldPath } from './validationErrors';

export const liveFormKey = Symbol('live form validation');
const missingClickTimeout = 1000;
const hintText = text => text.normalize().trim().replace(/\s+/gu, ' ').replace(/[.…]+$/u, '').toLowerCase();
const hasMessage = value => typeof value === 'string' && value.trim().length > 0;

export function useLiveValidation(root, schema = () => ({}), model = () => undefined, localIssues = () => ({})) {
    const prefix = useId();
    const language = useLanguageStore();
    const issues = shallowRef([]);
    const guidance = shallowRef(null);
    const touched = new Map();
    const changes = shallowReactive(new Set());
    const anchors = new Map();
    let submitted = false;
    let composing;
    let pendingChange;
    let active;
    let sequence = 0;
    let pending = false;
    let disposed = false;
    let pointer;

    function isComposing() {
        return Boolean(composing && root.value?.contains(composing) && availableControl(composing));
    }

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
        // A locale change, rule load or component update can also request a refresh mid-composition.
        if (isComposing()) return issues.value;
        if (!root.value || disposed || (!all && (pointer || (!touched.size && !active && !guidance.value)))) return [];
        const { controls, get } = validationValues(root.value, model(), (element) => all || touched.has(element) || element === active);
        const current = new Set(controls);
        for (const element of touched.keys()) if (!current.has(element)) touched.delete(element);
        const next = [];
        for (const element of controls) {
            if (all) touched.set(element, true);
            if (!touched.has(element)) continue;
            const custom = localIssues()?.[fieldPath(element)];
            const message = Array.isArray(custom) ? custom.find(hasMessage) : custom;
            const issue = hasMessage(message) ? { message } : fieldIssue(element, schema(), get, touched.get(element));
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
        if (event.isComposing || element.composing || composing === element || !isFormControl(element)) return;
        const duplicate = event.type === 'change' && pendingChange?.element === element && pendingChange.value === element.value;
        if (pendingChange?.element === element) pendingChange = undefined;
        if (submitted && !duplicate) {
            const path = fieldPath(element);
            const group = normalizeFieldPath(element.closest('[data-form-field]')?.dataset.formField);
            if (path) changes.add(path);
            // A member already invalidates its parent via stale(). Keep sibling errors intact.
            if (group && group !== path && !path.startsWith(group + '.')) changes.add(group);
        }
        const committed = event.type !== 'input' && event.type !== 'compositionend';
        touched.set(element, touched.has(element) || submitted || committed);
        schedule();
    }

    function blur(event) {
        if (!isFormControl(event.target)) return;
        if (composing === event.target) composing = undefined;
        if (pendingChange?.element === event.target) pendingChange = undefined;
        if (active === event.target) active = undefined;
        root.value?.ownerDocument.removeEventListener('pointerdown', externalPointer, true);
        // Moving focus to the select's own search box is still editing the same field.
        const list = event.target.tagName === 'SELECT' && event.target.getAttribute('aria-controls');
        const searching = list && event.relatedTarget?.closest?.('.form-select-search')
            && event.relatedTarget.getAttribute('aria-controls') === list;
        if (!searching && !event.target.hasAttribute('data-picker-control')) touched.set(event.target, true);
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
        if (!input || !isFormControl(input)) return;
        const path = fieldPath(input);
        const type = schema()[path]?.type;
        const before = validationValues(root.value, model()).get(path, input, type);
        queueMicrotask(() => nextTick(() => {
            if (disposed || !root.value) return;
            const after = validationValues(root.value, model()).get(path, input, type);
            if (!Object.is(before, after) && (!Array.isArray(before) || !Array.isArray(after) || before.length !== after.length
                || before.some((value, index) => value !== after[index]))) edit({ target: input, type: 'action' });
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
        if (!isFormControl(event.target)) return;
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

    const events = { input: edit, change: edit, focusout: blur, clickCapture: action, keydownCapture: action,
        compositionstart(event) {
            if (isFormControl(event.target)) composing = event.target;
        },
        compositionend(event) {
            composing = undefined;
            edit(event);
        },
        drop(event) {
            const file = event.target.closest?.('.form-file-drop')?.querySelector('input[type="file"]:not(:disabled)');
            if (file && event.dataTransfer?.files?.length) edit({ target: file, type: 'drop' });
        },
        pointerdownCapture: startPointer, focusin: enter };

    function beginSubmission() {
        submitted = true;
        changes.clear();
        // Enter may submit before the browser emits change on blur. Autofill can also
        // send change alone, so ignore it only when the focused text is still identical.
        pendingChange = active?.matches('textarea, input:not([type="checkbox"], [type="radio"], [type="file"])')
            ? { element: active, value: active.value } : undefined;
    }

    function stale(field) {
        const path = normalizeFieldPath(field);
        if (!path) return false;
        for (const name of changes) {
            if (name === path || name.startsWith(path + '.') || path.startsWith(name + '.')) return true;
        }
        return false;
    }

    function reset() {
        pointer?.abort();
        pointer = undefined;
        root.value?.ownerDocument.removeEventListener('pointerdown', externalPointer, true);
        touched.clear();
        changes.clear();
        submitted = false;
        composing = undefined;
        pendingChange = undefined;
        active = undefined;
        guidance.value = null;
        for (const [element, entry] of anchors) detach(element, entry);
        issues.value = [];
    }

    function focus(element) {
        element?.focus();
    }

    onBeforeUnmount(() => { disposed = true; reset(); });
    const editedSinceSubmission = () => submitted && (changes.size > 0 || isComposing());
    return { issues, guidance, events, refresh, schedule, isComposing, beginSubmission, editedSinceSubmission, stale, reset, focus };
}
