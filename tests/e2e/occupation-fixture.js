import { expect } from '@playwright/test';

export async function lpkPaths(request) {
    const job = await request.get('/api/v1/public/jobs/seo-fixture-engineer');
    expect(job.ok()).toBe(true);
    const { data } = await job.json();
    expect(data.profession.code).toBe('251203');
    expect(data.subcategory.code).toBe('2512');
    const category = `/job-categories/categories/${data.category_id}`;
    const branch = `/job-categories/subcategories/${data.subcategory.id}`;

    return { data, category, branch };
}
