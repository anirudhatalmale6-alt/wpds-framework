<?php
/**
 * Public API surface.
 *
 * These tests exist to make a promise expensive to break. Everything asserted here
 * is documented in docs/PUBLIC-API.md as stable under SemVer, so a change that
 * removes or renames any of it fails CI and forces a deliberate decision — which is
 * exactly what a third-party developer building against WPDS needs.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use WPDS\Extension_API;
use WPDS\Framework;

/**
 * Test case.
 *
 * @covers \WPDS\Framework
 * @covers \WPDS\Extension_API
 */
class PublicApiTest extends TestCase {

	/**
	 * The eight core subsystems the architecture names are all reachable from the
	 * facade, and reachable by the documented names.
	 *
	 * @return void
	 */
	public function test_core_subsystems_are_reachable_from_the_facade() {
		$wpds = Framework::instance();

		$this->assertInstanceOf( \WPDS\Token_Engine::class, $wpds->tokens() );
		$this->assertInstanceOf( \WPDS\Registry::class, $wpds->registry() );
		$this->assertInstanceOf( \WPDS\Component_API::class, $wpds->api() );
		$this->assertInstanceOf( \WPDS\Variant_System::class, $wpds->variants() );
		$this->assertInstanceOf( \WPDS\Dependency_Resolver::class, $wpds->registry()->resolver() );
		$this->assertIsArray( $wpds->components() );
		$this->assertIsArray( $wpds->diagnostics() );
		$this->assertSame( WPDS_VERSION, $wpds->version() );
	}

	/**
	 * The facade is a singleton, so a plugin and a theme addressing "the framework"
	 * address the same object.
	 *
	 * @return void
	 */
	public function test_facade_is_a_singleton() {
		$this->assertSame( Framework::instance(), Framework::instance() );
	}

	/**
	 * The declared public methods are all present with the documented signatures.
	 *
	 * @dataProvider public_methods
	 *
	 * @param string $class  Class name.
	 * @param string $method Method name.
	 * @param int    $required Required parameter count.
	 * @return void
	 */
	public function test_public_method_exists( $class, $method, $required ) {
		$this->assertTrue( method_exists( $class, $method ), "$class::$method() is public API and must exist." );

		$reflection = new \ReflectionMethod( $class, $method );
		$this->assertTrue( $reflection->isPublic(), "$class::$method() must be public." );
		$this->assertSame(
			$required,
			$reflection->getNumberOfRequiredParameters(),
			"$class::$method() changed its required-argument count, which breaks callers."
		);
	}

	/**
	 * The documented public surface.
	 *
	 * @return array<string,array{0:string,1:string,2:int}>
	 */
	public function public_methods() {
		return array(
			'Framework::tokens'                  => array( Framework::class, 'tokens', 0 ),
			'Framework::variants'                => array( Framework::class, 'variants', 0 ),
			'Framework::api'                     => array( Framework::class, 'api', 0 ),
			'Framework::registry'                => array( Framework::class, 'registry', 0 ),
			'Framework::components'              => array( Framework::class, 'components', 0 ),
			'Framework::component'               => array( Framework::class, 'component', 1 ),
			'Framework::dependencies_of'         => array( Framework::class, 'dependencies_of', 1 ),
			'Framework::diagnostics'             => array( Framework::class, 'diagnostics', 0 ),
			'Framework::version'                 => array( Framework::class, 'version', 0 ),
			'Registry::register_component'       => array( \WPDS\Registry::class, 'register_component', 1 ),
			'Registry::register_directory'       => array( \WPDS\Registry::class, 'register_directory', 1 ),
			'Registry::components'               => array( \WPDS\Registry::class, 'components', 0 ),
			'Registry::get'                      => array( \WPDS\Registry::class, 'get', 1 ),
			'Registry::resolver'                 => array( \WPDS\Registry::class, 'resolver', 0 ),
			'Registry::dependencies_of'          => array( \WPDS\Registry::class, 'dependencies_of', 1 ),
			'Component_API::load_manifest'       => array( \WPDS\Component_API::class, 'load_manifest', 1 ),
			'Component_API::validate_manifest'   => array( \WPDS\Component_API::class, 'validate_manifest', 1 ),
			'Component_API::compile_attributes'  => array( \WPDS\Component_API::class, 'compile_attributes', 1 ),
			'Component_API::validate_instance'   => array( \WPDS\Component_API::class, 'validate_instance', 2 ),
			'Component_API::instance_style'      => array( \WPDS\Component_API::class, 'instance_style', 2 ),
			'Token_Engine::tokens'               => array( \WPDS\Token_Engine::class, 'tokens', 0 ),
			'Token_Engine::validate_tokens'      => array( \WPDS\Token_Engine::class, 'validate_tokens', 0 ),
			'Token_Engine::deprecations'         => array( \WPDS\Token_Engine::class, 'deprecations', 0 ),
			'Token_Engine::token_version'        => array( \WPDS\Token_Engine::class, 'token_version', 0 ),
			'Variant_System::compile'            => array( \WPDS\Variant_System::class, 'compile', 2 ),
			'Variant_System::classes_for'        => array( \WPDS\Variant_System::class, 'classes_for', 2 ),
			'Variant_System::variants_for'       => array( \WPDS\Variant_System::class, 'variants_for', 1 ),
			'Variant_System::validate'           => array( \WPDS\Variant_System::class, 'validate', 2 ),
			'Dependency_Resolver::resolve'       => array( \WPDS\Dependency_Resolver::class, 'resolve', 1 ),
			'Dependency_Resolver::order'         => array( \WPDS\Dependency_Resolver::class, 'order', 0 ),
			'Dependency_Resolver::cycles'        => array( \WPDS\Dependency_Resolver::class, 'cycles', 0 ),
			'Dependency_Resolver::missing'       => array( \WPDS\Dependency_Resolver::class, 'missing', 0 ),
			'Dependency_Resolver::dependents_of' => array( \WPDS\Dependency_Resolver::class, 'dependents_of', 1 ),
			'Icons::registry'                    => array( \WPDS\Icons::class, 'registry', 0 ),
			'Icons::resolve'                     => array( \WPDS\Icons::class, 'resolve', 1 ),
			'Icons::names'                       => array( \WPDS\Icons::class, 'names', 0 ),
			'Icons::exists'                      => array( \WPDS\Icons::class, 'exists', 1 ),
			'Diagnostics::errors'                => array( \WPDS\Diagnostics::class, 'errors', 0 ),
			'Diagnostics::has_errors'            => array( \WPDS\Diagnostics::class, 'has_errors', 0 ),
		);
	}

