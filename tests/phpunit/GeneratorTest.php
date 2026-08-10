<?php
/**
 * The component generator.
 *
 * Once the generator is the documented way to create a component it stops being a
 * convenience script and becomes part of the developer-facing API: if it emits
 * something that does not satisfy the contract, every component built with it
 * inherits the problem, and the person who hits it has no reason to suspect the
 * tool.
 *
 * So it is tested the same way a public method would be — including the property
 * that matters most, which is that its output passes the contract checks with no
 * edits at all.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use WPDS\Component_API;
use WPDS\Diagnostics;
use WPDS\Registry;
use WPDS\Variant_System;

/**
 * Test case.
 *
 * @coversNothing The generator is a CLI script, exercised end to end below.
 */
class GeneratorTest extends TestCase {

	/**
	 * Temporary output root for generated components.
	 *
	 * @var string
	 */
	protected $workspace = '';

	/**
	 * Create a scratch directory inside the repository.
	 *
	 * The generator resolves `--dir` relative to the plugin root, so the scratch
	 * space has to live there too.
	 *
	 * @before
	 * @return void
	 */
	protected function make_workspace() {
		$this->workspace = WPDS_DIR . 'build/generator-test-' . getmypid();
		if ( ! is_dir( $this->workspace ) ) {
			mkdir( $this->workspace, 0755, true );
		}
	}

	/**
	 * Remove it again.
	 *
	 * @after
	 * @return void
	 */
	protected function clean_workspace() {
		$this->remove_tree( $this->workspace );
	}

	/**
	 * Recursively delete a directory.
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	protected function remove_tree( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( array_diff( scandir( $dir ), array( '.', '..' ) ) as $entry ) {
			$path = "$dir/$entry";
			if ( is_dir( $path ) ) {
				$this->remove_tree( $path );
			} else {
				unlink( $path );
			}
		}
		rmdir( $dir );
	}

	/**
	 * Run the generator.
	 *
	 * @param string $name  Component name.
	 * @param array  $flags Extra CLI flags.
	 * @return array{status:int,output:string,dir:string}
	 */
	protected function generate( $name, array $flags = array() ) {
		$relative = str_replace( WPDS_DIR, '', $this->workspace );

		$command = sprintf(
			'php %s %s --dir=%s %s 2>&1',
			escapeshellarg( WPDS_DIR . 'bin/new-component.php' ),
			escapeshellarg( $name ),
			escapeshellarg( $relative ),
			implode( ' ', array_map( 'escapeshellarg', $flags ) )
		);

		$output = array();
		$status = 0;
		exec( $command, $output, $status );

		$slug = substr( $name, strpos( $name, '/' ) + 1 );

		return array(
			'status' => $status,
			'output' => implode( "\n", $output ),
			'dir'    => $this->workspace . '/' . $slug,
		);
	}

	/**
	 * The file names in a generated component directory.
	 *
	 * @param string $dir Directory.
	 * @return string[]
	 */
	protected function files_in( $dir ) {
		$files = array_values( array_diff( (array) scandir( $dir ), array( '.', '..' ) ) );
		sort( $files );
		return $files;
	}

	/* ------------------------------------------------------- file sets --- */

	/**
	 * A static component gets save.js and no render.php.
	 *
	 * The generator must not emit files a component's rendering strategy does not
	 * use: a stray render.php beside a save.js is dead code that will eventually be
	 * edited by someone wondering why their change does nothing.
	 *
	 * @return void
	 */
	public function test_static_component_gets_exactly_the_static_file_set() {
		$result = $this->generate( 'acme/static-thing' );

		$this->assertSame( 0, $result['status'], $result['output'] );
		$this->assertSame(
			array( 'block.json', 'component.css', 'component.json', 'edit.js', 'save.js', 'variants.json' ),
			$this->files_in( $result['dir'] )
		);
	}

	/**
	 * A dynamic component gets render.php and no save.js.
	 *
	 * @return void
	 */
	public function test_dynamic_component_gets_exactly_the_dynamic_file_set() {
		$result = $this->generate( 'acme/dynamic-thing', array( '--dynamic' ) );

		$this->assertSame( 0, $result['status'], $result['output'] );
		$this->assertSame(
			array( 'block.json', 'component.css', 'component.json', 'edit.js', 'render.php', 'variants.json' ),
			$this->files_in( $result['dir'] )
		);
	}

