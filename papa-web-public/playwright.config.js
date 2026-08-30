import { defineConfig, devices } from '@playwright/test';

const supportedDesktopViewport = { width: 1280, height: 720 };
const serverPort = process.env.PLAYWRIGHT_PORT || '18083';
const browserBaseUrl = process.env.PLAYWRIGHT_BASE_URL || `http://127.0.0.1:${serverPort}`;

export default defineConfig({
    testDir: './tests/Browser',
    fullyParallel: false,
    forbidOnly: Boolean(process.env.CI),
    retries: process.env.CI ? 1 : 0,
    timeout: 90_000,
    reporter: process.env.CI
        ? [['line'], ['junit', { outputFile: 'storage/test-results/playwright-junit.xml' }]]
        : 'list',
    use: {
        baseURL: browserBaseUrl,
        trace: 'on-first-retry',
    },
    webServer: {
        command: `cd public && php -S 127.0.0.1:${serverPort} -t . ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        url: `${browserBaseUrl}/login`,
        reuseExistingServer: false,
        timeout: 120_000,
        env: {
            ...process.env,
            APP_ENV: 'testing',
            APP_KEY: process.env.APP_KEY || 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            SESSION_DRIVER: 'file',
            CACHE_STORE: 'file',
        },
    },
    projects: [
        {
            name: 'desktop-chromium',
            use: {
                ...devices['Desktop Chrome'],
                channel: 'chrome',
                viewport: supportedDesktopViewport,
            },
        },
    ],
});
