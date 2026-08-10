<?php
/**
 * Component Registry — discovers component folders, compiles each `component.json`
 * into native block attributes, wires variants and composition, and registers the
 * result as a standard WordPress block (dynamic OR static, per its manifest).
 *
 * Adding a component requires no core edits: first-party components are discovered
 * from `src/components`, third-party ones register themselves on `wpds/register`.
 * Both paths run through exactly the same validation and the same wiring — that is
 * the property that makes the 50th component the same amount of work as the 4th.
 *
 * REGISTRATION IS A THREE-PHASE PROCESS (0.3.0):
 *
 *   1. Load + validate every manifest. Invalid manifests are rejected loudly.
 *   2. Register each valid component as a block, recording its style handle.
 *   3. Resolve the composition graph and wire stylesheet dependencies.
 *
 * Phase 3 cannot be folded into phase 2: a component may declare `uses` against a
 * component that has not been registered yet, so the graph is only complete once
 * every manifest has been seen.
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

/**
 * Discovers, validates and registers WPDS components.
 *
 * PUBLIC API: `register_component()`, `register_directory()`, `components()`,
 * `get()`, `resolver()`, `dependencies_of()`.
 */
class Registry {

	/**
	 * Manifest loader, validator and compiler.
	 *
	 * @var Component_API
	 */
	protected $api;

	/**
	 * Variant compiler.
	 *
	 * @var Variant_System
	 */
	protected $variants;

	/**
	 * Queued component directories.
	 *
	 * @var string[]
	 */
	protected $dirs = array();

	/**
	 * Successfully registered components.
	 *
	 * Keyed by name => array{name,title,version,render,handle,uses,dir,manifest}.
	 *
	 * @var array<string,array>
	 */
	protected $components = array();

	/**
	 * The composition graph.
	 *
	 * @var Dependency_Resolver
	 */
	protected $resolver;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	protected $booted = false;

	/**
	 * Constructor.
	 *
	 * @param Component_API  $api      Manifest loader/compiler.
	 * @param Variant_System $variants Variant compiler.
	 */
	public function __construct( Component_API $api, Variant_System $variants ) {
		$this->api      = $api;
		$this->variants = $variants;
		$this->resolver = new Dependency_Resolver();
	}

	/**
	 * Queue a single component directory.
	 *
	 * @param string $dir Absolute path to a component folder containing component.json.
	 * @return $this
	 */
	public function register_component( $dir ) {
		if ( ! is_dir( $dir ) ) {
			Diagnostics::error( (string) $dir, 'Component directory does not exist.' );
			return $this;
		}
		$dir = untrailingslashit( $dir );
		if ( ! in_array( $dir, $this->dirs, true ) ) {
			$this->dirs[] = $dir;
		}
		return $this;
	}

	/**
	 * Queue every component sub-directory under a parent path.
	 *
	 * @param string $parent_dir Absolute path containing component folders.
	 * @return $this
	 */
	public function register_directory( $parent_dir ) {
		if ( ! is_dir( $parent_dir ) ) {
			Diagnostics::warn( (string) $parent_dir, 'Component directory not found; nothing registered from it.' );
			return $this;
		}
		$dirs = glob( trailingslashit( $parent_dir ) . '*', GLOB_ONLYDIR );
		foreach ( (array) $dirs as $dir ) {
			if ( file_exists( "$dir/component.json" ) ) {
				$this->register_component( $dir );
			}
		}
		return $this;
	}

	/**
	 * Register all queued components with WordPress, then wire composition.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			Diagnostics::warn( 'registry', 'boot() called more than once; ignoring the repeat.' );
			return;
		}
		$this->booted = true;

		foreach ( $this->dirs as $dir ) {
			$this->register_one( $dir );
		}

		$this->wire_composition();
	}

	/**
	 * All registered components, keyed by name.
	 *
	 * @return array<string,array>
	 */
	public function components() {
		return $this->components;
	}

	/**
	 * One registered component's registration record.
	 *
	 * @param string $name Component name.
	 * @return array|null
	 */
	public function get( $name ) {
		return isset( $this->components[ $name ] ) ? $this->components[ $name ] : null;
	}

