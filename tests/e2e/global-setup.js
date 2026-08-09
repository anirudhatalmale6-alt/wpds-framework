/**
 * Log in once as an administrator and cache the session for every spec.
 */
const { chromium } = require( '@playwright/test' );
const fs = require( 'fs' );
const path = require( 'path' );

module.exports = async () => {
	const baseURL = process.env.WP_BASE_URL || 'http://localhost:8888';
	const user = process.env.WP_USER || 'admin';
	const password = process.env.WP_PASSWORD || 'password';

	const authDir = path.join( __dirname, '.auth' );
	fs.mkdirSync( authDir, { recursive: true } );

	const browser = await chromium.launch();
	const page = await browser.newPage( { baseURL } );

	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', password );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );

	// Fail loudly and early rather than letting every spec fail with a confusing
	// "element not found" once it turns out we were never actually logged in.
	if ( ! ( await page.locator( '#wpadminbar' ).count() ) ) {
		throw new Error(
			`Could not sign in to ${ baseURL } as "${ user }". Set WP_USER / WP_PASSWORD.`
		);
	}

	await page
		.context()
		.storageState( { path: path.join( authDir, 'admin.json' ) } );
	await browser.close();
};
