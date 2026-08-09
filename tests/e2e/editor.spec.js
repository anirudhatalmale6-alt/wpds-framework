/**
 * The Gutenberg surface: registration, insertion, the inspector, and attribute
 * persistence across a save/reload cycle.
 */
const { test, expect } = require( '@playwright/test' );
const {
	openEditor,
	publishPageWithBlocks,
	editorBlocks,
	editorCanvas,
} = require( './helpers' );

const COMPONENTS = [ 'wpds/button', 'wpds/card', 'wpds/service-card' ];

test.describe( 'Block editor', () => {
	test( 'every component is registered', async ( { page } ) => {
		await openEditor( page );

		const registered = await page.evaluate( () =>
			window.wp.blocks.getBlockTypes().map( ( type ) => type.name )
		);

		for ( const name of COMPONENTS ) {
			expect( registered, `${ name } is not registered` ).toContain(
				name
			);
		}
	} );

	test( 'components appear under one inserter category', async ( {
		page,
	} ) => {
		await openEditor( page );

		const categories = await page.evaluate(
			( names ) =>
				names.map(
					( name ) => window.wp.blocks.getBlockType( name ).category
				),
			COMPONENTS
		);

		expect( new Set( categories ).size ).toBe( 1 );
		expect( categories[ 0 ] ).toBe( 'wpds-cards' );
	} );

	test( 'design is NOT editable per instance', async ( { page } ) => {
		await openEditor( page );

		// The framework's central promise depends on this: if an author can set a
		// colour on one instance, a token change can no longer restyle that instance.
		const supports = await page.evaluate(
			( names ) =>
				Object.fromEntries(
					names.map( ( name ) => [
						name,
						window.wp.blocks.getBlockType( name ).supports || {},
					] )
				),
			COMPONENTS
		);

		for ( const name of COMPONENTS ) {
			expect(
				supports[ name ].color,
				`${ name } exposes colour controls`
			).toBeFalsy();
			expect(
				supports[ name ].typography,
				`${ name } exposes typography controls`
			).toBeFalsy();
			expect(
				supports[ name ].spacing,
				`${ name } exposes spacing controls`
			).toBeFalsy();
		}
	} );

	test( 'the inspector offers Content and Structure only', async ( {
		page,
	} ) => {
		await publishPageWithBlocks( page, 'WPDS E2E — inspector', [
			[ 'wpds/service-card', { title: 'Inspector', icon: 'code' } ],
		] );

		await page.evaluate( () => {
			const blocks = window.wp.data
				.select( 'core/block-editor' )
				.getBlocks();
			window.wp.data
				.dispatch( 'core/block-editor' )
				.selectBlock( blocks[ 0 ].clientId );
		} );

		const panels = await page
			.locator(
				'.block-editor-block-inspector .components-panel__body-title button'
			)
			.allInnerTexts();
		const titles = panels.map( ( t ) => t.trim() ).filter( Boolean );

		expect( titles ).toContain( 'Content' );
		expect( titles ).toContain( 'Structure' );
		for ( const forbidden of [
			'Color',
			'Typography',
			'Dimensions',
			'Border',
		] ) {
			expect(
				titles,
				`an inspector panel offers ${ forbidden }`
			).not.toContain( forbidden );
		}
	} );

	test( 'content and structure persist across a save and reload', async ( {
		page,
	} ) => {
		const attributes = {
			title: 'Persisted Title',
			description: 'Persisted description.',
			icon: 'rocket',
			buttonText: 'Persisted CTA',
			buttonUrl: 'https://example.test/persisted',
			variant: 'elevated',
			alignment: 'center',
			layout: 'horizontal',
		};

		const { id } = await publishPageWithBlocks(
			page,
			'WPDS E2E — persistence',
			[ [ 'wpds/service-card', attributes ] ]
		);

		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		await page.waitForFunction( () => {
			const blocks = window.wp?.data
				?.select( 'core/block-editor' )
				?.getBlocks();
			return blocks && blocks.length > 0;
		} );

		const blocks = await editorBlocks( page );
		const card = blocks.find( ( b ) => b.name === 'wpds/service-card' );

		expect( card ).toBeTruthy();
		for ( const [ key, value ] of Object.entries( attributes ) ) {
			expect(
				card.attributes[ key ],
				`attribute "${ key }" did not survive the round trip`
			).toBe( value );
		}
	} );

	test( 'saved blocks re-parse without validation errors', async ( {
		page,
	} ) => {
		const { id } = await publishPageWithBlocks(
			page,
			'WPDS E2E — validity',
			[
				[
					'wpds/button',
					{ text: 'Valid', url: '#', variant: 'outline', size: 'lg' },
				],
				[
					'wpds/service-card',
					{ title: 'Valid card', icon: 'shield' },
				],
			]
		);

		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		await page.waitForFunction( () => {
			const blocks = window.wp?.data
				?.select( 'core/block-editor' )
				?.getBlocks();
			return blocks && blocks.length > 0;
		} );

		for ( const block of await editorBlocks( page ) ) {
			expect(
				block.isValid,
				`${ block.name } failed block validation`
			).toBe( true );
		}
	} );

	test( 'the editor canvas renders the resolved icon, not its name', async ( {
		page,
	} ) => {
		await publishPageWithBlocks( page, 'WPDS E2E — icon', [
			[ 'wpds/service-card', { title: 'Icon test', icon: 'palette' } ],
		] );

		const canvas = await editorCanvas( page );
		const icon = canvas.locator( '.wpds-service-card__icon' ).first();

		await expect( icon.locator( 'svg' ) ).toBeVisible();
		// The defect this guards against: the canvas printing the icon NAME as text
		// while the front end rendered the SVG.
		await expect( icon ).not.toContainText( 'palette' );
	} );

	test( 'the editor and the server share one icon registry', async ( {
		page,
	} ) => {
		await openEditor( page );

		const iconNames = await page.evaluate( () =>
			Object.keys( window.wpdsIcons || {} )
		);

		expect( iconNames.length ).toBeGreaterThan( 0 );
		expect( iconNames ).toContain( 'code' );
		expect( iconNames ).toContain( 'rocket' );
	} );

	test( 'saved markup carries no design values', async ( { page } ) => {
		const { id } = await publishPageWithBlocks(
			page,
			'WPDS E2E — saved content',
			[
				[
					'wpds/button',
					{ text: 'Save me', url: '#', variant: 'primary' },
				],
				[ 'wpds/service-card', { title: 'Save me too', icon: 'star' } ],
			]
		);

		const content = await page.evaluate( async ( postId ) => {
			const post = await window.wp.apiFetch( {
				path: `/wp/v2/pages/${ postId }?context=edit`,
			} );
			return post.content.raw;
		}, id );

		// This is what makes a token change able to restyle old posts: the post stores
		// data and class names, never resolved design values.
		expect( content ).not.toMatch( /#[0-9a-f]{3,8}\b/i );
		expect( content ).not.toMatch( /\d+(px|rem|em)\b/i );
		expect( content ).not.toContain( 'box-shadow' );
		expect( content ).not.toContain( 'font-family' );
		expect( content ).toContain( 'wpds/service-card' );
	} );
} );
