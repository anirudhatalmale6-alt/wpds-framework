/**
 * The library contract, checked in a real WordPress over EVERY registered component.
 *
 * The PHP conformance suite checks what can be checked from the filesystem. This is
 * its counterpart on the WordPress side, and it works the same way: it DISCOVERS the
 * components at runtime rather than naming them, so adding a component brings it
 * under these checks automatically.
 *
 * Naming components here would mean component #50 needs its own spec written by
 * hand, which is precisely how a contract stops being enforced.
 */
const { test, expect } = require( '@playwright/test' );
const {
	openEditor,
	publishPageWithBlocks,
	editorBlocks,
	rawHtml,
	wpdsStyleHandles,
} = require( './helpers' );

/**
 * Every registered WPDS component, read from the editor at runtime.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @return {Promise<Array>} Block types.
 */
async function wpdsBlockTypes( page ) {
	await openEditor( page );
	return page.evaluate( () =>
		window.wp.blocks
			.getBlockTypes()
			.filter( ( type ) => type.name.startsWith( 'wpds/' ) )
			.map( ( type ) => ( {
				name: type.name,
				title: type.title,
				category: type.category,
				supports: type.supports || {},
				attributes: Object.keys( type.attributes || {} ),
			} ) )
	);
}

test.describe( 'Component library', () => {
	test( 'every component registers, and there are more than the original three', async ( {
		page,
	} ) => {
		const types = await wpdsBlockTypes( page );

		expect( types.length ).toBeGreaterThan( 3 );
		for ( const original of [
			'wpds/button',
			'wpds/card',
			'wpds/service-card',
		] ) {
			expect(
				types.map( ( t ) => t.name ),
				`${ original } disappeared — the library must be additive`
			).toContain( original );
		}
	} );

	test( 'no component anywhere exposes per-instance design controls', async ( {
		page,
	} ) => {
		const types = await wpdsBlockTypes( page );
		const offenders = [];

		for ( const type of types ) {
			for ( const locked of [ 'color', 'typography', 'spacing' ] ) {
				if ( type.supports[ locked ] ) {
					offenders.push( `${ type.name } exposes ${ locked }` );
				}
			}
		}

		expect(
			offenders,
			'the design lock must hold for the whole library, not just the components someone remembered to check'
		).toEqual( [] );
	} );

	test( 'every component groups under one inserter category', async ( {
		page,
	} ) => {
		const types = await wpdsBlockTypes( page );
		const categories = [ ...new Set( types.map( ( t ) => t.category ) ) ];

		expect( categories ).toEqual( [ 'wpds-cards' ] );
	} );

	test( 'every component inserts, saves, and re-parses as valid', async ( {
		page,
	} ) => {
		const types = await wpdsBlockTypes( page );

		const { id } = await publishPageWithBlocks(
			page,
			'WPDS E2E — whole library',
			types.map( ( type ) => [ type.name, {} ] )
		);

		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		await page.waitForFunction( () => {
			const blocks = window.wp?.data
				?.select( 'core/block-editor' )
				?.getBlocks();
			return blocks && blocks.length > 0;
		} );

		const blocks = await editorBlocks( page );
		const invalid = blocks
			.filter( ( b ) => ! b.isValid )
			.map( ( b ) => b.name );

		expect(
			invalid,
			'these components did not survive a save/reload cycle'
		).toEqual( [] );
		expect( blocks.length ).toBeGreaterThanOrEqual( types.length );
	} );

	test( 'a page of the whole library renders without PHP notices', async ( {
		page,
	} ) => {
		const types = await wpdsBlockTypes( page );

		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — library render',
			types.map( ( type ) => [ type.name, {} ] )
		);

		const html = await rawHtml( page, link );

		for ( const noise of [
			'Warning:',
			'Notice:',
			'Deprecated:',
			'Fatal error',
		] ) {
			expect(
				html,
				`rendering the whole library produced a PHP ${ noise }`
			).not.toContain( noise );
		}
	} );

	test( 'a page of the whole library loads every component stylesheet exactly once', async ( {
		page,
	} ) => {
		const types = await wpdsBlockTypes( page );

		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — library assets',
			types.map( ( type ) => [ type.name, {} ] )
		);

		const handles = wpdsStyleHandles( await rawHtml( page, link ) );

		expect( handles ).toContain( 'wpds-tokens' );
		for ( const type of types ) {
			const slug = type.name.replace( 'wpds/', '' );
			expect(
				handles,
				`${ type.name } is on the page but its CSS did not load`
			).toContain( `wpds-${ slug }-style` );
		}
		// Set semantics: a handle appearing twice would mean a duplicate registration.
		expect( new Set( handles ).size ).toBe( handles.length );
	} );

	test( 'composition: a Hero alone pulls in the CSS of everything it renders', async ( {
		page,
	} ) => {
		// Hero → Container, Heading, Text, Button. None of those blocks is on this page;
		// their stylesheets must arrive anyway, or the hero renders unstyled fragments.
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — hero composition',
			[
				[
					'wpds/hero',
					{
						heading: 'Composed',
						subheading: 'Sub',
						buttonText: 'Go',
						buttonUrl: '#',
					},
				],
			]
		);

		const handles = wpdsStyleHandles( await rawHtml( page, link ) );

		for ( const dependency of [
			'container',
			'heading',
			'text',
			'button',
		] ) {
			expect(
				handles,
				`Hero renders .wpds-${ dependency } but its CSS did not load`
			).toContain( `wpds-${ dependency }-style` );
		}
		expect(
			handles,
			'a Hero page should not drag in unrelated components'
		).not.toContain( 'wpds-testimonial-style' );

		await page.goto( link );
		const button = page.locator( '.wpds-hero .wpds-button' ).first();
		const display = await button.evaluate(
			( el ) => getComputedStyle( el ).display
		);
		expect(
			[ 'inline-flex', 'flex' ],
			'the hero CTA rendered unstyled'
		).toContain( display );
	} );

	test( 'composition: a Pricing Card alone pulls in Badge, Feature List, Icon and Button', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — pricing composition',
			[
				[
					'wpds/pricing-card',
					{
						planName: 'Pro',
						price: '$29',
						period: 'per month',
						badgeText: 'Popular',
						features: [
							{ icon: 'check', text: 'Everything in Starter' },
							{ icon: 'zap', text: 'Priority support' },
						],
						buttonText: 'Choose Pro',
						buttonUrl: '#',
					},
				],
			]
		);

		const handles = wpdsStyleHandles( await rawHtml( page, link ) );

		for ( const dependency of [
			'badge',
			'feature-list',
			'icon',
			'button',
		] ) {
			expect(
				handles,
				`Pricing Card renders .wpds-${ dependency } but its CSS did not load`
			).toContain( `wpds-${ dependency }-style` );
		}

		await page.goto( link );
		await expect(
			page.locator( '.wpds-pricing-card .wpds-badge' )
		).toHaveText( 'Popular' );
		await expect(
			page.locator( '.wpds-pricing-card .wpds-feature-list__item' )
		).toHaveCount( 2 );
		await expect(
			page.locator( '.wpds-pricing-card .wpds-icon svg' )
		).toHaveCount( 2 );
	} );

	test( 'one token change restyles components across the whole library', async ( {
		page,
	} ) => {
		// The framework's central promise, now over many components at once rather than
		// three instances of one.
		const { setTokenOverrides } = require( './helpers' );

		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — library propagation',
			[
				[ 'wpds/card', {} ],
				[ 'wpds/service-card', { title: 'Card' } ],
				[ 'wpds/testimonial', { quote: 'Quote', author: 'Author' } ],
				[
					'wpds/cta',
					{ heading: 'CTA', buttonText: 'Go', buttonUrl: '#' },
				],
			]
		);

		const radii = async () => {
			await page.goto( link, { waitUntil: 'load' } );
			return page.evaluate( () =>
				[
					'.wpds-card',
					'.wpds-service-card',
					'.wpds-testimonial',
					'.wpds-cta',
				].map( ( selector ) => {
					const el = document.querySelector( selector );
					return el
						? getComputedStyle( el ).borderTopLeftRadius
						: null;
				} )
			);
		};

		const before = await radii();
		expect(
			before.every( ( value ) => value && parseFloat( value ) > 0 )
		).toBe( true );

		await page.goto( '/wp-admin/' );
		await setTokenOverrides( page, { 'radius-card': '1px' } );

		expect( await radii() ).toEqual( [ '1px', '1px', '1px', '1px' ] );

		await page.goto( '/wp-admin/' );
		await setTokenOverrides( page, {} );
	} );

	test( 'the FAQ discloses without any JavaScript', async ( { page } ) => {
		const { link } = await publishPageWithBlocks( page, 'WPDS E2E — faq', [
			[
				'wpds/faq',
				{
					items: [
						{ question: 'Does it need JavaScript?', answer: 'No.' },
						{
							question: 'Is it keyboard accessible?',
							answer: 'Yes.',
						},
					],
				},
			],
		] );

		// Load with JavaScript disabled: native <details> must still work.
		const context = await page
			.context()
			.browser()
			.newContext( { javaScriptEnabled: false } );
		const noJs = await context.newPage();
		await noJs.goto( link );

		const answer = noJs.locator( '.wpds-faq__answer' ).first();
		await expect( answer ).toBeHidden();

		await noJs.locator( '.wpds-faq__question' ).first().click();
		await expect( answer ).toBeVisible();

		await context.close();
	} );

	test( 'every dynamic component escapes hostile content', async ( {
		page,
	} ) => {
		const hostile = '"><script>alert(1)</script>';

		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — escaping',
			[
				[
					'wpds/service-card',
					{ title: hostile, description: hostile },
				],
				[ 'wpds/icon', { name: hostile, label: hostile } ],
				[
					'wpds/feature-list',
					{ items: [ { icon: hostile, text: hostile } ] },
				],
				[
					'wpds/faq',
					{ items: [ { question: hostile, answer: hostile } ] },
				],
				[
					'wpds/pricing-card',
					{
						planName: hostile,
						price: hostile,
						features: [ { icon: 'check', text: hostile } ],
					},
				],
			]
		);

		const html = await rawHtml( page, link );

		expect( html ).not.toContain( '<script>alert(1)</script>' );
		expect( html ).toContain( '&lt;script&gt;' );
	} );
} );
