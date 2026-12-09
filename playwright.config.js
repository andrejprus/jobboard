import { defineConfig, devices } from '@playwright/test';

const port = Number(process.env.JOBBOARD_E2E_PORT || 8161);

export default defineConfig({
    testDir: './tests/e2e',
    outputDir: './test-results/e2e',
    workers: 1,
    timeout: 45_000,
    expect: { timeout: 8_000 },
    use: {
        baseURL: `http://127.0.0.1:${port}`,
        actionTimeout: 12_000,
        testIdAttribute: 'data-test',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        ...devices['Desktop Chrome'],
    },
    webServer: {
        command: `node tools/testing/serve-app.mjs ${port}`,
        url: `http://127.0.0.1:${port}/up`,
        timeout: 120_000,
        reuseExistingServer: false,
        stderr: 'ignore',
    },
});
