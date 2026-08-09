<?php
/**
 * Framework — the single entry point to WPDS Core.
 *
 * Everything a third-party developer needs hangs off this object, and everything
 * that hangs off this object is covered by the stability policy in
 * `docs/VERSIONING.md`. Classes not reachable from here are internal: they may
 * change in any release.
 *
 *     WPDS Core
 *     │
 *     ├── Token Engine          tokens()
 *     ├── Component Registry    registry()
 *     ├── Component API         components()
 *     ├── Variant System        variants()
 *     ├── Composition           dependencies_of() / registry()->resolver()
 *     ├── Static/Dynamic        per-manifest, see docs/STATIC-VS-DYNAMIC.md
 *     ├── Extension API         the `wpds/*` hooks
 *     └── Asset Management      handled by the registry, see docs/CSS-LOADING.md
 *
 * @package WPDS
 * @since   0.3.0
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

/**
 * The WPDS Core facade.
 *
 * PUBLIC API — every method here is stable under SemVer.
 */
class Framework {

	/**
	 * The shared instance.
	 *
	 * @var Framework|null
	 */
	protected static $instance = null;

	/**
	 * The token engine.
	 *
	 * @var Token_Engine
	 */
	protected $tokens;

	/**
	 * The variant system.
	 *
	 * @var Variant_System
	 */
	protected $variants;

	/**
	 * The component API.
	 *
	 * @var Component_API
	 */
	protected $api;

	/**
	 * The component registry.
	 *
	 * @var Registry
	 */
	protected $registry;

	/**
	 * The extension API.
	 *
	 * @var Extension_API
	 */
	protected $extension;

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	protected $booted = false;

	/**
	 * Construct the object graph.
	 *
	 * @internal Use {@see Framework::instance()}.
	 */
	protected function __construct() {
		$this->tokens    = new Token_Engine();
		$this->variants  = new Variant_System();
		$this->api       = new Component_API();
		$this->registry  = new Registry( $this->api, $this->variants );
		$this->extension = new Extension_API( $this->registry, $this->tokens );
	}

	/**
	 * The shared framework instance.
	 *
	 * @return Framework
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * The framework version.
	 *
	 * @return string
	 */
	public function version() {
		return defined( 'WPDS_VERSION' ) ? WPDS_VERSION : '0.0.0';
	}

	/**
	 * The Token Engine.
	 *
	 * @return Token_Engine
	 */
	public function tokens() {
		return $this->tokens;
	}

	/**
	 * The Variant System.
	 *
	 * @return Variant_System
	 */
	public function variants() {
		return $this->variants;
	}

	/**
	 * The Component API (manifest loading, validation, attribute compilation).
	 *
	 * @return Component_API
	 */
	public function api() {
		return $this->api;
	}

	/**
	 * The Component Registry.
	 *
	 * @return Registry
	 */
	public function registry() {
		return $this->registry;
	}

	/**
	 * Every registered component, keyed by name.
	 *
	 * @return array<string,array>
	 */
	public function components() {
		return $this->registry->components();
	}

	/**
	 * One registered component's record, or null.
	 *
	 * @param string $name Component name, e.g. `wpds/button`.
	 * @return array|null
	 */
	public function component( $name ) {
		return $this->registry->get( $name );
	}

	/**
	 * Every component a given component pulls in, transitively.
	 *
	 * @param string $name Component name.
	 * @return string[]
	 */
	public function dependencies_of( $name ) {
		return $this->registry->dependencies_of( $name );
	}

	/**
	 * Framework problems recorded during registration.
	 *
	 * @return array<int,array{level:string,source:string,message:string}>
	 */
	public function diagnostics() {
		return Diagnostics::errors();
	}

	/**
	 * Boot the framework: initialise subsystems, discover components, register them.
	 *
	 * @internal Called once by the plugin bootstrap on `init`.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		Diagnostics::init();
		$this->tokens->init();
		$this->extension->init();

		foreach ( $this->tokens->validate_tokens() as $error ) {
			Diagnostics::error( 'tokens/tokens.json', $error );
		}

		// First-party components.
		$this->registry->register_directory( WPDS_DIR . 'src/components' );

		/**
		 * Register third-party components (Extension API).
		 *
		 * The ONLY supported way to add a component from outside the plugin. Handlers
		 * receive the registry and call `register_component()` / `register_directory()`.
		 *
		 * @since 0.2.0
		 *
		 * @param Registry $registry The component registry.
		 */
		do_action( 'wpds/register', $this->registry );

		$this->registry->boot();

		/**
		 * Fires once every component is registered and composition is wired.
		 *
		 * @since 0.3.0
		 *
		 * @param Framework $framework The framework instance.
		 */
		do_action( 'wpds/booted', $this );
	}
}
