/**
 * Playwright configuration for the WPDS end-to-end suite.
 *
 * The E2E suite covers what the PHP unit suite deliberately cannot: real block
 * registration, the block editor, attribute persistence through a save/reload cycle,
 * which stylesheets a rendered page actually loads, and accessibility of the output.
 *
 * It runs against ANY WordPress with the plugin active. Point it at one with:
 *
 *     WP_BASE_URL=http://127.0.0.1:8971 npx playwright test
 *
 * CI uses @wordpress/env (see .wp-env.json), which serves on :8888 by default.
 */
const { defineConfig, devices } = require( '@playwright/test' );

const baseURL = process.env.WP_BASE_URL || 'http://localhost:8888';

module.exports = defineConfig( {
	testDir: './tests/e2e',
	// The suite mutates shared site state (token overrides, published pages), so it
	// runs serially. Correctness over wall-clock here: the whole run is under a minute.
	fullyParallel: false,
	workers: 1,
	forbidOnly: !! process.env.CI,
	retries: process.env.CI ? 1 : 0,
	reporter: process.env.CI
		? [ [ 'list' ], [ 'html', { open: 'never' } ] ]
		: 'list',
	timeout: 60000,
	expect: { timeout: 10000 },
	globalSetup: require.resolve( './tests/e2e/global-setup.js' ),
	use: {
		baseURL,
		storageState: 'tests/e2e/.auth/admin.json',
		viewport: { width: 1280, height: 720 },
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
	projects: [
		{
			name: 'chromium',
			use: { ...devices[ 'Desktop Chrome' ] },
		},
	],
} );
