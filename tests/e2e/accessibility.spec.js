/**
 * Accessibility of the rendered output.
 *
 * axe-core catches the mechanical violations; the assertions after it cover the two
 * things a design system is specifically responsible for and axe cannot infer:
 * that decorative icons are hidden from assistive technology, and that a visible
 * focus indicator survives the token layer.
 */
const { test, expect } = require( '@playwright/test' );
const AxeBuilder = require( '@axe-core/playwright' ).default;
const { publishPageWithBlocks } = require( './helpers' );

test.describe( 'Accessibility', () => {
	test( 'a page of components has no axe violations', async ( { page } ) => {
		const { link } = await publishPageWithBlocks( page, 'WPDS E2E — a11y', [
			[
				'wpds/service-card',
				{
					title: 'Accessible Card',
					description: 'A description of the service.',
					icon: 'shield',
					buttonText: 'Read more about the accessible card',
					buttonUrl: 'https://example.test/a11y',
				},
			],
			[
				'wpds/button',
				{
					text: 'A labelled button',
					url: 'https://example.test/button',
				},
			],
		] );

		await page.goto( link );

		const results = await new AxeBuilder( { page } )
			.withTags( [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa' ] )
			// Scope to our components: theme-level issues are not this framework's to fix,
			// and including them would make the gate depend on which theme is installed.
			.include( '.wpds-service-card' )
			.include( '.wpds-button' )
			.analyze();

		expect(
			results.violations.map( ( v ) => `${ v.id }: ${ v.help }` ),
			'axe found accessibility violations in WPDS components'
		).toEqual( [] );
	} );

	test( 'decorative icons are hidden from assistive technology', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — a11y icons',
			[ [ 'wpds/service-card', { title: 'Icon a11y', icon: 'rocket' } ] ]
		);

		await page.goto( link );

		const icon = page.locator( '.wpds-service-card__icon' ).first();
		await expect( icon ).toHaveAttribute( 'aria-hidden', 'true' );
		// The icon must not contribute a name; the heading carries the meaning.
		await expect( icon ).toHaveText( '' );
	} );

	test( 'the component exposes a heading, not styled text', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — a11y heading',
			[
				[
					'wpds/service-card',
					{ title: 'A Real Heading', description: 'Body copy.' },
				],
			]
		);

		await page.goto( link );

		await expect(
			page.getByRole( 'heading', { name: 'A Real Heading' } )
		).toBeVisible();
	} );

	test( 'a focus indicator survives the token layer', async ( { page } ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — a11y focus',
			[
				[
					'wpds/button',
					{ text: 'Focus me', url: 'https://example.test/focus' },
				],
			]
		);

		await page.goto( link );

		const button = page.locator( 'a.wpds-button' ).first();
		await button.focus();

		const outline = await button.evaluate( ( el ) => {
			const computed = getComputedStyle( el );
			return {
				width: parseFloat( computed.outlineWidth ),
				style: computed.outlineStyle,
			};
		} );

		expect( outline.style ).not.toBe( 'none' );
		expect( outline.width ).toBeGreaterThan( 0 );
	} );

	test( 'motion is suppressed when the visitor asks for it', async ( {
		page,
		browser,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — reduced motion',
			[ [ 'wpds/service-card', { title: 'Reduced motion' } ] ]
		);

		const context = await browser.newContext( { reducedMotion: 'reduce' } );
		const reduced = await context.newPage();
		await reduced.goto( link );

		const transition = await reduced
			.locator( '.wpds-service-card' )
			.first()
			.evaluate( ( el ) => getComputedStyle( el ).transitionDuration );

		expect( [ '0s', '0s, 0s' ] ).toContain( transition );
		await context.close();
	} );
} );
