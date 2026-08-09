/**
 * The rendered front end: markup, asset loading, and the absence of React.
 */
const { test, expect } = require( '@playwright/test' );
const {
	publishPageWithBlocks,
	rawHtml,
	wpdsStyleHandles,
} = require( './helpers' );

test.describe( 'Front end', () => {
	test( 'a dynamic component renders semantic markup', async ( { page } ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — markup',
			[
				[
					'wpds/service-card',
					{
						title: 'Custom Development',
						description: 'Bespoke builds.',
						icon: 'code',
						buttonText: 'Learn More',
						buttonUrl: 'https://example.test/dev',
					},
				],
			]
		);

		await page.goto( link );

		const card = page.locator( '.wpds-service-card' ).first();
		await expect( card ).toBeVisible();
		await expect(
			card.locator( 'h3.wpds-service-card__title' )
		).toHaveText( 'Custom Development' );
		await expect( card.locator( 'p.wpds-service-card__desc' ) ).toHaveText(
			'Bespoke builds.'
		);
		await expect( card.locator( 'a.wpds-button' ) ).toHaveAttribute(
			'href',
			'https://example.test/dev'
		);
		expect( await card.evaluate( ( el ) => el.tagName ) ).toBe( 'ARTICLE' );
	} );

	test( 'the icon resolves to inline SVG on the front end', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks( page, 'WPDS E2E — svg', [
			[ 'wpds/service-card', { title: 'Icon', icon: 'rocket' } ],
		] );

		await page.goto( link );

		const icon = page.locator( '.wpds-service-card__icon' ).first();
		await expect( icon.locator( 'svg' ) ).toHaveCount( 1 );
		await expect( icon ).toHaveAttribute( 'aria-hidden', 'true' );
	} );

	test( 'structure choices become classes, never inline style', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — structure',
			[
				[
					'wpds/service-card',
					{
						title: 'Structured',
						variant: 'elevated',
						alignment: 'center',
						layout: 'horizontal',
					},
				],
			]
		);

		await page.goto( link );

		const card = page.locator( '.wpds-service-card' ).first();
		const className = await card.getAttribute( 'class' );
		expect( className ).toContain( 'wpds-service-card--elevated' );
		expect( className ).toContain( 'wpds-service-card--align-center' );
		expect( className ).toContain( 'wpds-service-card--horizontal' );

		// Service Card whitelists no instance overrides, so it must emit no style attribute.
		expect( await card.getAttribute( 'style' ) ).toBeNull();
	} );

	test( 'no React is shipped to the front end', async ( { page } ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — no react',
			[
				[ 'wpds/service-card', { title: 'No React', icon: 'star' } ],
				[ 'wpds/button', { text: 'No React', url: '#' } ],
			]
		);

		const html = await rawHtml( page, link );

		expect( html ).not.toMatch( /id=["']wp-element-js/ );
		expect( html ).not.toMatch( /id=["']react-(dom-)?js/ );
		expect( html ).not.toMatch( /wpds-editor-js/ );

		await page.goto( link );
		expect( await page.evaluate( () => typeof window.React ) ).toBe(
			'undefined'
		);
	} );

	test( 'a page loads CSS only for the components it renders', async ( {
		page,
	} ) => {
		const cards = await publishPageWithBlocks(
			page,
			'WPDS E2E — cards only',
			[
				[ 'wpds/service-card', { title: 'One', icon: 'code' } ],
				[ 'wpds/service-card', { title: 'Two', icon: 'star' } ],
			]
		);
		const buttons = await publishPageWithBlocks(
			page,
			'WPDS E2E — button only',
			[ [ 'wpds/button', { text: 'Only me', url: '#' } ] ]
		);

		const cardHandles = wpdsStyleHandles(
			await rawHtml( page, cards.link )
		);
		const buttonHandles = wpdsStyleHandles(
			await rawHtml( page, buttons.link )
		);

		// Tokens are global; component CSS is not.
		expect( cardHandles ).toContain( 'wpds-tokens' );
		expect( cardHandles ).toContain( 'wpds-service-card-style' );
		expect(
			cardHandles,
			'the Services page must not pay for the Card component'
		).not.toContain( 'wpds-card-style' );

		expect( buttonHandles ).toContain( 'wpds-tokens' );
		expect( buttonHandles ).toContain( 'wpds-button-style' );
		expect(
			buttonHandles,
			'a Button-only page must not load Service Card CSS'
		).not.toContain( 'wpds-service-card-style' );
	} );

	test( 'composition pulls a used component’s CSS in, and styles it', async ( {
		page,
	} ) => {
		// Service Card renders a .wpds-button internally. Before 0.2.1 that CTA arrived
		// unstyled on a page with no Button block; this is the regression guard.
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — composition',
			[
				[
					'wpds/service-card',
					{
						title: 'Composed',
						icon: 'code',
						buttonText: 'Go',
						buttonUrl: '#',
					},
				],
			]
		);

		const handles = wpdsStyleHandles( await rawHtml( page, link ) );
		expect( handles ).toContain( 'wpds-button-style' );

		await page.goto( link );
		const cta = page.locator( '.wpds-service-card .wpds-button' ).first();
		const styles = await cta.evaluate( ( el ) => {
			const computed = getComputedStyle( el );
			return {
				display: computed.display,
				radius: computed.borderTopLeftRadius,
				padding: computed.paddingLeft,
			};
		} );

		// The CTA is a flex item, so CSS blockifies its `inline-flex` to `flex`. Either
		// value means Button's stylesheet arrived; an unstyled <a> would be `inline`.
		expect(
			[ 'inline-flex', 'flex' ],
			'the nested CTA rendered as an unstyled link'
		).toContain( styles.display );
		expect( parseFloat( styles.radius ) ).toBeGreaterThan( 0 );
		expect( parseFloat( styles.padding ) ).toBeGreaterThan( 0 );
	} );

	test( 'variant CSS arrives with the component that needs it', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — variant css',
			[
				[
					'wpds/service-card',
					{ title: 'Elevated', variant: 'elevated' },
				],
				[
					'wpds/service-card',
					{ title: 'Default', variant: 'default' },
				],
			]
		);

		await page.goto( link );

		const shadows = await page.evaluate( () =>
			[ ...document.querySelectorAll( '.wpds-service-card' ) ].map(
				( el ) => getComputedStyle( el ).boxShadow
			)
		);

		expect( shadows ).toHaveLength( 2 );
		expect( shadows[ 0 ] ).not.toBe( shadows[ 1 ] );
		expect( shadows[ 0 ] ).not.toBe( 'none' );
	} );

	test( 'the framework emits no !important', async ( { page } ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — cascade',
			[
				[
					'wpds/service-card',
					{ title: 'Cascade', variant: 'elevated' },
				],
			]
		);

		await page.goto( link );

		const offenders = await page.evaluate( () => {
			const found = [];
			for ( const sheet of document.styleSheets ) {
				// Only WPDS's own stylesheets are in scope. WordPress core and the theme
				// use !important extensively in their preset utility classes; that is
				// their choice to make, and holding them to our rule would make this
				// gate depend on which theme happens to be installed.
				const href = sheet.href || '';
				const id = ( sheet.ownerNode && sheet.ownerNode.id ) || '';
				const isWpds =
					href.includes( 'wpds-framework' ) ||
					id.startsWith( 'wpds-' );
				if ( ! isWpds ) {
					continue;
				}
				let rules;
				try {
					rules = sheet.cssRules;
				} catch ( e ) {
					continue; // Cross-origin sheet; not ours.
				}
				for ( const rule of rules ) {
					if (
						rule.cssText &&
						rule.cssText.includes( '!important' )
					) {
						found.push( rule.cssText.slice( 0, 120 ) );
					}
				}
			}
			return found;
		} );

		expect(
			offenders,
			'WPDS CSS must win on cascade order, never on !important'
		).toEqual( [] );
	} );

	test( 'the page renders without PHP notices', async ( { page } ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — clean output',
			[
				[ 'wpds/service-card', { title: 'Clean', icon: 'check' } ],
				[ 'wpds/button', { text: 'Clean', url: '#' } ],
			]
		);

		const html = await rawHtml( page, link );

		for ( const noise of [
			'Warning:',
			'Notice:',
			'Deprecated:',
			'Fatal error',
		] ) {
			expect( html, `output contains a PHP ${ noise }` ).not.toContain(
				noise
			);
		}
	} );
} );
