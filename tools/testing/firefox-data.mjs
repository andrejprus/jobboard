import { mkdirSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

export function firefoxAppData(selected) {
    if (!selected || process.platform !== 'darwin') return { env: {}, close() {} };
    const directory = mkdtempSync(join(tmpdir(), 'jobboard-firefox-data-'));
    const close = () => {
        // macOS may create Documents just as the last browser process exits.
        for (let attempt = 0; ; attempt++) {
            try {
                rmSync(directory, { recursive: true, force: true, maxRetries: 4, retryDelay: 150 });
                return;
            } catch (error) {
                if (error.code !== 'ENOTEMPTY' || attempt >= 3) throw error;
            }
        }
    };
    try {
        mkdirSync(join(directory, 'Library', 'Application Support'), { recursive: true, mode: 0o700 });
        mkdirSync(join(directory, 'Documents'), { mode: 0o700 });
        mkdirSync(join(directory, 'Downloads'), { mode: 0o700 });
    } catch (error) {
        close();
        throw error;
    }
    return { env: { CFFIXED_USER_HOME: directory }, close };
}
