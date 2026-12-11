import { defineConfig } from '@playwright/test';
import base from './playwright.config.js';

export default defineConfig({
    ...base,
    testDir: './tests/visual-routes',
    outputDir: './test-results/visual-routes/artifacts',
    projects: base.projects.filter(({ name }) => name === (process.env.JOBBOARD_E2E_VISUAL_BROWSER ?? 'chromium')),
    use: { ...base.use, locale: 'en-US' },
});
