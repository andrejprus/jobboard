import type { ApiEnvelope } from '@/types/api';
import type { RequestOptions } from './client';
import api from './client';

type CabinetPrefix = '/v1/admin' | '/v1/candidate' | '/v1/employer';
type Endpoint = `/${string}` | '';

export function scopedApi(base: CabinetPrefix) {
    const address = (path: Endpoint) => path.startsWith(base + '/') ? path : base + path;
    return {
        base,
        get<T = ApiEnvelope<unknown>>(path: Endpoint, config?: RequestOptions): Promise<T> {
            return api.get<T>(address(path), config).then(({ data }) => data);
        },
        post<T = ApiEnvelope<unknown>>(path: Endpoint, payload?: unknown, config?: RequestOptions): Promise<T> {
            return api.post<T>(address(path), payload, config).then(({ data }) => data);
        },
        put<T = ApiEnvelope<unknown>>(path: Endpoint, payload?: unknown, config?: RequestOptions): Promise<T> {
            return api.put<T>(address(path), payload, config).then(({ data }) => data);
        },
        patch<T = ApiEnvelope<unknown>>(path: Endpoint, payload?: unknown, config?: RequestOptions): Promise<T> {
            return api.patch<T>(address(path), payload, config).then(({ data }) => data);
        },
        delete<T = ApiEnvelope<unknown>>(path: Endpoint, config?: RequestOptions): Promise<T> {
            return api.delete<T>(address(path), config).then(({ data }) => data);
        },
    };
}
