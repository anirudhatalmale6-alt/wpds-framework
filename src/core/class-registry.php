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

	/** @var array Compiled variant CSS, keyed by component name. */
	protected $variant_css = array();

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
		foreach ( $this->dirs as $dir ) {
			$this->register_one( $dir );
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_variant_css' ) );
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_variant_css' ) );
	}

	/**
	 * Register a single component.
	 *
	 * @param string $dir Component directory.
	 */
	protected function register_one( $dir ) {
		$manifest = $this->api->load_manifest( $dir );
		if ( ! $manifest ) {
			return;
		}
		$name = $manifest['name'];
		$slug = str_replace( 'wpds/', '', $name );
		$base = 'wpds-' . $slug;

		// Compile variant CSS once; enqueued on the front end / editor.
		$this->variant_css[ $name ] = $this->variants->compile( $dir, '.' . $base );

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
			register_block_type( $dir, $args );
		} else {
			register_block_type( $name, $args );
		}
	}

	/**
	 * Emit compiled variant CSS for all registered components.
	 */
	public function enqueue_variant_css() {
		$css = implode( '', array_filter( $this->variant_css ) );
		if ( '' === $css ) {
			return;
		}
		if ( ! wp_style_is( 'wpds-tokens', 'registered' ) ) {
			wp_register_style( 'wpds-tokens', false );
			wp_enqueue_style( 'wpds-tokens' );
		}
		wp_add_inline_style( 'wpds-tokens', $css );
	}
}
