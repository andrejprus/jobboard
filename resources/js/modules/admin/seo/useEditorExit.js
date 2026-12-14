import { onMounted, onScopeDispose, ref, watch } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';

export function useEditorExit(changed, pending, close) {
    const discarding = ref(false);
    let resolveNavigation;

    function warn(event) {
        event.preventDefault();
        event.returnValue = '';
    }

    onMounted(() => watch(changed, (dirty) => {
        if (dirty) window.addEventListener('beforeunload', warn);
        else window.removeEventListener('beforeunload', warn);
    }, { immediate: true }));

    function requestClose() {
        if (pending.value) return;
        if (changed.value) discarding.value = true;
        else close();
    }

    function decide(discard) {
        discarding.value = false;
        if (resolveNavigation) {
            resolveNavigation(discard);
            resolveNavigation = null;
        } else if (discard) close();
    }

    onBeforeRouteLeave(() => {
        if (pending.value || discarding.value) return false;
        if (!changed.value) return true;
        discarding.value = true;
        return new Promise((resolve) => { resolveNavigation = resolve; });
    });

    onScopeDispose(() => {
        if (typeof window !== 'undefined') window.removeEventListener('beforeunload', warn);
        resolveNavigation?.(false);
    });

    return { discarding, requestClose, decide };
}
