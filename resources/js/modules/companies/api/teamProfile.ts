import * as apiRoutes from '@/generated/apiRoutes';
import { employerApi } from '@/api/employer';
import type { RequestOptions } from '@/api/client';

interface TeamProfile {
    work_email?: string | null;
    work_phone?: string | null;
    professional_description?: string | null;
    is_public_contact: boolean;
}

export function saveOwnCompanyTeamProfile(fields: TeamProfile, options?: RequestOptions) {
    return employerApi.patch<{ data: TeamProfile }>(apiRoutes.audienceEmployerTeamProfileUpdate(), fields, options);
}
