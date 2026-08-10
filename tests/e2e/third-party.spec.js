/**
 * Third-party extension validation.
 *
 * Everything here is asserted against components that live in a SEPARATE plugin
 * (`acme-components`), built with the generator and registered through public WPDS
 * API only. No WPDS core file was edited to make them work.
 *
 * The question these tests answer is the one that decides whether WPDS is a
 * framework or just a component library: can a developer who did not build it add a
 * component without touching it?
 *
 * Each test is labelled with the acceptance criterion it proves. If the Acme plugin
 * is not installed the whole file is skipped, so WPDS's own suite still runs
 * standalone.
 */
const { test, expect } = require( '@playwright/test' );
const {
	openEditor,
	publishPageWithBlocks,
	editorBlocks,
	setTokenOverrides,
	rawHtml,
	wpdsStyleHandles,
} = require( './helpers' );

const THIRD_PARTY = [ 'acme/stat', 'acme/callout' ];

/**
 * Every registered block name.
 *
 * @param {import('@playwright/test').Page} page Playwright page.
 * @return {Promise<string[]>} Block names.
 */
async function registeredBlocks( page ) {
	await openEditor( page );
	return page.evaluate( () =>
		window.wp.blocks.getBlockTypes().map( ( type ) => type.name )
	);
}