	/**
	 * The composition graph.
	 *
	 * @return Dependency_Resolver
	 */
	public function resolver() {
		return $this->resolver;
	}

	/**
	 * Every component a given component pulls in, transitively.
	 *
	 * @param string $name Component name.
	 * @return string[]
	 */
	public function dependencies_of( $name ) {
		return $this->resolver->resolve( $name );
	}

	/**
	 * Resolve the composition graph and translate it into stylesheet dependencies.
	 *
	 * A component that renders another component's markup (Service Card renders a
	 * `.wpds-button`) must load that component's CSS. We express this as a genuine
	 * WordPress stylesheet dependency, so the CSS arrives whenever — and only when —
	 * the using component is on the page.
	 *
	 * We wire the TRANSITIVE closure rather than direct edges, because a dependency
	 * in the middle of a chain may ship no CSS at all (a pure layout container, say).
	 * Direct-edge wiring would break the chain there and silently under-load again.
	 *
	 * Cycles and unresolvable names are reported rather than tolerated.
	 *
	 * @internal
	 *
	 * @return void
	 */
	protected function wire_composition() {
		foreach ( $this->components as $name => $info ) {
			$this->resolver->add( $name, $info['uses'] );
		}

		foreach ( $this->resolver->missing() as $problem ) {
			Diagnostics::error(
				$problem['component'],
				sprintf(
					'Declares "uses": ["%s"] but no such component is registered. Its assets cannot be loaded.',
					$problem['missing']
				)
			);
		}

		// Populates the cycle list as a side effect of the traversal.
		$this->resolver->order();

		$in_cycle = array();
		foreach ( $this->resolver->cycles() as $cycle ) {
			Diagnostics::error(
				$cycle[0],
				sprintf(
					'Circular composition detected: %s. Break the cycle — a component cannot transitively render itself.',
					implode( ' → ', $cycle )
				)
			);
			foreach ( $cycle as $member ) {
				$in_cycle[ $member ] = true;
			}
		}

		$styles = function_exists( 'wp_styles' ) ? wp_styles() : null;
		if ( ! $styles ) {
			return;
		}

		foreach ( $this->components as $name => $info ) {
			if ( empty( $info['handle'] ) || isset( $in_cycle[ $name ] ) ) {
				continue;
			}
			if ( ! isset( $styles->registered[ $info['handle'] ] ) ) {
				continue;
			}
			foreach ( $this->resolver->resolve( $name ) as $dependency ) {
				if ( empty( $this->components[ $dependency ]['handle'] ) ) {
					continue;
				}
				$dep_handle = $this->components[ $dependency ]['handle'];
				if ( ! in_array( $dep_handle, $styles->registered[ $info['handle'] ]->deps, true ) ) {
					$styles->registered[ $info['handle'] ]->deps[] = $dep_handle;
				}
			}
		}
	}

	/**
	 * Load, validate and register a single component.
	 *
	 * @internal
	 *
	 * @param string $dir Component directory.
	 * @return void
	 */
	protected function register_one( $dir ) {
		$manifest = $this->api->load_manifest( $dir );
		if ( ! $manifest ) {
			return; // Reasons already recorded by the Component API.
		}

		$name = $manifest['name'];
		if ( isset( $this->components[ $name ] ) ) {
			Diagnostics::error(
				$name,
				sprintf( 'Already registered from %s; the copy in %s was ignored.', $this->components[ $name ]['dir'], $dir )
			);
			return;
		}

		$base = self::base_class( $name );

		$variant_errors = $this->variants->validate( $dir, $manifest );
		foreach ( $variant_errors as $error ) {
			Diagnostics::error( $name, $error );
		}
		if ( $variant_errors ) {
			return;
		}

		$variant_css = $this->variants->compile( $dir, '.' . $base );

		$args = array(
			'attributes' => $this->api->compile_attributes( $manifest ),
		);

		if ( 'dynamic' === $manifest['render'] ) {
			$args['render_callback'] = $this->make_render_callback( $dir, $manifest, $base );
		}

		// Prefer the generated, committed block.json when present; otherwise register
		// by name so a component can ship a manifest only.
		$block_type = file_exists( "$dir/block.json" )
			? register_block_type( $dir, $args )
			: register_block_type( $name, $args );

		if ( ! $block_type instanceof \WP_Block_Type ) {
			Diagnostics::error( $name, 'WordPress refused to register this block. Check block.json.' );
			return;
		}

		// ON-DEMAND CSS: attach the compiled variant CSS to the block's OWN style
		// handle (registered from block.json "style"). WordPress enqueues that handle
		// only when the block is on the page, so a page using 3 components loads CSS
		// for 3 components — never for 50.
		$handle = ! empty( $block_type->style_handles ) ? $block_type->style_handles[0] : '';

		if ( $variant_css && $handle ) {
			wp_add_inline_style( $handle, $variant_css );
		} elseif ( $variant_css && ! $handle ) {
			Diagnostics::warn(
				$name,
				'Has variant token overrides but no "style" stylesheet in block.json, so the variant CSS has nowhere to attach.'
			);
		}

		$this->components[ $name ] = array(
			'name'     => $name,
			'title'    => $manifest['title'],
			'version'  => $manifest['version'],
			'render'   => $manifest['render'],
			'base'     => $base,
			'handle'   => $handle,
			'uses'     => $manifest['uses'],
			'dir'      => $dir,
			'manifest' => $manifest,
		);
	}

