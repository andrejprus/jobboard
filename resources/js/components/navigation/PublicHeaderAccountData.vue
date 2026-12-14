<script>
import { computed, defineComponent, watch } from 'vue';
import { useCompanyMemberships } from '@/composables/useCompanyMemberships';
import { useWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';

export default defineComponent({
    props: { audience: String, company: Object },
    emits: ['update'],
    setup(props, { emit }) {
        const { companies, defaultCompanyId, loading } = useCompanyMemberships();
        const { messages, notifications } = useWorkspaceIndicators(() => props.audience, computed(() => props.company));

        watch([companies, defaultCompanyId, messages, notifications, loading], ([companies, defaultCompanyId, messages, notifications, loading]) =>
            emit('update', { companies, defaultCompanyId, messages, notifications, loading }), { immediate: true });
        return () => null;
    },
});
</script>
