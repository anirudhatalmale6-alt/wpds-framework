/**
 * Front-end page-weight benchmark.
 *
 * Publishes a set of pages against a real WordPress and records what a visitor
 * actually downloads: CSS bytes, JS bytes and request count, split into what WPDS
 * contributes and what WordPress plus the theme contribute.
 *
 * The split matters. "The page is 210 KB" is not actionable; "WPDS contributes
 * 6 KB of it" is. Optimising the wrong number is the usual failure mode here.
 *
 * Run:  WP_BASE_URL=... WP_USER=... WP_PASSWORD=... node bin/benchmark-page.js
 */
const { chromium } = require( '@playwright/test' );

const baseURL = process.env.WP_BASE_URL || 'http://localhost:8888';
const user = process.env.WP_USER || 'admin';
const password = process.env.WP_PASSWORD || 'password';

const SCENARIOS = [
	{ name: 'Empty page (WordPress + theme only)', blocks: () => [] },
	{
		name: '1 Service Card',
		blocks: () => card( 1 ),
	},
	{
		name: '3 Service Cards',
		blocks: () => card( 3 ),
	},
	{
		name: '10 Service Cards',
		blocks: () => card( 10 ),
	},
	{
		name: '50 Service Cards',
		blocks: () => card( 50 ),
	},
	{
		name: '1 Button only',
		blocks: () => [ [ 'wpds/button', { text: 'Only me', url: '#' } ] ],
	},
	{
		name: 'All three original components',
		blocks: () => [
			[ 'wpds/button', { text: 'Button', url: '#' } ],
			[ 'wpds/card', {} ],
			...card( 1 ),
		],
	},
	{
		// The number that matters as the library grows: a realistic page uses a few
		// components out of many, and must not pay for the ones it does not use.
		name: 'Realistic page (Hero + 3 Service Cards + CTA)',
		blocks: () => [
			[
				'wpds/hero',
				{
					heading: 'A realistic page',
					subheading: 'Composed from the library.',
					buttonText: 'Get started',
					buttonUrl: '#',
				},
			],
			...card( 3 ),
			[
				'wpds/cta',
				{ heading: 'Ready?', buttonText: 'Start', buttonUrl: '#' },
			],
		],
	},
	{
		name: 'Every component in the library',
		blocks: () => [
			[ 'wpds/hero', { heading: 'All' } ],
			[ 'wpds/container', {} ],
			[ 'wpds/heading', { text: 'Heading' } ],
			[ 'wpds/text', { text: 'Text' } ],
			[ 'wpds/icon', { name: 'star' } ],
			[ 'wpds/badge', { text: 'Badge' } ],
			[ 'wpds/button', { text: 'Button', url: '#' } ],
			[ 'wpds/card', {} ],
			...card( 1 ),
			[ 'wpds/cta', { heading: 'CTA' } ],
			[
				'wpds/feature-list',
				{ items: [ { icon: 'check', text: 'One' } ] },
			],
			[ 'wpds/pricing-card', { planName: 'Pro', price: '$29' } ],
			[ 'wpds/testimonial', { quote: 'Quote', author: 'Author' } ],
			[ 'wpds/faq', { items: [ { question: 'Q', answer: 'A' } ] } ],
		],
	},
];

/**
 * N Service Card block specs.
 *
 * @param {number} n How many.
 * @return {Array} Block specs.
 */
function card( n ) {
	return Array.from( { length: n }, ( _, i ) => [
		'wpds/service-card',
		{
			title: `Service ${ i + 1 }`,
			description: 'A description of the service offered.',
			icon: [ 'code', 'rocket', 'shield', 'star' ][ i % 4 ],
			buttonText: 'Learn More',
			buttonUrl: '#',
			variant: i % 2 ? 'elevated' : 'default',
		},
	] );
}

