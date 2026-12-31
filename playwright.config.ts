import { defineConfig, devices } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { createHmac, randomBytes } from 'node:crypto';
import { resolve } from 'node:path';

/**
 * Sets a value for this run. The first load of this file makes the value and
 * puts it in the environment. The test workers load this file again and
 * inherit it, so all of them use the same value.
 */
function once(name: string, make: () => string): string {
    return (process.env[name] ||= make());
}

function freePort(): string {
    return execFileSync(process.execPath, [
        '-e',
        "const s = require('node:net').createServer(); s.listen(0, '127.0.0.1', () => { console.log(s.address().port); s.close(); });",
    ])
        .toString()
        .trim();
}

// Set E2E_PORT and E2E_SETUP_PORT to choose the ports.
const port = once('E2E_PORT', freePort);
const setupPort = once('E2E_SETUP_PORT', freePort);

// The setup token comes from the APP_KEY (App\\Support\\InstanceSetup), so the
// tests make the key here and the token from it.
const appKey = once('E2E_APP_KEY', () => `base64:${randomBytes(32).toString('base64')}`);
once('E2E_SETUP_TOKEN', () =>
    createHmac('sha256', appKey).update('feedbackpilgrim-setup').digest('hex').slice(0, 32),
);

const server = {
    reuseExistingServer: false,
    timeout: 120_000,
    stdout: 'ignore',
    stderr: 'pipe',
    // "artisan serve" runs the PHP workers in their own process group and
    // stops that group when it gets SIGTERM. The default SIGKILL leaves the
    // workers alive, and the teardown then waits until the job times out.
    gracefulShutdown: { signal: 'SIGTERM', timeout: 15_000 },
} as const;

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    // The specs share one SQLite database and one PHP server.
    workers: 1,
    // Vue compiles the server HTML in the browser on each page load. On a busy
    // machine that takes seconds, so the limits are higher than the defaults.
    timeout: 90_000,
    expect: { timeout: 20_000 },
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: `http://localhost:${port}`,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        {
            name: 'chromium',
            use: {
                ...devices['Desktop Chrome'],
                // CI uses the bundled Chromium. If it does not start on a local
                // machine, set E2E_BROWSER_CHANNEL=chrome to use Google Chrome.
                channel: process.env.E2E_BROWSER_CHANNEL || undefined,
            },
        },
    ],
    webServer: [
        {
            command: [
                'node tests/e2e/support/prepare-env.mjs',
                'php artisan migrate:fresh --env=e2e --seed --seeder="Database\\Seeders\\E2eSeeder" --no-interaction',
                `php artisan serve --env=e2e --host=127.0.0.1 --port=${port} --no-reload`,
            ].join(' && '),
            url: `http://127.0.0.1:${port}/up`,
            // The PHP server answers one request at a time by default. More
            // workers serve the page and its assets together.
            env: { PHP_CLI_SERVER_WORKERS: '4' },
            ...server,
        },
        {
            // An instance with no user, for the first-run setup. Playwright
            // starts it after the first server, which writes .env.e2e.
            command: [
                'php artisan migrate --env=e2e --no-interaction',
                `php artisan serve --env=e2e --host=127.0.0.1 --port=${setupPort} --no-reload`,
            ].join(' && '),
            url: `http://127.0.0.1:${setupPort}/up`,
            env: { DB_DATABASE: resolve('database/e2e-setup.sqlite'), APP_URL: `http://localhost:${setupPort}` },
            ...server,
        },
    ],
});
