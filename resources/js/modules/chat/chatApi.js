import api from '@/services/api';

const audiencePath = (audience) => `/v1/${audience}/messages`;

export function chatApi(audience, company) {
    const legacy = !['candidate', 'employer'].includes(audience);
    const base = legacy ? '/conversations' : audiencePath(audience);
    const query = (params = {}) => ({ ...(audience === 'employer' && company != null ? { company_id: company } : {}), ...params });
    return {
        legacy,
        async list(search, signal) {
            const params = query(search ? { search } : {});
            const result = legacy && !Object.keys(params).length
                ? await api.get(base) : await api.get(base, { signal, params });
            return result.data;
        },
        async history(id, cursor, signal) {
            const result = legacy
                ? await api.get(`${base}/${id}`)
                : await api.get(`${base}/${id}/history`, { params: query(cursor), signal });
            return legacy ? {
                data: result.data,
                meta: { older_before: null },
                context: { blocked_by_me: false, sending_allowed: true },
            } : result.data;
        },
        async send(id, attempt, signal, progress) {
            if (legacy) {
                return (await api.post(`${base}/${id}/messages`, { content: attempt.body })).data;
            }
            const data = new FormData();
            data.set('body', attempt.body);
            data.set('client_nonce', attempt.nonce);
            for (const file of attempt.files) data.append('attachments[]', file, file.name);
            const response = await api.post(`${base}/${id}`, data, {
                params: query(), signal, onUploadProgress: progress,
            });
            return response.data;
        },
        async block(id, blocked) {
            const response = await api.put(`${base}/${id}/block`, { blocked }, { params: query() });
            return response.data.data;
        },
    };
}