( async () => {
	const browser = await chromium.launch();
	const context = await browser.newContext( { baseURL } );
	const page = await context.newPage();

	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', password );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );

	const rows = [];

	for ( const scenario of SCENARIOS ) {
		await page.goto( '/wp-admin/post-new.php?post_type=page' );
		await page.waitForFunction(
			() => window.wp?.data?.select( 'core/block-editor' ),
			null,
			{ timeout: 30000 }
		);

		const link = await page.evaluate(
			async ( { title, blocks } ) => {
				const { dispatch, select } = window.wp.data;
				dispatch( 'core/editor' ).editPost( {
					title,
					status: 'publish',
				} );
				dispatch( 'core/block-editor' ).resetBlocks(
					blocks.map( ( [ name, attributes ] ) =>
						window.wp.blocks.createBlock( name, attributes )
					)
				);
				await dispatch( 'core/editor' ).savePost();
				return select( 'core/editor' ).getCurrentPost().link;
			},
			{
				title: `WPDS BENCH — ${ scenario.name }`,
				blocks: scenario.blocks(),
			}
		);

		// Measure as a logged-out visitor: the admin bar is not part of the story.
		const visitor = await browser.newContext();
		const visitorPage = await visitor.newPage();

		const resources = [];
		visitorPage.on( 'response', async ( response ) => {
			try {
				const body = await response.body();
				resources.push( {
					url: response.url(),
					type: response.request().resourceType(),
					bytes: body.length,
				} );
			} catch ( e ) {
				// Redirects and aborted requests have no body; not our concern here.
			}
		} );

		const start = Date.now();
		await visitorPage.goto( link, { waitUntil: 'networkidle' } );
		const wallMs = Date.now() - start;

		// WordPress inlines stylesheets under `styles_inline_size_limit` into the
		// document instead of linking them, so counting only <link> responses would
		// under-report WPDS by exactly the amount it inlines. Count both.
		const inlined = await visitorPage.evaluate( () => {
			const styles = [
				...document.querySelectorAll( 'style[id^="wpds-"]' ),
			];
			return {
				bytes: styles.reduce(
					( total, el ) =>
						total + new Blob( [ el.textContent ] ).size,
					0
				),
				handles: styles.map( ( el ) =>
					el.id.replace( /-(inline-)?css$/, '' )
				),
			};
		} );

		const linkedHandles = await visitorPage.evaluate( () =>
			[ ...document.querySelectorAll( 'link[id^="wpds-"]' ) ].map(
				( el ) => el.id.replace( /-css$/, '' )
			)
		);

		const timing = await visitorPage.evaluate( () => {
			const nav = performance.getEntriesByType( 'navigation' )[ 0 ];
			return nav
				? Math.round( nav.responseStart - nav.requestStart )
				: null;
		} );

		const isWpds = ( r ) => r.url.includes( 'wpds-framework' );
		const sum = ( list ) =>
			list.reduce( ( total, r ) => total + r.bytes, 0 );

		const css = resources.filter( ( r ) => r.type === 'stylesheet' );
		const js = resources.filter( ( r ) => r.type === 'script' );

		rows.push( {
			scenario: scenario.name,
			requests: resources.length,
			htmlKB: (
				sum( resources.filter( ( r ) => r.type === 'document' ) ) / 1024
			).toFixed( 1 ),
			// NOTE: the active theme inlines its own global styles into the document,
			// so they land in htmlKB rather than in a stylesheet request. cssLinkedKB
			// is therefore NOT the page's total CSS weight — it is what is fetched
			// separately. wpdsCssKB is the number this framework is answerable for.
			cssLinkedKB: ( sum( css ) / 1024 ).toFixed( 1 ),
			wpdsCssKB: (
				( sum( css.filter( isWpds ) ) + inlined.bytes ) /
				1024
			).toFixed( 1 ),
			jsLinkedKB: ( sum( js ) / 1024 ).toFixed( 1 ),
			wpdsJsKB: ( sum( js.filter( isWpds ) ) / 1024 ).toFixed( 1 ),
			wpdsHandles: [
				...new Set( [ ...linkedHandles, ...inlined.handles ] ),
			]
				.sort()
				.join( ' ' ),
			serverMs: timing,
			wallMs,
		} );

		await visitor.close();
	}

	// eslint-disable-next-line no-console
	console.log( '\nWPDS front-end baseline — ' + baseURL + '\n' );
	// eslint-disable-next-line no-console
	console.table( rows );

	await browser.close();
} )();
