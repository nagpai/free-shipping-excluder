import { defineConfig, devices } from '@playwright/test';

/**
 * E2E tests run against the site installed by `bin/install-test-env.sh e2e`,
 * served by PHP's built-in web server.
 */
const baseURL = process.env.E2E_URL || 'http://localhost:8889';
const wpCoreDir = process.env.WP_CORE_DIR || '/tmp/fse-test/wordpress';
const { port } = new URL( baseURL );

export default defineConfig( {
	testDir: './tests/e2e/specs',
	outputDir: './test-results',
	fullyParallel: false,
	workers: 1,
	forbidOnly: !! process.env.CI,
	retries: process.env.CI ? 1 : 0,
	timeout: 60_000,
	expect: { timeout: 15_000 },
	reporter: process.env.CI
		? [ [ 'list' ], [ 'github' ], [ 'html', { open: 'never' } ] ]
		: [ [ 'list' ], [ 'html', { open: 'never' } ] ],
	globalSetup: './tests/e2e/global-setup.ts',
	use: {
		baseURL,
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		video: process.env.CI ? 'retain-on-failure' : 'off',
		// Use a locally installed Chrome when PW_CHANNEL=chrome (e.g. offline machines).
		channel: process.env.PW_CHANNEL || undefined,
	},
	projects: [
		{
			name: 'chromium',
			use: { ...devices[ 'Desktop Chrome' ] },
		},
	],
	webServer: {
		command: `php -S localhost:${ port || 80 } -t "${ wpCoreDir }" tests/e2e/router.php`,
		url: `${ baseURL }/wp-login.php`,
		env: { PHP_CLI_SERVER_WORKERS: '4' },
		reuseExistingServer: ! process.env.CI,
		timeout: 60_000,
		stdout: 'ignore',
		stderr: 'ignore',
	},
} );