	/**
	 * Both strategies produce the SAME contract — only the renderer differs.
	 *
	 * @return void
	 */
	public function test_both_strategies_produce_the_same_contract() {
		$static  = $this->generate( 'acme/same-static' );
		$dynamic = $this->generate( 'acme/same-dynamic', array( '--dynamic' ) );

		$api = new Component_API();
		$one = $api->load_manifest( $static['dir'] );
		$two = $api->load_manifest( $dynamic['dir'] );

		$this->assertIsArray( $one, $this->diagnostics() );
		$this->assertIsArray( $two, $this->diagnostics() );

		// Same manifest shape, same compiled attributes; only `render` differs.
		$this->assertSame( array_keys( $one['content'] ), array_keys( $two['content'] ) );
		$this->assertSame( array_keys( $one['structure'] ), array_keys( $two['structure'] ) );
		$this->assertSame(
			array_keys( $api->compile_attributes( $one ) ),
			array_keys( $api->compile_attributes( $two ) )
		);
		$this->assertSame( 'static', $one['render'] );
		$this->assertSame( 'dynamic', $two['render'] );
	}

	/* ---------------------------------------------------- the contract --- */

	/**
	 * Generated output satisfies the contract with NO edits.
	 *
	 * This is the property the whole tool rests on. If it fails, every component
	 * created with the generator starts life broken.
	 *
	 * @dataProvider strategies
	 *
	 * @param string[] $flags Generator flags.
	 * @return void
	 */
	public function test_generated_component_satisfies_the_contract_unmodified( array $flags ) {
		$result = $this->generate( 'acme/contract-check', $flags );
		$this->assertSame( 0, $result['status'], $result['output'] );

		$api      = new Component_API();
		$manifest = $api->load_manifest( $result['dir'] );

		$this->assertIsArray( $manifest, 'Generated manifest did not validate: ' . $this->diagnostics() );
		$this->assertSame( array(), $api->validate_manifest( $manifest, $result['dir'] ) );

		// Variants agree with the manifest.
		$variants = new Variant_System();
		$this->assertSame( array(), $variants->validate( $result['dir'], $manifest ) );

		// block.json attributes match what the manifest compiles to.
		$block    = json_decode( file_get_contents( "{$result['dir']}/block.json" ), true );
		$compiled = $api->compile_attributes( $manifest );
		foreach ( $compiled as $key => $spec ) {
			$this->assertArrayHasKey( $key, $block['attributes'], "block.json is missing \"$key\"." );
			$this->assertSame( $spec['default'], $block['attributes'][ $key ]['default'] );
		}
		$this->assertSame( array_keys( $compiled ), array_keys( $block['attributes'] ) );

		// The design lock is set where WordPress reads it.
		foreach ( array( 'color', 'typography', 'spacing' ) as $locked ) {
			$this->assertFalse( $block['supports'][ $locked ], "Generated block.json leaves $locked open." );
		}

		// The stylesheet is wired for on-demand loading.
		$this->assertSame( 'file:./component.css', $block['style'] );
	}

	/**
	 * Both rendering strategies.
	 *
	 * @return array<string,array{0:string[]}>
	 */
	public function strategies() {
		return array(
			'static'  => array( array() ),
			'dynamic' => array( array( '--dynamic' ) ),
		);
	}

	/**
	 * Generated CSS references semantic tokens only.
	 *
	 * @dataProvider strategies
	 *
	 * @param string[] $flags Generator flags.
	 * @return void
	 */
	public function test_generated_css_uses_semantic_tokens_only( array $flags ) {
		$result = $this->generate( 'acme/css-check', $flags );

		$css  = file_get_contents( "{$result['dir']}/component.css" );
		$data = ( new \WPDS\Token_Engine() )->tokens();

		// The generated docblock talks ABOUT !important; strip comments before
		// checking for it, exactly as the conformance suite does.
		$css = preg_replace( '#/\*.*?\*/#s', '', $css );

		$primitive = array();
		foreach ( $data['primitives'] as $group => $entries ) {
			foreach ( array_keys( (array) $entries ) as $key ) {
				$primitive[] = "$group-$key";
			}
		}

		preg_match_all( '/--wpds-[a-z0-9-]+/', $css, $matches );
		$this->assertNotEmpty( $matches[0], 'The generated stylesheet should demonstrate token usage.' );

		foreach ( array_unique( $matches[0] ) as $token ) {
			$bare = substr( $token, strlen( '--wpds-' ) );
			$this->assertNotContains( $bare, $primitive, "Generated CSS reads the primitive $token." );
			$this->assertArrayHasKey( $bare, $data['semantic'], "Generated CSS uses undefined token $token." );
		}

		$this->assertStringNotContainsString( '!important', $css );
	}

