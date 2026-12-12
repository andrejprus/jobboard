import { defineConfig, devices } from '@playwright/test';

const port = Number(process.env.JOBBOARD_E2E_PORT || 8161);
const serverTimeout = Number(process.env.JOBBOARD_E2E_SERVER_TIMEOUT_MS || 120_000);
const brandedBrowsers = process.env.JOBBOARD_BRANDED_BROWSERS === '1' ? [
    { name: 'chrome', use: { ...devices['Desktop Chrome'], channel: 'chrome' } },
    {
        name: 'edge',
        use: {
            ...devices['Desktop Edge'],
            ...(process.env.JOBBOARD_EDGE_EXECUTABLE
                ? { launchOptions: { executablePath: process.env.JOBBOARD_EDGE_EXECUTABLE } }
                : { channel: 'msedge' }),
        },
    },
] : [];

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
    },
    projects: [
        { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
        { name: 'firefox', use: { ...devices['Desktop Firefox'] } },
        { name: 'webkit', use: { ...devices['Desktop Safari'] } },
        { name: 'desktop', use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } } },
        { name: 'tablet', use: { ...devices['Desktop Chrome'], viewport: { width: 768, height: 1024 }, hasTouch: true } },
        { name: 'mobile', use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } },
        { name: 'android-chrome', use: { ...devices['Pixel 7'] } },
        { name: 'ios-webkit', use: { ...devices['iPhone 15'] } },
        ...brandedBrowsers,
    ],
    webServer: {
        command: `node tools/testing/serve-app.mjs ${port}`,
        url: `http://127.0.0.1:${port}/up`,
        timeout: serverTimeout,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 5_000 },
        reuseExistingServer: false,
        stderr: 'ignore',
    },
});
