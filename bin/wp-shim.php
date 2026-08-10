<?php
/**
 * A minimal WordPress surface for the command-line tools.
 *
 * `bin/new-component.php` and `bin/conformance.php` are meant to be run from a
 * developer's terminal and from CI, where there is no WordPress to boot. WPDS Core
 * only touches a small, well-understood set of WordPress functions, so this file
 * supplies them.
 *
 * It lives in `bin/` rather than `tests/` because it SHIPS: the CLI tools are part
 * of what a third-party developer installs, and they have to work from the plugin
 * ZIP. They previously required the PHPUnit bootstrap, which the ZIP does not
 * contain, so both tools fatalled the moment anyone but us ran them.
 *
 * The hook implementations are real — priority-ordered, argument passing, unhooking
 * — because several framework behaviours ARE the hook behaviour.
 *
 * @package WPDS
 * @since   0.5.0
 */

if ( defined( 'WPDS_SHIM_LOADED' ) ) {
	return;
}
define( 'WPDS_SHIM_LOADED', true );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'WPDS_DIR' ) ) {
	define( 'WPDS_DIR', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'WPDS_URL' ) ) {
	define( 'WPDS_URL', 'http://example.test/wp-content/plugins/wpds-framework/' );
}
if ( ! defined( 'WPDS_VERSION' ) ) {
	/*
	 * Read the version from the plugin header rather than repeating it. One source
	 * of truth means one thing to bump, and a test already asserts the header agrees
	 * with package.json and tokens.json.
	 */
	$wpds_shim_plugin = @file_get_contents( WPDS_DIR . 'wpds-framework.php' ); // phpcs:ignore
	$wpds_shim_match  = array();
	preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', (string) $wpds_shim_plugin, $wpds_shim_match );
	define( 'WPDS_VERSION', isset( $wpds_shim_match[1] ) ? $wpds_shim_match[1] : '0.0.0' );
}

/* ---------------------------------------------------------------- hooks --- */

global $wpds_test_hooks;
$wpds_test_hooks = array();

/**
 * Register a filter callback.
 *
 * @param string   $hook     Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Priority.
 * @param int      $args     Accepted args.
 * @return true
 */
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	global $wpds_test_hooks;
	$wpds_test_hooks[ $hook ][ $priority ][] = array(
		'cb'   => $callback,
		'args' => $args,
	);
	return true;
}

/**
 * Register an action callback.
 *
 * @param string   $hook     Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Priority.
 * @param int      $args     Accepted args.
 * @return true
 */
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_filter( $hook, $callback, $priority, $args );
}

/**
 * Apply filters in priority order.
 *
 * @param string $hook  Hook name.
 * @param mixed  $value Value to filter.
 * @return mixed
 */
function apply_filters( $hook, $value ) {
	global $wpds_test_hooks;
	$rest = array_slice( func_get_args(), 2 );
	if ( empty( $wpds_test_hooks[ $hook ] ) ) {
		return $value;
	}
	$priorities = $wpds_test_hooks[ $hook ];
	ksort( $priorities );
	foreach ( $priorities as $callbacks ) {
		foreach ( $callbacks as $entry ) {
			$args  = array_merge( array( $value ), $rest );
			$args  = array_slice( $args, 0, max( 1, (int) $entry['args'] ) );
			$value = call_user_func_array( $entry['cb'], $args );
		}
	}
	return $value;
}

/**
 * Fire an action.
 *
 * @param string $hook Hook name.
 * @return void
 */
function do_action( $hook ) {
	global $wpds_test_hooks;
	$args = array_slice( func_get_args(), 1 );
	if ( empty( $wpds_test_hooks[ $hook ] ) ) {
		return;
	}
	$priorities = $wpds_test_hooks[ $hook ];
	ksort( $priorities );
	foreach ( $priorities as $callbacks ) {
		foreach ( $callbacks as $entry ) {
			call_user_func_array( $entry['cb'], array_slice( $args, 0, max( 1, (int) $entry['args'] ) ) );
		}
	}
}

/**
 * Remove every callback on a hook (test isolation).
 *
 * @param string $hook Hook name.
 * @return void
 */