	/**
	 * A generated component registers cleanly.
	 *
	 * @dataProvider strategies
	 *
	 * @param string[] $flags Generator flags.
	 * @return void
	 */
	public function test_generated_component_registers( array $flags ) {
		$result = $this->generate( 'acme/registers', $flags );

		$registry = new Registry( new Component_API(), new Variant_System() );
		$registry->register_component( $result['dir'] );
		$registry->boot();

		$this->assertArrayHasKey( 'acme/registers', $registry->components(), $this->diagnostics() );
		$this->assertSame( array(), Diagnostics::errors() );
	}

	/* -------------------------------------------------------- options --- */

	/**
	 * `--uses` is written into the manifest and becomes a real dependency.
	 *
	 * @return void
	 */
	public function test_uses_flag_declares_composition() {
		$result = $this->generate( 'acme/composed', array( '--uses=wpds/button,wpds/icon' ) );

		$manifest = ( new Component_API() )->load_manifest( $result['dir'] );

		$this->assertSame( array( 'wpds/button', 'wpds/icon' ), $manifest['uses'] );
	}

	/**
	 * `--title` is honoured, and defaults to the slug in title case.
	 *
	 * @return void
	 */
	public function test_title_is_derived_or_given() {
		$derived = $this->generate( 'acme/pricing-table' );
		$given   = $this->generate( 'acme/custom-title', array( '--title=A Custom Title' ) );

		$api = new Component_API();

		$this->assertSame( 'Pricing Table', $api->load_manifest( $derived['dir'] )['title'] );
		$this->assertSame( 'A Custom Title', $api->load_manifest( $given['dir'] )['title'] );
	}

	/**
	 * The generated component declares the framework version it was built against.
	 *
	 * @return void
	 */
	public function test_generated_component_declares_its_framework_requirement() {
		$result   = $this->generate( 'acme/requires' );
		$manifest = ( new Component_API() )->load_manifest( $result['dir'] );

		$this->assertSame( '>=' . WPDS_VERSION, $manifest['requires']['wpds'] );
	}

	/* --------------------------------------------------------- errors --- */

	/**
	 * An invalid component name is refused before anything is written.
	 *
	 * @return void
	 */
	public function test_invalid_name_is_refused() {
		$result = $this->generate( 'NotAValidName' );

		$this->assertSame( 1, $result['status'] );
		$this->assertStringContainsString( 'Invalid name', $result['output'] );
		$this->assertDirectoryDoesNotExist( $this->workspace . '/NotAValidName' );
	}

	/**
	 * Generating over an existing component is refused rather than overwriting it.
	 *
	 * @return void
	 */
	public function test_existing_directory_is_refused() {
		$first = $this->generate( 'acme/twice' );
		$this->assertSame( 0, $first['status'] );

		file_put_contents( "{$first['dir']}/component.css", '/* edited by hand */' );

		$second = $this->generate( 'acme/twice' );

		$this->assertSame( 1, $second['status'] );
		$this->assertStringContainsString( 'already exists', $second['output'] );
		$this->assertStringContainsString(
			'edited by hand',
			file_get_contents( "{$first['dir']}/component.css" ),
			'The generator overwrote work it should have refused to touch.'
		);
	}

	/**
	 * With no name at all, it prints usage and fails.
	 *
	 * @return void
	 */
	public function test_missing_name_prints_usage() {
		$output = array();
		$status = 0;
		exec( sprintf( 'php %s 2>&1', escapeshellarg( WPDS_DIR . 'bin/new-component.php' ) ), $output, $status );

		$this->assertSame( 1, $status );
		$this->assertStringContainsString( 'Usage:', implode( "\n", $output ) );
	}

	/**
	 * The generator tells the developer what to do next.
	 *
	 * A scaffold that leaves someone guessing is a scaffold that gets used once.
	 *
	 * @return void
	 */
	public function test_output_explains_the_next_steps() {
		$result = $this->generate( 'acme/guidance' );

		$this->assertStringContainsString( 'component.json', $result['output'] );
		$this->assertStringContainsString( 'design.tokens', $result['output'] );
		$this->assertStringContainsString( 'No registration step', $result['output'] );
	}
}
