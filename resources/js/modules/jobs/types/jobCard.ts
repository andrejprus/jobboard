import type { JobStatus } from '@/generated/enums';
import type { JobCardFacts, JobOccupationLabel } from '@/types/openapi.generated';

export interface JobCardListing {
    id: number;
    slug: string;
    title: string;
    description?: string | null;
    location?: string | null;
    city?: string | null;
    country?: string | null;
    salary_range?: string | null;
    currency?: string | null;
    type?: string | null;
    status?: JobStatus;
    company?: { name: string; logo?: string | null; verified?: boolean } | null;
    skills?: { id: number; name: string }[];
    posted_at?: string | null;
    created_at?: string | null;
    category?: string | null;
    subcategory?: JobOccupationLabel;
    profession?: JobOccupationLabel;
    card?: JobCardFacts;
    is_favorite?: boolean;
}
