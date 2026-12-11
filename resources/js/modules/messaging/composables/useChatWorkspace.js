import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { refreshWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';
import { useLanguageStore } from '@/stores/language';
import { asId, conversationPartner, mergeMessages } from '../schemas/chatData';
import { chatApi } from '../api/chatApi';

function inboxSignature(items) {
    return items.map(({ id, unread_count, messages, updated_at }) => [id, unread_count, messages?.[0]?.id, updated_at].join(':')).join('|');
}
export function useChatWorkspace({ route, auth, selectedCompany }) {
    const { text: translate } = useLanguageStore();
    const media = window.matchMedia?.('(min-width: 1024px)');
    const desktop = ref(media?.matches ?? true);
    const role = computed(() => route.meta.cabinet);
    const companyFilter = computed(() => role.value === 'employer' ? (route.query.company_id ?? selectedCompany?.value?.id ?? null) : null);
    const company = computed(() => asId(companyFilter.value));
    const client = computed(() => chatApi(role.value, companyFilter.value));
    const namespace = computed(() => `${role.value ?? 'legacy'}:${JSON.stringify(companyFilter.value)}`);
    const threads = ref([]);
    const listCursors = ref([null]);
    const listPage = ref(0);
    const listNext = ref(null);
    const listPrevious = computed(() => listPage.value > 0);
    const cached = ref({});
    const history = ref([]);
    const firstUnread = ref(null);
    const context = ref(null);
    const older = ref(null);
    const listBusy = ref(true);
    const threadBusy = ref(false);
    const earlierBusy = ref(false);
    const blockBusy = ref(false);
    const listError = ref('');
    const threadError = ref('');
    const earlierError = ref('');
    const blockError = ref('');
    const search = ref('');
    const term = ref('');
    const defaultThread = ref(null);
    const attemptedId = computed(() => route.query.id == null ? null : asId(route.query.id));
    const selected = computed(() => attemptedId.value ?? (desktop.value && route.query.id == null ? defaultThread.value : null));
    const thread = computed(() => cached.value[selected.value] ?? null);
    const partner = computed(() => context.value?.contact ?? conversationPartner(thread.value, auth.user?.id));
    const canSend = computed(() => Boolean(context.value?.sending_allowed) && !blockBusy.value && !threadBusy.value);
    const currentKey = computed(() => selected.value ? `${namespace.value}:${selected.value}` : null);
    const mobileDetail = computed(() => !desktop.value && route.query.id != null);
    const outboundRevision = ref(0);
    const threadRevision = ref(0);

    let listRequest = null;
    let threadRequest = null;
    let earlierRequest = null;
    let pollingRequest = null;
    let timer;
    let debounce;
    let mounted = false;
    let idle = 0;
    let readThrough = null;
    let blockRevision = 0;
    let messageObserved = () => {};

    function routeTo(id) {
        const query = { ...route.query };
        if (id == null) delete query.id;
        else query.id = String(id);
        return { path: route.path, query };
    }

    function updateThreads(items) {
        const changed = inboxSignature(threads.value) !== inboxSignature(items);
        threads.value = items;
        if (defaultThread.value == null && !term.value) defaultThread.value = items[0]?.id ?? null;
        cached.value = {
            ...cached.value,
            ...Object.fromEntries(items.map((item) => [item.id, item])),
        };
        return changed;
    }

    async function loadList({ quiet = false, request = new AbortController() } = {}) {
        listRequest?.abort();
        listRequest = request;
        if (!quiet) {
            listBusy.value = true;
            listError.value = '';
        }
        try {
            const { items, next } = await client.value.list(term.value, request.signal, listCursors.value[listPage.value]);
            if (request.signal.aborted) return false;
            if (!Array.isArray(items)) {
                if (!quiet || !threads.value.length) listError.value = translate('messages.history.listFailed');
                return false;
            }
            listError.value = '';
            listNext.value = next;
            return updateThreads(items);
        } catch (reason) {
            if (!request.signal.aborted && (!quiet || !threads.value.length)) listError.value = errorMessage(reason, translate('messages.history.listFailed'));
            return false;
        } finally {
            if (listRequest === request) {
                listRequest = null;
                listBusy.value = false;
            }
        }
    }

    function resetListPages() {
        listCursors.value = [null];
        listPage.value = 0;
        listNext.value = null;
    }

    function nextList() {
        if (!listNext.value || listBusy.value) return;
        listCursors.value = [...listCursors.value.slice(0, listPage.value + 1), listNext.value];
        listPage.value += 1;
        loadList();
    }

    function previousList() {
        if (!listPrevious.value || listBusy.value) return;
        listPage.value -= 1;
        loadList();
    }

    function append(messages, id) {
        const messageList = Array.isArray(messages) ? messages : [];
        const existing = new Set(history.value.map((message) => message.id));
        const changed = messageList.some((message) => !existing.has(message.id));
        if (changed) history.value = mergeMessages(history.value, messageList);
        for (const message of messageList) messageObserved(message);
        const conversation = cached.value[id];
        const last = history.value.at(-1);
        if (conversation && last && (conversation.messages?.[0]?.id ?? 0) < last.id) {
            cached.value = { ...cached.value, [id]: { ...conversation, messages: [last] } };
            threads.value = threads.value.map((item) => item.id === id ? cached.value[id] : item);
        }
        return changed;
    }

    function applyUnread(id, response) {
        const count = response.meta?.unread_count;
        const conversation = cached.value[id];
        if (!conversation || !Number.isInteger(count) || count === conversation.unread_count) return false;
        cached.value = { ...cached.value, [id]: { ...conversation, unread_count: count } };
        threads.value = threads.value.map((item) => item.id === id ? cached.value[id] : item);
        return true;
    }

    function applyPage(response, id) {
        const last = response.meta?.next_after ?? response.data?.at(-1)?.id;
        if (last != null) readThrough = Math.max(readThrough ?? 0, last);
        const changed = append(response.data, id);
        const boundary = asId(response.meta?.first_unread_id);
        if (firstUnread.value == null && boundary && history.value.some((message) => message.id === boundary)) {
            firstUnread.value = boundary;
        }
        return applyUnread(id, response) || changed;
    }

    function discardThread(id) {
        delete cached.value[id];
        threads.value = threads.value.filter((item) => item.id !== id);
    }

    async function loadThread(id = selected.value) {
        threadRequest?.abort();
        earlierRequest?.abort();
        pollingRequest?.abort();
        earlierBusy.value = false;
        history.value = [];
        firstUnread.value = null;
        context.value = null;
        older.value = null;
        readThrough = null;
        blockBusy.value = false;
        threadError.value = route.query.id != null && !id ? translate('messages.thread.unavailable') : '';
        earlierError.value = '';
        blockError.value = '';
        threadBusy.value = Boolean(id);
        threadRevision.value += 1;
        if (!id) return;
        const request = new AbortController();
        threadRequest = request;
        const start = currentKey.value;
        try {
            const result = await client.value.history(id, {}, request.signal);
            if (request.signal.aborted || start !== currentKey.value) return;
            context.value = result.context ?? {};
            older.value = result.meta?.older_before ?? null;
            const refreshList = !client.value.legacy && (listRequest || (
                !Number.isInteger(result.meta?.unread_count) && Number(cached.value[id]?.unread_count) > 0
            ));
            applyPage(result, id);
            refreshWorkspaceIndicators();
            if (refreshList) void loadList({ quiet: true });
        } catch (reason) {
            if (!request.signal.aborted && start === currentKey.value) {
                if ([403, 404].includes(reason?.response?.status)) discardThread(id);
                threadError.value = errorMessage(reason, translate('messages.history.threadFailed'));
            }
        } finally {
            if (threadRequest === request) {
                threadRequest = null;
                threadBusy.value = false;
            }
        }
    }

    async function loadEarlier() {
        if (!selected.value || older.value == null || earlierBusy.value || threadBusy.value) return false;
        const request = new AbortController();
        earlierRequest = request;
        const start = currentKey.value;
        const id = selected.value;
        earlierBusy.value = true;
        earlierError.value = '';
        try {
            const result = await client.value.history(id, { before: older.value }, request.signal);
            if (request.signal.aborted || start !== currentKey.value) return false;
            older.value = result.meta?.older_before ?? null;
            append(result.data, id);
            if (applyUnread(id, result)) refreshWorkspaceIndicators();
            return true;
        } catch (reason) {
            if (!request.signal.aborted) earlierError.value = errorMessage(reason, translate('messages.history.earlierFailed'));
            return false;
        } finally {
            if (earlierRequest === request) {
                earlierRequest = null;
                earlierBusy.value = false;
            }
        }
    }

    async function block() {
        if (!context.value || blockBusy.value || !selected.value || client.value.legacy) return;
        const start = currentKey.value;
        const id = selected.value;
        blockBusy.value = true;
        blockRevision += 1;
        blockError.value = '';
        try {
            const result = await client.value.block(id, !context.value.blocked_by_me);
            if (start !== currentKey.value) return;
            context.value = { ...context.value, ...result };
        } catch (reason) {
            if (start === currentKey.value) blockError.value = errorMessage(reason, translate('messages.contact.accessFailed'));
        } finally {
            if (start === currentKey.value) {
                blockBusy.value = false;
                blockRevision += 1;
            }
        }
    }

    function onConfirmed(id, message) {
        if (id !== selected.value) return;
        append([message], id);
        outboundRevision.value += 1;
        refreshWorkspaceIndicators();
        idle = 0;
        schedule();
    }

    function foreground() {
        return mounted && document.visibilityState !== 'hidden' && navigator.onLine !== false;
    }

    function schedule() {
        clearTimeout(timer);
        if (!foreground()) return;
        const baseDelay = selected.value ? 4000 : 12000;
        const maximum = selected.value ? 30000 : 45000;
        timer = setTimeout(poll, Math.min(maximum, baseDelay * 2 ** Math.min(idle, 3)));
    }

    async function poll() {
        if (!foreground() || pollingRequest) return;
        if (listRequest || threadRequest || earlierRequest) {
            schedule();
            return;
        }
        const request = new AbortController();
        pollingRequest = request;
        const start = currentKey.value;
        const id = selected.value;
        let changed = false;
        try {
            if (id && !threadError.value && context.value) {
                let more;
                do {
                    const last = readThrough;
                    const blockAtStart = blockRevision;
                    const result = await client.value.history(id, last ? { after: last } : {}, request.signal);
                    if (request.signal.aborted || start !== currentKey.value) return;
                    if (result.context && !blockBusy.value && blockAtStart === blockRevision) context.value = result.context;
                    if (last == null) older.value = result.meta?.older_before ?? null;
                    const arrived = applyPage(result, id);
                    changed = arrived || changed;
                    more = readThrough !== last && Boolean(result.meta?.has_more_after);
                } while (more && foreground());
            }
        } catch (reason) {
            if (!request.signal.aborted && [403, 404].includes(reason?.response?.status) && start === currentKey.value) {
                discardThread(id);
                history.value = [];
                context.value = null;
                older.value = null;
                threadError.value = translate('messages.thread.unavailable');
            }
        } finally {
            if (pollingRequest === request && !request.signal.aborted && foreground() && !listRequest) {
                changed = await loadList({ quiet: true, request }) || changed;
            }
            if (pollingRequest === request) {
                if (!request.signal.aborted && foreground()) {
                    if (changed) refreshWorkspaceIndicators();
                    idle = changed ? 0 : idle + 1;
                }
                pollingRequest = null;
                schedule();
            }
        }
    }

    function visibility() {
        clearTimeout(timer);
        if (foreground()) {
            idle = 0;
            poll();
        } else {
            if (!pollingRequest) return;
            pollingRequest.abort();
            if (listRequest === pollingRequest) listRequest = null;
            pollingRequest = null;
        }
    }
    function viewport(event) { desktop.value = event.matches; }

    watch(namespace, () => {
        search.value = '';
        term.value = '';
        threads.value = [];
        defaultThread.value = null;
        cached.value = {};
        resetListPages();
        loadList();
    }, { immediate: true });
    watch([selected, namespace], ([id]) => loadThread(id), { immediate: true });
    watch(search, (value) => {
        clearTimeout(debounce);
        debounce = setTimeout(() => {
            if (term.value === value.trim()) return;
            term.value = value.trim();
            resetListPages();
            loadList();
        }, 250);
    });

    onMounted(() => {
        mounted = true;
        media?.addEventListener('change', viewport);
        document.addEventListener('visibilitychange', visibility);
        window.addEventListener('focus', visibility);
        window.addEventListener('online', visibility);
        window.addEventListener('offline', visibility);
        schedule();
    });
    onUnmounted(() => {
        mounted = false;
        clearTimeout(timer);
        clearTimeout(debounce);
        for (const request of [listRequest, threadRequest, earlierRequest, pollingRequest]) request?.abort();
        media?.removeEventListener('change', viewport);
        document.removeEventListener('visibilitychange', visibility);
        for (const event of ['focus', 'online', 'offline']) window.removeEventListener(event, visibility);
    });

    return {
        desktop, mobileDetail, role, company, routeTo, selected, currentKey, threads, thread, partner, context, client,
        history, firstUnread, older, search, listBusy, threadBusy, earlierBusy, blockBusy, listError, threadError, earlierError, blockError,
        canSend, outboundRevision, threadRevision, loadList, loadThread, loadEarlier, block, onConfirmed, listNext, listPrevious, nextList, previousList,
        observeMessages(callback) { messageObserved = callback; },
    };
}
