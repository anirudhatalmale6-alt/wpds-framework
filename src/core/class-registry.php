<?php
/**
 * Component Registry — discovers component folders, compiles component.json into
 * native block.json attributes, wires variants, and registers each component as a
 * standard WordPress block (dynamic OR static per its manifest). No core edits are
 * needed to add a component; third parties call register_component/register_directory.
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

class Registry {

	/** @var Component_API */
	protected $api;

	/** @var Variant_System */
	protected $variants;

	/** @var array List of pending component directories. */
	protected $dirs = array();

	public function __construct( Component_API $api, Variant_System $variants ) {
		$this->api      = $api;
		$this->variants = $variants;
	}

	/**
	 * Queue a single component directory.
	 *
	 * @param string $dir Absolute path to a component folder.
	 */
	public function register_component( $dir ) {
		if ( is_dir( $dir ) ) {
			$this->dirs[] = untrailingslashit( $dir );
		}
		return $this;
	}

	/**
	 * Queue every component sub-directory under a parent path.
	 *
	 * @param string $parent Absolute path containing component folders.
	 */
	public function register_directory( $parent ) {
		if ( ! is_dir( $parent ) ) {
			return $this;
		}
		foreach ( glob( trailingslashit( $parent ) . '*', GLOB_ONLYDIR ) as $dir ) {
			if ( file_exists( "$dir/component.json" ) ) {
				$this->register_component( $dir );
			}
		}
		return $this;
	}

	/**
	 * Register all queued components with WordPress.
	 */
	public function boot() {
		$registered = array();
		foreach ( $this->dirs as $dir ) {
			$info = $this->register_one( $dir );
			if ( $info ) {
				$registered[ $info['name'] ] = $info;
			}
		}
		$this->wire_style_dependencies( $registered );
	}

	/**
	 * COMPOSITION: a component that renders another component's markup (e.g. Service
	 * Card renders a `.wpds-button`) declares `"uses": ["wpds/button"]` in its
	 * component.json. We translate that into a real stylesheet dependency on the
	 * dependent block's style handle, so WordPress pulls the used component's CSS in
	 * whenever — and ONLY when — the using component is on the page. Without this,
	 * on-demand loading would under-load and the nested markup would render unstyled.
	 *
	 * @param array $registered name => array{name,handle,uses}.
	 */
	protected function wire_style_dependencies( array $registered ) {
		$styles = wp_styles();
		foreach ( $registered as $info ) {
			if ( empty( $info['uses'] ) || empty( $info['handle'] ) ) {
				continue;
			}
			if ( ! isset( $styles->registered[ $info['handle'] ] ) ) {
				continue;
			}
			foreach ( (array) $info['uses'] as $dependency ) {
				if ( empty( $registered[ $dependency ]['handle'] ) ) {
					continue;
				}
				$dep_handle = $registered[ $dependency ]['handle'];
				if ( ! in_array( $dep_handle, $styles->registered[ $info['handle'] ]->deps, true ) ) {
					$styles->registered[ $info['handle'] ]->deps[] = $dep_handle;
				}
			}
		}
	}

	/**
	 * Register a single component.
	 *
	 * @param string $dir Component directory.
	 * @return array|null array{name,handle,uses} for dependency wiring, or null.
	 */
	protected function register_one( $dir ) {
		$manifest = $this->api->load_manifest( $dir );
		if ( ! $manifest ) {
			return null;
		}
		$name = $manifest['name'];
		$slug = str_replace( 'wpds/', '', $name );
		$base = 'wpds-' . $slug;

		// Compile this component's variant CSS once (attached per-block below).
		$variant_css = $this->variants->compile( $dir, '.' . $base );

		$args = array(
			'attributes' => $this->api->compile_attributes( $manifest ),
		);

		// Dynamic components render through PHP; static components ship save.js markup.
		if ( 'dynamic' === $manifest['render'] && file_exists( "$dir/render.php" ) ) {
			$args['render_callback'] = function ( $attributes, $content, $block ) use ( $dir, $manifest ) {
				$attributes = $this->api->validate_instance( $manifest, (array) $attributes );
				$wpds       = array(
					'manifest' => $manifest,
					'variants' => $this->variants,
					'base'     => 'wpds-' . str_replace( 'wpds/', '', $manifest['name'] ),
				);
				ob_start();
				include "$dir/render.php";
				$html = ob_get_clean();
				/**
				 * Filter a component's rendered HTML (Extension API).
				 *
				 * @param string $html Rendered markup.
				 * @param string $name Component name.
				 * @param array  $attributes Instance attributes.
				 */
				return apply_filters( 'wpds/component/render', $html, $manifest['name'], $attributes );
			};
		}

		// Prefer a real (generated, committed) block.json when present; else register by name.
		if ( file_exists( "$dir/block.json" ) ) {
			$block_type = register_block_type( $dir, $args );
		} else {
			$block_type = register_block_type( $name, $args );
		}

		// ON-DEMAND CSS: attach this component's variant CSS to the block's OWN style
		// handle (registered from block.json "style"). WordPress enqueues that handle
		// only when the block is present on the page, so a page using 3 components loads
		// CSS for 3 components — never 50. component.css itself is likewise per-block.
		$handle = ( $block_type instanceof \WP_Block_Type && ! empty( $block_type->style_handles ) )
			? $block_type->style_handles[0]
			: '';

		if ( $variant_css && $handle ) {
			wp_add_inline_style( $handle, $variant_css );
		}

		return array(
			'name'   => $name,
			'handle' => $handle,
			'uses'   => isset( $manifest['uses'] ) ? (array) $manifest['uses'] : array(),
		);
	}
}