test.describe( 'Third-party components', () => {
	test.beforeEach( async ( { page } ) => {
		const names = await registeredBlocks( page );
		test.skip(
			! names.includes( 'acme/stat' ),
			'The acme-components plugin is not installed in this WordPress.'
		);
	} );

	/** Criterion 2 + 3: automatic discovery, and it appears in Gutenberg. */
	test( 'are discovered automatically and appear in the editor', async ( {
		page,
	} ) => {
		const names = await registeredBlocks( page );

		for ( const name of THIRD_PARTY ) {
			expect( names, `${ name } was not discovered` ).toContain( name );
		}
	} );

	/** Criterion 3: the plugin's own inserter category, not the framework's. */
	test( 'can use their own inserter category', async ( { page } ) => {
		await openEditor( page );

		const categories = await page.evaluate(
			( names ) =>
				names.map(
					( name ) => window.wp.blocks.getBlockType( name ).category
				),
			THIRD_PARTY
		);

		expect( new Set( categories ) ).toEqual( new Set( [ 'acme-blocks' ] ) );
	} );

	/** Criterion 9: the design lock applies to third-party components too. */
	test( 'have per-instance design controls locked, like any WPDS component', async ( {
		page,
	} ) => {
		await openEditor( page );

		const supports = await page.evaluate(
			( names ) =>
				Object.fromEntries(
					names.map( ( name ) => [
						name,
						window.wp.blocks.getBlockType( name ).supports || {},
					] )
				),
			THIRD_PARTY
		);

		for ( const name of THIRD_PARTY ) {
			expect(
				supports[ name ].color,
				`${ name } exposes colour`
			).toBeFalsy();
			expect(
				supports[ name ].typography,
				`${ name } exposes typography`
			).toBeFalsy();
			expect(
				supports[ name ].spacing,
				`${ name } exposes spacing`
			).toBeFalsy();
		}
	} );

	/** Criterion 10: rendering strategy follows the documented rule. */
	test( 'follow the static/dynamic decision rule', async ( { page } ) => {
		await openEditor( page );

		// Stat is fully determined by its saved attributes → static, so it saves markup.
		// Callout resolves an icon name from the live registry → dynamic, saves nothing.
		// Use the id the helper returns rather than parsing the permalink: a site with
		// pretty permalinks has no `page_id` in the URL at all, which is how this
		// passed locally and failed in CI.
		const { id } = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P strategy',
			[
				[ 'acme/stat', { value: '99%', label: 'Uptime' } ],
				[ 'acme/callout', { icon: 'zap', heading: 'Heads up' } ],
			]
		);

		const content = await page.evaluate( async ( postId ) => {
			const post = await window.wp.apiFetch( {
				path: `/wp/v2/pages/${ postId }?context=edit`,
			} );
			return post.content.raw;
		}, id );

		expect(
			content,
			'the static component should save its markup'
		).toContain( 'acme-stat__value' );
		expect(
			content,
			'the dynamic component should save attributes only'
		).not.toContain( 'acme-callout__body' );
	} );

	/** Criterion 6: semantic tokens, including the plugin's own. */
	test( 'consume semantic tokens, including tokens the plugin itself defines', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P tokens',
			[ [ 'acme/stat', { value: '99%', label: 'Uptime' } ] ]
		);

		await page.goto( link );

		const resolved = await page.evaluate( () => {
			const root = getComputedStyle( document.documentElement );
			const value = document.querySelector( '.acme-stat__value' );
			return {
				// Defined by the PLUGIN through the wpds/tokens filter, not by WPDS.
				ownToken: root
					.getPropertyValue( '--wpds-acme-stat-size' )
					.trim(),
				// A WPDS token the plugin consumes.
				frameworkToken: root
					.getPropertyValue( '--wpds-color-muted' )
					.trim(),
				fontSize: getComputedStyle( value ).fontSize,
			};
		} );

		expect(
			resolved.ownToken,
			'the plugin’s own token was never emitted'
		).not.toBe( '' );
		expect( resolved.frameworkToken ).not.toBe( '' );
		// text-3xl is 2.5rem = 40px at the default root size.
		expect( parseFloat( resolved.fontSize ) ).toBeGreaterThan( 24 );
	} );

	/** Criterion 7: variants work with no core change. */
	test( 'variants work without touching the framework', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P variants',
			[
				[
					'acme/stat',
					{ value: '1', label: 'Default', variant: 'default' },
				],
				[
					'acme/stat',
					{ value: '2', label: 'Primary', variant: 'primary' },
				],
				[
					'acme/stat',
					{ value: '3', label: 'Success', variant: 'success' },
				],
			]
		);

		await page.goto( link );

		const colours = await page.evaluate( () =>
			[ ...document.querySelectorAll( '.acme-stat__value' ) ].map(
				( el ) => getComputedStyle( el ).color
			)
		);

		expect( colours ).toHaveLength( 3 );
		expect(
			new Set( colours ).size,
			'the three variants should not look identical'
		).toBe( 3 );
	} );

	/** Criterion 8 + 11: composition through `uses`, and on-demand CSS. */
	test( 'compose a framework component through uses, and get its CSS', async ( {
		page,
	} ) => {
		// A page with a Callout and NO Button block. Button's stylesheet must arrive
		// because the manifest declares `"uses": ["wpds/button"]` — nothing in the
		// third-party plugin wires that.
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P composition',
			[
				[
					'acme/callout',
					{
						icon: 'zap',
						heading: 'Composed',
						text: 'This renders a WPDS button.',
						buttonText: 'Act now',
						buttonUrl: '#',
					},
				],
			]
		);

		const html = await rawHtml( page, link );
		const handles = wpdsStyleHandles( html );

		expect(
			handles,
			'Callout renders a .wpds-button but Button CSS did not load'
		).toContain( 'wpds-button-style' );
		expect(
			handles,
			'a Callout page should not drag in components it does not render'
		).not.toContain( 'wpds-service-card-style' );

		await page.goto( link );
		const cta = page.locator( '.acme-callout .wpds-button' ).first();
		const styles = await cta.evaluate( ( el ) => ( {
			display: getComputedStyle( el ).display,
			radius: getComputedStyle( el ).borderTopLeftRadius,
		} ) );

		expect(
			[ 'inline-flex', 'flex' ],
			'the composed button rendered unstyled'
		).toContain( styles.display );
		expect( parseFloat( styles.radius ) ).toBeGreaterThan( 0 );
	} );

	/** Criterion 11: a page loads third-party CSS only when it uses it. */
	test( 'their CSS loads only on pages that use them', async ( { page } ) => {
		const withStat = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P stat only',
			[ [ 'acme/stat', { value: '5', label: 'Five' } ] ]
		);
		const withoutAcme = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P none',
			[ [ 'wpds/button', { text: 'Just a button', url: '#' } ] ]
		);

		const statHtml = await rawHtml( page, withStat.link );
		const otherHtml = await rawHtml( page, withoutAcme.link );

		expect( statHtml ).toContain( 'acme-stat-style' );
		expect(
			statHtml,
			'the Stat page should not load Callout CSS'
		).not.toContain( 'acme-callout-style' );
		expect(
			otherHtml,
			'a page with no Acme component should load no Acme CSS'
		).not.toContain( 'acme-stat-style' );
	} );

	/** Criterion 13 + 14: token propagation, and what the post actually stores. */
	test( 'a token change restyles existing instances without re-saving the post', async ( {
		page,
	} ) => {
		const { id, link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P propagation',
			[
				[
					'acme/callout',
					{ icon: 'zap', heading: 'One', text: 'First' },
				],
				[
					'acme/callout',
					{ icon: 'zap', heading: 'Two', text: 'Second' },
				],
			]
		);

		const readPage = async () => {
			await page.goto( link, { waitUntil: 'load' } );
			return page.evaluate( () => {
				const nodes = [
					...document.querySelectorAll( '.acme-callout' ),
				];
				return {
					radii: nodes.map(
						( el ) => getComputedStyle( el ).borderTopLeftRadius
					),
					markup: nodes.map( ( el ) => el.outerHTML ),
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

		expect( before.radii ).toHaveLength( 2 );
		expect( parseFloat( before.radii[ 0 ] ) ).toBeGreaterThan( 0 );

		// One WPDS token, changed at the site level. The third-party component reads it
		// through its own stylesheet, so it must follow.
		await page.goto( '/wp-admin/' );
		await setTokenOverrides( page, { 'radius-card': '1px' } );

		const after = await readPage();
		const postAfter = await readPost();

		expect( after.radii ).toEqual( [ '1px', '1px' ] );
		expect(
			after.markup,
			'the rendered markup should be unchanged'
		).toEqual( before.markup );
		expect( postAfter.content ).toBe( postBefore.content );
		expect( postAfter.modified ).toBe( postBefore.modified );

		// Criterion 14: the post stores content and configuration, not design values.
		expect( postBefore.content ).not.toMatch( /#[0-9a-f]{3,8}\b/i );
		expect( postBefore.content ).not.toMatch( /\d+(px|rem|em)\b/i );
		expect( postBefore.content ).toContain( 'acme/callout' );

		await page.goto( '/wp-admin/' );
		await setTokenOverrides( page, {} );
	} );

	/** Criterion 3 + 12: they survive a save/reload cycle in a clean install. */
	test( 'survive a save and reload without validation errors', async ( {
		page,
	} ) => {
		const attributes = {
			value: '42%',
			label: 'Persisted',
			variant: 'primary',
			align: 'start',
		};

		const { id } = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P persistence',
			[
				[ 'acme/stat', attributes ],
				[
					'acme/callout',
					{ icon: 'shield', heading: 'Kept', variant: 'warning' },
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

		const blocks = await editorBlocks( page );
		const stat = blocks.find( ( b ) => b.name === 'acme/stat' );

		expect(
			blocks.filter( ( b ) => ! b.isValid ).map( ( b ) => b.name )
		).toEqual( [] );
		for ( const [ key, value ] of Object.entries( attributes ) ) {
			expect(
				stat.attributes[ key ],
				`attribute "${ key }" did not survive`
			).toBe( value );
		}
	} );

	/** The dynamic third-party renderer escapes, like any other. */
	test( 'escape hostile content in their dynamic renderer', async ( {
		page,
	} ) => {
		const hostile = '"><script>alert(1)</script>';

		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P escaping',
			[
				[
					'acme/callout',
					{
						icon: hostile,
						heading: hostile,
						text: hostile,
						buttonText: hostile,
					},
				],
			]
		);

		const html = await rawHtml( page, link );

		expect( html ).not.toContain( '<script>alert(1)</script>' );
		expect( html ).toContain( '&lt;script&gt;' );
	} );

	/** The framework's icon registry is available to third parties. */
	test( 'can use the framework icon registry, in the editor and on the front end', async ( {
		page,
	} ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P icons',
			[ [ 'acme/callout', { icon: 'zap', heading: 'Icon' } ] ]
		);

		await page.goto( link );
		await expect( page.locator( '.acme-callout__icon svg' ) ).toHaveCount(
			1
		);

		// And the editor gets the same registry, with no registration of its own.
		await openEditor( page );
		const names = await page.evaluate( () =>
			Object.keys( window.wpdsIcons || {} )
		);
		expect( names ).toContain( 'zap' );
	} );

	/** The framework reports no problems with a third-party plugin installed. */
	test( 'produce no framework diagnostics', async ( { page } ) => {
		const { link } = await publishPageWithBlocks(
			page,
			'WPDS E2E — 3P clean',
			[
				[ 'acme/stat', { value: '1', label: 'One' } ],
				[ 'acme/callout', { icon: 'zap', heading: 'Two' } ],
			]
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
				`rendering third-party components produced a PHP ${ noise }`
			).not.toContain( noise );
		}
	} );
} );