	/**
	 * The base CSS class for a component name.
	 *
	 * `wpds/button` → `wpds-button`, `acme/callout` → `acme-callout`.
	 *
	 * Derived from the VENDOR rather than hardcoded to `wpds-`. Hardcoding it meant a
	 * third-party component called `acme/callout` rendered as `.wpds-callout`: it
	 * squatted the framework's namespace, collided with any future first-party
	 * component of the same slug, and collided with a second vendor using that slug.
	 * Found while building a component from outside the plugin.
	 *
	 * First-party components keep `wpds-*` exactly as before, so no saved content,
	 * theme override or documented class name changes.
	 *
	 * @since 0.5.0
	 *
	 * @param string $name Component name, e.g. `acme/callout`.
	 * @return string Base CSS class.
	 */
	public static function base_class( $name ) {
		$separator = strpos( $name, '/' );
		if ( false === $separator ) {
			return sanitize_html_class( $name );
		}
		$vendor = substr( $name, 0, $separator );
		$slug   = substr( $name, $separator + 1 );

		return sanitize_html_class( $vendor . '-' . $slug );
	}

	/**
	 * Build the render callback for a dynamic component.
	 *
	 * The callback validates attributes, exposes a documented `$wpds` context to
	 * render.php, and passes the result through the render filter.
	 *
	 * @internal
	 *
	 * @param string $dir      Component directory.
	 * @param array  $manifest Normalised manifest.
	 * @param string $base     Base CSS class, e.g. `wpds-service-card`.
	 * @return callable
	 */
	protected function make_render_callback( $dir, array $manifest, $base ) {
		$api      = $this->api;
		$variants = $this->variants;

		return function ( $attributes, $content, $block = null ) use ( $dir, $manifest, $base, $api, $variants ) {
			$attributes = $api->validate_instance( $manifest, (array) $attributes );

			/**
			 * Context handed to every render.php.
			 *
			 * @var array $wpds {
			 *     @type array          $manifest Normalised manifest.
			 *     @type Variant_System $variants Variant helper.
			 *     @type string         $base     Base CSS class.
			 *     @type string         $style    Inline style for whitelisted overrides.
			 *     @type Component_API  $api      Component API.
			 * }
			 */
			$wpds = array(
				'manifest' => $manifest,
				'variants' => $variants,
				'base'     => $base,
				'style'    => $api->instance_style( $manifest, $attributes ),
				'api'      => $api,
			);

			ob_start();
			include "$dir/render.php";
			$html = ob_get_clean();

			/**
			 * Filter a component's rendered HTML (Extension API).
			 *
			 * @since 0.2.0
			 *
			 * @param string $html       Rendered markup.
			 * @param string $name       Component name.
			 * @param array  $attributes Validated instance attributes.
			 */
			return apply_filters( 'wpds/component/render', $html, $manifest['name'], $attributes );
		};
	}
}
