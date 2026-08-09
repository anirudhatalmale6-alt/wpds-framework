/**
 * Token propagation — the framework's central promise, tested against a real page.
 *
 * "A developer should be able to redesign the system at the token level without
 * editing individual component instances."
 *
 * The test changes ONE token at the site level and reloads the SAME URL. Every
 * instance must restyle, and the post must be untouched: same content, same
 * modified timestamp, same rendered markup.
 */
const { test, expect } = require( '@playwright/test' );
const { publishPageWithBlocks, setTokenOverrides } = require( './helpers' );

test.describe( 'Token propagation', () => {
	test.afterEach( async ( { page } ) => {
		await page.goto( '/wp-admin/' );
		await setTokenOverrides( page, {} );
	} );

	test( 'one token change restyles every instance without touching the post', async ( {
		page,
	} ) => {
		const { id, link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — propagation',
			[
				[
					'wpds/service-card',
					{ title: 'One', icon: 'code', variant: 'default' },
				],
				[
					'wpds/service-card',
					{ title: 'Two', icon: 'star', variant: 'default' },
				],
				[
					'wpds/service-card',
					{ title: 'Three', icon: 'shield', variant: 'default' },
				],
			]
		);

		const readPage = async () => {
			await page.goto( link, { waitUntil: 'load' } );
			return page.evaluate( () => {
				const cards = [
					...document.querySelectorAll( '.wpds-service-card' ),
				];
				return {
					radii: cards.map(
						( el ) => getComputedStyle( el ).borderTopLeftRadius
					),
					titles: cards.map(
						( el ) =>
							el.querySelector( '.wpds-service-card__title' )
								.textContent
					),
					markup: cards.map( ( el ) => el.outerHTML ),
					tokenValue: getComputedStyle( document.documentElement )
						.getPropertyValue( '--wpds-radius-card' )
						.trim(),
				};
			} );
		};

		const readPost = async () => {
			await page.goto( '/wp-admin/' );
			return page.evaluate( async ( postId ) => {
				const post = await window.wp.apiFetch( {
					path: `/wp/v2/pages/${ postId }?context=edit`,
				} );
				return {
					modified: post.modified_gmt,
					content: post.content.raw,
				};
			}, id );
		};

		const before = await readPage();
		const postBefore = await readPost();

		expect( before.radii ).toHaveLength( 3 );
		expect( new Set( before.radii ).size ).toBe( 1 );
		expect( parseFloat( before.radii[ 0 ] ) ).toBeGreaterThan( 0 );

		// Change ONE token, at the site level. No post is opened, nothing is re-saved.
		await page.goto( '/wp-admin/' );
		await setTokenOverrides( page, { 'radius-card': '2px' } );

		const after = await readPage();
		const postAfter = await readPost();

		// Every instance restyled...
		expect( after.radii ).toEqual( [ '2px', '2px', '2px' ] );
		expect( after.tokenValue ).toBe( '2px' );
		expect( after.tokenValue ).not.toBe( before.tokenValue );

		// ...content is identical...
		expect( after.titles ).toEqual( before.titles );

		// ...the rendered markup is byte-identical (only the CSS changed)...
		expect( after.markup ).toEqual( before.markup );

		// ...and the post itself was never written to.
		expect( postAfter.content ).toBe( postBefore.content );
		expect( postAfter.modified ).toBe( postBefore.modified );
	} );

	test( 'a token change reaches a component that never names the token', async ( {
		page,
	} ) => {
		// Service Card's CTA is styled by Button's tokens. Changing a Button token must
		// reach it, because composition is a real dependency and not a copy.
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — composed token',
			[
				[
					'wpds/service-card',
					{ title: 'Composed', buttonText: 'Go', buttonUrl: '#' },
				],
			]
		);

		const radiusOfCta = async () => {
			await page.goto( link, { waitUntil: 'load' } );
			return page
				.locator( '.wpds-service-card .wpds-button' )
				.first()
				.evaluate(
					( el ) => getComputedStyle( el ).borderTopLeftRadius
				);
		};

		const before = await radiusOfCta();

		await page.goto( '/wp-admin/' );
		await setTokenOverrides( page, { 'radius-button': '11px' } );

		expect( await radiusOfCta() ).toBe( '11px' );
		expect( before ).not.toBe( '11px' );
	} );

	test( 'deprecated token names still resolve', async ( { page } ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — deprecated token',
			[ [ 'wpds/service-card', { title: 'Deprecated alias' } ] ]
		);

		await page.goto( link );

		// --wpds-text-title was renamed to --wpds-font-size-title in 0.3.0. Third-party
		// CSS written against the old name must keep working until 1.0.0.
		const { alias, replacement } = await page.evaluate( () => {
			const root = getComputedStyle( document.documentElement );
			return {
				alias: root.getPropertyValue( '--wpds-text-title' ).trim(),
				replacement: root
					.getPropertyValue( '--wpds-font-size-title' )
					.trim(),
			};
		} );

		expect( alias ).not.toBe( '' );
		expect( alias ).toBe( replacement );
	} );

	test( 'the theme can still win — no !important standoff', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — theme wins',
			[ [ 'wpds/service-card', { title: 'Theme wins' } ] ]
		);

		await page.goto( link );

		// A theme sets the token in its own stylesheet; ordinary cascade decides.
		const themed = await page.evaluate( () => {
			const style = document.createElement( 'style' );
			style.textContent = ':root{--wpds-radius-card:33px;}';
			document.head.appendChild( style );
			const card = document.querySelector( '.wpds-service-card' );
			return getComputedStyle( card ).borderTopLeftRadius;
		} );

		expect( themed ).toBe( '33px' );
	} );
} );
