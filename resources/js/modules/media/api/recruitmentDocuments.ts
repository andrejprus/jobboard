import { computed, ref, watch } from 'vue';
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import api from '@/api/client';
import { ApiError, readFailure } from '@/api/errors';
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

type FileChange = { action: 'upload'; purpose: string; name: string; file: File }
    | { action: 'remove'; id: number };
type Write = FileChange | { action: 'rename'; id: number; name: string };

function listDocuments({ subject, owner, companyId, public: guest }: DocumentOwner, page: number, signal: AbortSignal) {
    const url = guest ? apiRoutes.audiencePublicRecruitmentDocumentsIndex(owner) : apiRoutes.authRecruitmentDocumentsIndex(subject, owner);
    return api.get<RecruitmentDocumentPage>(url, {
        signal, fresh: true, cache: false, params: { page, company_id: guest ? undefined : companyId || undefined },
    }).then(({ data }) => data);
}

async function changeDocument({ subject, owner, companyId }: DocumentOwner, input: Write) {
    const options = { params: { company_id: companyId || undefined } };
    if (input.action === 'remove') {
        await api.delete(apiRoutes.authRecruitmentDocumentsDestroy(subject, owner, input.id), options);
        return;
    }
    const fields: RecruitmentDocumentUpdate = { name: input.name.trim() };
    if (input.action === 'rename') {
        const { data } = await api.patch<RecruitmentDocumentResponse>(apiRoutes.authRecruitmentDocumentsUpdate(subject, owner, input.id), fields, options);
        return data.data;
    }
    const form = new FormData();
    form.set('name', fields.name);
    form.set('purpose', input.purpose);
    form.set('file', input.file);
    await api.post<RecruitmentDocumentResponse>(apiRoutes.authRecruitmentDocumentsStore(subject, owner), form, options);
}

export function useRecruitmentDocuments(props: DocumentOwner) {
    const auth = useAuthStore();
    const language = useLanguageStore();
    const cache = useQueryClient();
    const viewer = computed(() => (auth.user as AccountResponse['data'] | null)?.id);
    const open = ref(Boolean(props.public));
    const page = ref(1);
    const renaming = ref<number>();
    const target = computed<DocumentOwner>(() => ({
        subject: props.subject, owner: props.owner, companyId: props.companyId, public: props.public,
    }));
    const context = computed(() => [viewer.value, target.value] as const);
    watch(context, () => {
        open.value = Boolean(props.public);
        renaming.value = undefined;
        page.value = 1;
    }, { flush: 'sync' });

    // Labels translate immediately. Defer replacing the list until the draft has been saved or cancelled.
    const locale = computed<string>((previous) => renaming.value && previous ? previous : language.current);
    const queryKey = computed(() => ['recruitment-documents', ...context.value, locale.value, page.value, open.value] as const);
    const list = useQuery({
        queryKey,
        enabled: computed(() => open.value && !!props.owner && (props.public || !!viewer.value)),
        queryFn: ({ signal, queryKey: [, , owner, , number] }) => listDocuments(owner, number, signal),
        refetchOnReconnect: () => !renaming.value,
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
    watch(rows, (current) => {
        if (renaming.value && !current.some(row => row.id === renaming.value && row.can_update)) renaming.value = undefined;
    });
    const rename = async (id: number, name: string) => {
        const key = queryKey.value;
        if (props.public || !rows.value.some(row => row.id === id && row.can_update)) throw new ApiError('cancelled');
        const saved = await mutation.mutateAsync({ scope: target.value, input: { action: 'rename', id, name } });
        if (queryKey.value !== key) throw new ApiError('cancelled');
        mutation.reset();
        if (saved?.id !== id || !saved.name?.trim()) throw new ApiError('network');
        cache.setQueryData<RecruitmentDocumentPage>(key, current => current && ({
            ...current, data: current.data.map(row => row.id === id ? saved : row),
        }));
        return saved.name;
    };
    const change = async (input: FileChange) => {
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
        context, open, rows, page, purposes, change, rename, renaming, errorState,
        lastPage: computed(() => result.value?.meta.last_page ?? 1),
        loading: list.isFetching, error: list.error, retry: list.refetch,
    };
}