function remove_all_filters( $hook ) {
	global $wpds_test_hooks;
	unset( $wpds_test_hooks[ $hook ] );
}

/**
 * Whether a hook has any callbacks.
 *
 * @param string $hook Hook name.
 * @return bool
 */
function has_filter( $hook ) {
	global $wpds_test_hooks;
	return ! empty( $wpds_test_hooks[ $hook ] );
}

/* ------------------------------------------------------------ formatting --- */

/**
 * Ensure a trailing slash.
 *
 * @param string $string Path.
 * @return string
 */
function trailingslashit( $string ) {
	return rtrim( $string, '/\\' ) . '/';
}

/**
 * Remove trailing slashes.
 *
 * @param string $string Path.
 * @return string
 */
function untrailingslashit( $string ) {
	return rtrim( $string, '/\\' );
}

/**
 * Sanitise an HTML class, matching core's behaviour closely enough for our use.
 *
 * @param string $class    Class name.
 * @param string $fallback Fallback.
 * @return string
 */
function sanitize_html_class( $class, $fallback = '' ) {
	$sanitized = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $class );
	return '' === $sanitized ? $fallback : $sanitized;
}

/**
 * Escape for an attribute.
 *
 * @param string $text Text.
 * @return string
 */
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escape for HTML output.
 *
 * @param string $text Text.
 * @return string
 */
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Escape a URL.
 *
 * @param string $url URL.
 * @return string
 */
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}

/**
 * Translate (identity).
 *
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return string
 */
function __( $text, $domain = 'default' ) { // phpcs:ignore PSR1.Functions.CamelCapsMethodName
	return $text;
}

/**
 * Translate and escape (identity + escape).
 *
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return string
 */
function esc_html__( $text, $domain = 'default' ) {
	return esc_html( $text );
}

/**
 * JSON-encode.
 *
 * @param mixed $data Data.
 * @return string
 */
