import { computed, ref, watch } from 'vue';
import { useMutation, useQuery } from '@tanstack/vue-query';
import api from '@/api/client';
import { readFailure } from '@/api/errors';
import * as apiRoutes from '@/generated/apiRoutes';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import type { AccountResponse, RecruitmentDocumentPage, RecruitmentDocumentResponse, RecruitmentDocumentUpdate } from '@/types/openapi.generated';

export interface DocumentOwner {
    subject: 'job' | 'application' | 'interview' | 'task' | 'scorecard' | 'offer' | 'talent_entry' | 'report';
    owner: number | string;
    companyId?: number | string | null;
    public?: boolean;
}

type Write = { action: 'upload'; purpose: string; name: string; file: File }
    | { action: 'rename'; id: number; name: string }
    | { action: 'remove'; id: number };

function listDocuments({ subject, owner, companyId, public: guest }: DocumentOwner, page: number, signal: AbortSignal) {
    const url = guest ? apiRoutes.audiencePublicRecruitmentDocumentsIndex(owner) : apiRoutes.authRecruitmentDocumentsIndex(subject, owner);
    return api.get<RecruitmentDocumentPage>(url, {
        signal, fresh: true, cache: false, params: { page, company_id: guest ? undefined : companyId || undefined },
    }).then(({ data }) => data);
}

async function changeDocument({ subject, owner, companyId }: DocumentOwner, input: Write) {
    const options = { params: { company_id: companyId || undefined } };
    if (input.action === 'remove') {
        return api.delete(apiRoutes.authRecruitmentDocumentsDestroy(subject, owner, input.id), options);
    }
    const fields: RecruitmentDocumentUpdate = { name: input.name.trim() };
    if (input.action === 'rename') {
        return api.patch<RecruitmentDocumentResponse>(apiRoutes.authRecruitmentDocumentsUpdate(subject, owner, input.id), fields, options);
    }
    const form = new FormData();
    form.set('name', fields.name);
    form.set('purpose', input.purpose);
    form.set('file', input.file);
    return api.post<RecruitmentDocumentResponse>(apiRoutes.authRecruitmentDocumentsStore(subject, owner), form, options);
}

export function useRecruitmentDocuments(props: DocumentOwner) {
    const auth = useAuthStore();
    const language = useLanguageStore();
    const viewer = computed(() => (auth.user as AccountResponse['data'] | null)?.id);
    const open = ref(Boolean(props.public));
    const page = ref(1);
    const target = computed<DocumentOwner>(() => ({
        subject: props.subject, owner: props.owner, companyId: props.companyId, public: props.public,
    }));
    const context = computed(() => [viewer.value, target.value] as const);
    watch(context, () => {
        open.value = Boolean(props.public);
        page.value = 1;
    }, { flush: 'sync' });

    const list = useQuery({
        queryKey: computed(() => ['recruitment-documents', ...context.value, language.current, page.value, open.value] as const),
        enabled: computed(() => open.value && !!props.owner && (props.public || !!viewer.value)),
        queryFn: ({ signal, queryKey: [, , owner, , number] }) => listDocuments(owner, number, signal),
        retry: false,
        gcTime: 0,
    });
    const mutation = useMutation({
        mutationFn: (command: { scope: DocumentOwner; input: Write }) => changeDocument(command.scope, command.input),
        retry: false,
        gcTime: 0,
    });
    const errorState = computed(() => readFailure(list.error.value).state);
    const result = computed(() => open.value && !list.isError.value ? list.data.value : undefined);
    const rows = computed(() => result.value?.data ?? []);
    const purposes = computed(() => props.public ? [] : result.value?.meta.purposes ?? []);
    const change = async (input: Write) => {
        const previous = context.value;
        await mutation.mutateAsync({ scope: target.value, input });
        mutation.reset();
        if (context.value !== previous) return false;
        const nextPage = input.action === 'upload' ? 1
            : input.action === 'remove' && rows.value.length === 1 ? Math.max(page.value - 1, 1) : page.value;
        if (nextPage === page.value) await list.refetch();
        else page.value = nextPage;
        return context.value === previous;
    };

    return {
        context, open, rows, page, purposes, change, errorState,
        lastPage: computed(() => result.value?.meta.last_page ?? 1),
        loading: list.isFetching, error: list.error, retry: list.refetch,
    };
}
