import api from '@/services/api';

// The admin audience's API client. Every admin endpoint lives under /api/v1/admin (the shared
// client already adds /api). Pages call these functions, never `api` with a hand-typed URL, so the
// prefix exists in exactly one place.
//   - every method returns the response body: the Laravel resource envelope { data, meta?, links? }
//   - list endpoints take filters through `params` (page, per_page, sort, search, period, country, ...)
//   - add one named function per endpoint below, next to `dashboard`
// Endpoints of the legacy views keep their current URLs inside those views, not here.
export const BASE = '/v1/admin';

const url = (path = '') => `${BASE}${path}`;
const body = (response) => response.data;

export const adminApi = {
    base: BASE,
    get: (path, config) => api.get(url(path), config).then(body),
    post: (path, data, config) => api.post(url(path), data, config).then(body),
    put: (path, data, config) => api.put(url(path), data, config).then(body),
    patch: (path, data, config) => api.patch(url(path), data, config).then(body),
    delete: (path, config) => api.delete(url(path), config).then(body),

    // Dashboard statistics: GET /api/v1/admin/dashboard?period=&country=&category=&company=
    dashboard: (params = {}) => adminApi.get('/dashboard', { params }),
};

export default adminApi;
