import { ref } from 'vue';
import type { RequestOptions } from '@/api/client';

type Report = NonNullable<RequestOptions['onUploadProgress']>;

export function useUploadProgress() {
    const active = ref(false);
    const percent = ref<number>();
    let revision = 0;

    async function send<T>(upload: (report: Report) => Promise<T>): Promise<T> {
        const request = ++revision;
        percent.value = undefined;
        active.value = true;
        try {
            return await upload(({ loaded, total }) => {
                if (request === revision && active.value && typeof total === 'number' && total > 0
                    && Number.isFinite(total) && Number.isFinite(loaded)) {
                    percent.value = Math.max(0, Math.min(100, Math.round(100 * loaded / total)));
                }
            });
        } finally {
            if (request === revision) active.value = false;
        }
    }

    return { active, percent, send };
}