	/**
	 * Every hook the Extension API advertises is actually fired somewhere in the
	 * source. A documented hook that nothing fires is worse than an undocumented one.
	 *
	 * @return void
	 */
	public function test_every_advertised_hook_is_actually_fired() {
		$source = '';
		$files  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( WPDS_DIR . 'src' ) );
		foreach ( $files as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$source .= file_get_contents( $file->getPathname() );
			}
		}
		$source .= file_get_contents( WPDS_DIR . 'wpds-framework.php' );

		foreach ( Extension_API::hooks() as $hook => $meta ) {
			$fn = 'action' === $meta['type'] ? 'do_action' : 'apply_filters';
			// The call may be wrapped across lines, so match the opening parenthesis
			// and the hook name with arbitrary whitespace between them.
			$this->assertMatchesRegularExpression(
				'/' . $fn . '\(\s*\'' . preg_quote( $hook, '/' ) . '\'/',
				$source,
				sprintf( 'Hook "%s" is advertised as a public %s but nothing fires it.', $hook, $meta['type'] )
			);
		}
	}

	/**
	 * Every advertised hook declares when it was introduced, so the deprecation
	 * policy has something to work from.
	 *
	 * @return void
	 */
	public function test_every_hook_declares_a_since_version() {
		foreach ( Extension_API::hooks() as $hook => $meta ) {
			$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', $meta['since'], "$hook has no valid 'since'." );
			$this->assertNotEmpty( $meta['summary'], "$hook has no summary." );
		}
	}

	/**
	 * The plugin version, the package version and the token version agree. Three
	 * places is three chances to ship a mismatch.
	 *
	 * @return void
	 */
	public function test_versions_are_consistent_across_the_project() {
		$plugin = file_get_contents( WPDS_DIR . 'wpds-framework.php' );
		preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $plugin, $header );
		preg_match( "/define\(\s*'WPDS_VERSION',\s*'([^']+)'/", $plugin, $constant );

		$package = json_decode( file_get_contents( WPDS_DIR . 'package.json' ), true );
		$tokens  = json_decode( file_get_contents( WPDS_DIR . 'tokens/tokens.json' ), true );

		$this->assertSame( $header[1], $constant[1], 'Plugin header and WPDS_VERSION disagree.' );
		$this->assertSame( $header[1], $package['version'], 'package.json disagrees with the plugin header.' );
		$this->assertSame( $header[1], $tokens['version'], 'tokens.json disagrees with the plugin header.' );
	}

	/**
	 * The changelog documents the version being shipped.
	 *
	 * @return void
	 */
	public function test_changelog_covers_the_current_version() {
		$this->assertStringContainsString(
			'[' . WPDS_VERSION . ']',
			file_get_contents( WPDS_DIR . 'CHANGELOG.md' ),
			'CHANGELOG.md has no entry for the version being released.'
		);
	}
}
