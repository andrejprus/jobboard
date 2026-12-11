<script>
import { computed, defineComponent, watch } from 'vue';
import { useCompanyMemberships } from '@/composables/useCompanyMemberships';
import { useWorkspaceIndicators } from '@/composables/useWorkspaceIndicators';

export default defineComponent({
    props: { audience: String, company: Object },
    emits: ['update'],
    setup(props, { emit }) {
        const { companies, defaultCompanyId } = useCompanyMemberships();
        const { messages, notifications } = useWorkspaceIndicators(() => props.audience, computed(() => props.company));

        watch([companies, defaultCompanyId, messages, notifications], ([companies, defaultCompanyId, messages, notifications]) =>
            emit('update', { companies, defaultCompanyId, messages, notifications }), { immediate: true });
        return () => null;
    },
});
</script>
