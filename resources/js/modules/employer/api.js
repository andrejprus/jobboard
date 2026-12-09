import api from '@/services/api';

// The employer audience's API client. Every employer endpoint lives under /api/v1/employer (the
// shared client already adds /api). Pages call these functions, never `api` with a hand-typed URL.
//   - every method returns the response body: the Laravel resource envelope { data, meta?, links? }
//   - list endpoints take filters through `params`
//   - add one named function per endpoint below, next to `dashboard`
// Endpoints of the legacy views keep their current URLs inside those views, not here.
export const BASE = '/v1/employer';

const url = (path = '') => `${BASE}${path}`;
const body = (response) => response.data;

export const employerApi = {
    base: BASE,
    get: (path, config) => api.get(url(path), config).then(body),
    post: (path, data, config) => api.post(url(path), data, config).then(body),
    put: (path, data, config) => api.put(url(path), data, config).then(body),
    patch: (path, data, config) => api.patch(url(path), data, config).then(body),
    delete: (path, config) => api.delete(url(path), config).then(body),

    // Dashboard statistics: GET /api/v1/employer/dashboard (own company only)
    dashboard: (params = {}) => employerApi.get('/dashboard', { params }),
};

export default employerApi;
