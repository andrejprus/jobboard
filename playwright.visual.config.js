import { defineConfig } from '@playwright/test';
import { fileURLToPath } from 'node:url';

const port = 8162;

export default defineConfig({
    testDir: './tests/visual',
    outputDir: './test-results/visual',
    workers: 1,
    testMatch: '**/*.spec.js',
    updateSnapshots: 'none',
    snapshotPathTemplate: '{testDir}/baselines/{platform}/{arg}{ext}',
    use: {
        browserName: 'chromium',
        baseURL: `http://127.0.0.1:${port}`,
        colorScheme: 'light',
        deviceScaleFactor: 1,
        locale: 'en-US',
        trace: 'retain-on-failure',
    },
    expect: {
        toHaveScreenshot: {
            animations: 'disabled',
            caret: 'hide',
            maxDiffPixelRatio: 0.001,
            stylePath: fileURLToPath(new URL('./test-results/visual-assets/screenshot.css', import.meta.url)),
        },
    },
    webServer: {
        command: `node tools/testing/serve-visual.mjs ${port}`,
        url: `http://127.0.0.1:${port}/`,
        timeout: 180_000,
        reuseExistingServer: false,
    },
});
