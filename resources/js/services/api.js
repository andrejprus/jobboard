import axios from 'axios';

// The one HTTP client of the SPA. Sanctum SPA (cookie) auth on the same origin: the session and
// XSRF-TOKEN cookies are sent with every request, no bearer token is ever stored or sent.
//
// No default Content-Type here: axios sets application/json for plain objects by itself, and a
// forced JSON Content-Type makes axios serialise FormData (file uploads) to JSON, dropping files.
const api = axios.create({
    baseURL: '/api',
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
    withCredentials: true,
    withXSRFToken: true,
});

/**
 * A human readable message for a failed request: the server's `message` when it sent one,
 * otherwise `fallback`; a network text when the server could not be reached at all.
 */
export function errorMessage(error, fallback = 'Something went wrong. Please try again.') {
    if (!error?.response) {
        return 'Could not reach the server. Check your connection and try again.';
    }
    return error.response.data?.message || fallback;
}

export default api;