function wp_json_encode( $data ) {
	return json_encode( $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/**
 * Capability check — the suite runs as an administrator.
 *
 * @param string $cap Capability.
 * @return bool
 */
function current_user_can( $cap ) {
	unset( $cap );
	return true;
}

/* --------------------------------------------------------------- assets --- */

/**
 * Minimal stand-in for WP_Dependencies entries.
 */
class WPDS_Test_Style {
	/**
	 * Handle.
	 *
	 * @var string
	 */
	public $handle;
	/**
	 * Dependency handles.
	 *
	 * @var string[]
	 */
	public $deps = array();
	/**
	 * Inline CSS attached to this handle.
	 *
	 * @var array
	 */
	public $extra = array();

	/**
	 * Constructor.
	 *
	 * @param string   $handle Handle.
	 * @param string[] $deps   Dependencies.
	 */
	public function __construct( $handle, $deps = array() ) {
		$this->handle = $handle;
		$this->deps   = $deps;
	}
}

/**
 * Minimal stand-in for WP_Styles.
 */
class WPDS_Test_Styles {
	/**
	 * Registered handles.
	 *
	 * @var array<string,WPDS_Test_Style>
	 */
	public $registered = array();
	/**
	 * Enqueued handles.
	 *
	 * @var string[]
	 */
	public $queue = array();

	/**
	 * Register a style handle.
	 *
	 * @param string   $handle Handle.
	 * @param string[] $deps   Dependencies.
	 * @return void
	 */
	public function add( $handle, $deps = array() ) {
		$this->registered[ $handle ] = new WPDS_Test_Style( $handle, $deps );
	}
}

global $wpds_test_styles;
$wpds_test_styles = new WPDS_Test_Styles();

/**
 * The style registry.
 *
 * @return WPDS_Test_Styles
 */
function wp_styles() {
	global $wpds_test_styles;
	return $wpds_test_styles;
}

/**
 * Register a stylesheet.
 *
 * @param string   $handle Handle.
 * @param string   $src    Source.
 * @param string[] $deps   Dependencies.
 * @param string   $ver    Version.
 * @return bool
 */
function wp_register_style( $handle, $src = '', $deps = array(), $ver = '' ) {
	wp_styles()->add( $handle, $deps );
	return true;
}

/**
 * Enqueue a stylesheet.
 *
 * @param string $handle Handle.
 * @return void
 */
function wp_enqueue_style( $handle ) {
	wp_styles()->queue[] = $handle;
}

/**
 * Attach inline CSS to a registered handle.
 *
 * @param string $handle Handle.
 * @param string $css    CSS.
 * @return bool
 */
function wp_add_inline_style( $handle, $css ) {
	$styles = wp_styles();
	if ( ! isset( $styles->registered[ $handle ] ) ) {
		return false;
	}
	$styles->registered[ $handle ]->extra['after'][] = $css;
	return true;
}

/**
 * Build wrapper attributes for a dynamic block.
 *
 * @param array $extra Extra attributes.
 * @return string
 */
function get_block_wrapper_attributes( $extra = array() ) {
	$out = array();
	foreach ( $extra as $key => $value ) {
		$out[] = sprintf( '%s="%s"', $key, esc_attr( $value ) );
	}
	return implode( ' ', $out );
}

/* --------------------------------------------------------------- blocks --- */

/**
 * Minimal stand-in for WP_Block_Type.
 */
class WP_Block_Type {
	/**
	 * Block name.
	 *
	 * @var string
	 */
	public $name;
	/**
	 * Attribute definitions.
	 *
	 * @var array
	 */
	public $attributes = array();
	/**
	 * Style handles from block.json.
	 *
	 * @var string[]
	 */
	public $style_handles = array();
	/**
	 * Render callback for dynamic blocks.
	 *
	 * @var callable|null
	 */
	public $render_callback = null;
	/**
	 * Block supports.
	 *
	 * @var array
	 */
	public $supports = array();

	/**
	 * Constructor.
	 *
	 * @param string $name Block name.
	 * @param array  $args Arguments.
	 */
	public function __construct( $name, $args = array() ) {
		$this->name = $name;
		foreach ( $args as $key => $value ) {
			$this->$key = $value;
		}
	}
}

global $wpds_test_blocks;
$wpds_test_blocks = array();

/**
 * Register a block type from a directory or a name.
 *
 * Mirrors the part of core's behaviour WPDS relies on: block.json is read, a style
 * handle is derived from the "style" field, and $args override file values.
 *
 * @param string $path_or_name Directory containing block.json, or a block name.
 * @param array  $args         Registration arguments.
 * @return WP_Block_Type|false
 */
function register_block_type( $path_or_name, $args = array() ) {
	global $wpds_test_blocks;

	$meta = array();
	if ( is_dir( $path_or_name ) && file_exists( "$path_or_name/block.json" ) ) {
		$meta = json_decode( file_get_contents( "$path_or_name/block.json" ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! is_array( $meta ) ) {
			return false;
		}
		$name = $meta['name'];
	} else {
		$name = $path_or_name;
	}

	if ( isset( $wpds_test_blocks[ $name ] ) ) {
		return false;
	}

	$block           = new WP_Block_Type( $name, $args );
	$block->supports = isset( $meta['supports'] ) ? $meta['supports'] : array();

	if ( ! empty( $meta['style'] ) ) {
		// Mirrors core's generate_block_asset_handle(): "{namespace}-{slug}-{field}".
		// Hardcoding "wpds-" here would have hidden the fact that a third-party
		// component gets a handle in ITS OWN namespace, not the framework's.
		$handle = str_replace( '/', '-', $name ) . '-style';
		wp_register_style( $handle );
		$block->style_handles = array( $handle );
	}

	$wpds_test_blocks[ $name ] = $block;
	return $block;
}

/* ------------------------------------------------------------ autoloader --- */

spl_autoload_register(
	function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'WPDS\\' ) ) {
			return;
		}
		$relative = strtolower( str_replace( array( 'WPDS\\', '_' ), array( '', '-' ), $class_name ) );
		$file     = WPDS_DIR . 'src/core/class-' . $relative . '.php';
		if ( file_exists( $file ) ) {
			require $file;
		}
	}
);
