import api from '@/api/client';
import type { RequestOptions } from '@/api/client';

export const searchSkills = (...request: [options?: RequestOptions]) =>
    api.get('/skills', ...request);
