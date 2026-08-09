/**
 * Shared helpers for the WPDS end-to-end suite.
 *
 * Content is created through the block editor's own data layer rather than through
 * WP-CLI or SQL. That keeps the suite portable (it needs nothing but a logged-in
 * browser) and, more usefully, means every spec exercises the same insertion and
 * save path an author would.
 */

/**
 * Open a fresh post in the block editor and dismiss anything modal.
 *
 * @param {import('@playwright/test').Page} page   Playwright page.
 * @param {string}                          [type] Post type.
 */
async function openEditor( page, type = 'page' ) {
	await page.goto( `/wp-admin/post-new.php?post_type=${ type }` );
	await page.waitForFunction(
		() =>
			window.wp &&
			window.wp.data &&
			window.wp.data.select( 'core/block-editor' ),
		null,
		{ timeout: 30000 }
	);
	// The welcome guide steals focus and covers the canvas on a fresh install.
	await page.evaluate( () => {
		const prefs = window.wp.data.dispatch( 'core/preferences' );
		if ( prefs && prefs.set ) {
			prefs.set( 'core/edit-post', 'welcomeGuide', false );
			prefs.set( 'core/edit-site', 'welcomeGuide', false );
		}
	} );
	await page.keyboard.press( 'Escape' );
}

/**
 * Create and publish a page whose content is the given blocks.
 *
 * @param {import('@playwright/test').Page} page   Playwright page.
 * @param {string}                          title  Page title.
 * @param {Array}                           blocks [ name, attributes ] pairs.
 * @return {Promise<{id:number,link:string}>} The published page.
 */
async function publishPageWithBlocks( page, title, blocks ) {
	await openEditor( page );

	const result = await page.evaluate(
		async ( { title: pageTitle, blocks: blockSpecs } ) => {
			const { dispatch, select } = window.wp.data;
			const { createBlock } = window.wp.blocks;

			dispatch( 'core/editor' ).editPost( {
				title: pageTitle,
				status: 'publish',
			} );
			dispatch( 'core/block-editor' ).resetBlocks(
				blockSpecs.map( ( [ name, attributes ] ) =>
					createBlock( name, attributes )
				)
			);

			await dispatch( 'core/editor' ).savePost();

			const post = select( 'core/editor' ).getCurrentPost();
			return { id: post.id, link: post.link };
		},
		{ title, blocks }
	);

	if ( ! result.id ) {
		throw new Error( `Failed to publish "${ title }".` );
	}
	return result;
}

/**
 * Every block currently in the editor, flattened (inner blocks included).
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @return {Promise<Array>} Flattened block list.
 */
async function editorBlocks( page ) {
	return page.evaluate( () => {
		const walk = ( blocks ) =>
			blocks.flatMap( ( block ) => [
				{
					name: block.name,
					isValid: block.isValid,
					attributes: block.attributes,
					clientId: block.clientId,
				},
				...walk( block.innerBlocks || [] ),
			] );
		return walk( window.wp.data.select( 'core/block-editor' ).getBlocks() );
	} );
}

/**
 * A locator root for the editor canvas.
 *
 * WordPress iframes the canvas when every block on the page uses API v3, and does
 * not when something forces the legacy path. Both are legitimate, so resolve which
 * one is in play rather than assuming.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @return {Promise<import('@playwright/test').Locator|import('@playwright/test').FrameLocator>} Root.
 */
async function editorCanvas( page ) {
	const iframe = page.locator( 'iframe[name="editor-canvas"]' );
	if ( await iframe.count() ) {
		return page.frameLocator( 'iframe[name="editor-canvas"]' );
	}
	return page.locator( 'body' );
}

/**
 * Set (or clear) a site-level token override through the E2E helper plugin.
 *
 * Uses the documented `wpds/token_overrides` extension point, so the test exercises
 * the real override path rather than a rebuilt stylesheet.
 *
 * @param {import('@playwright/test').Page} page      Playwright page (must be logged in).
 * @param {Object}                          overrides Token name => value. Empty clears.
 */
async function setTokenOverrides( page, overrides ) {
	const response = await page.evaluate( async ( body ) => {
		return window.wp.apiFetch( {
			path: '/wpds-e2e/v1/token-overrides',
			method: 'POST',
			data: { overrides: body },
		} );
	}, overrides );

	if ( ! response || true !== response.ok ) {
		throw new Error(
			'The WPDS E2E helper plugin did not respond. Is tests/e2e/mu-plugins mapped into wp-content/mu-plugins?'
		);
	}
}

/**
 * Fetch a URL's raw HTML, bypassing the browser cache.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @param {string}                          url  URL.
 * @return {Promise<string>} Response body.
 */
async function rawHtml( page, url ) {
	const response = await page.request.get( url, {
		headers: { 'Cache-Control': 'no-cache' },
	} );
	return response.text();
}

/**
 * Which WPDS stylesheet handles a rendered page actually loads.
 *
 * WordPress prints each handle as `id="<handle>-css"` on the <link> (or on the
 * <style> element when the stylesheet is inlined by wp_maybe_inline_styles).
 *
 * @param {string} html Page HTML.
 * @return {string[]} Sorted handles.
 */
function wpdsStyleHandles( html ) {
	const handles = new Set();
	const pattern = /id=["'](wpds-[a-z0-9-]+?)(?:-inline)?-css["']/g;
	let match;
	while ( ( match = pattern.exec( html ) ) !== null ) {
		handles.add( match[ 1 ] );
	}
	return [ ...handles ].sort();
}

module.exports = {
	openEditor,
	publishPageWithBlocks,
	editorBlocks,
	editorCanvas,
	setTokenOverrides,
	rawHtml,
	wpdsStyleHandles,
};
