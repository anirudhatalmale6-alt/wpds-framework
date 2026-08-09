<?php
/**
 * Diagnostics — the framework's single error channel.
 *
 * A design system fails badly when a malformed component registers *quietly* and
 * then renders wrong. WPDS refuses to do that: every validation failure is recorded
 * here, surfaced to administrators, and exposed to tests and CI.
 *
 * @package WPDS
 * @since   0.3.0
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

/**
 * Collects and surfaces framework-level problems.
 *
 * PUBLIC API: {@see Diagnostics::errors()}, {@see Diagnostics::has_errors()} and the
 * `wpds/diagnostics/errors` filter are covered by the stability policy. The mutators
 * are internal — only WPDS core reports problems.
 */
class Diagnostics {

	const ERROR   = 'error';
	const WARNING = 'warning';

	/**
	 * Recorded problems.
	 *
	 * @var array<int,array{level:string,source:string,message:string}>
	 */
	protected static $items = array();

	/**
	 * Record a problem.
	 *
	 * @internal
	 *
	 * @param string $level   self::ERROR or self::WARNING.
	 * @param string $source  What produced it (component name, file path, subsystem).
	 * @param string $message Human-readable, actionable description.
	 * @return void
	 */
	public static function add( $level, $source, $message ) {
		self::$items[] = array(
			'level'   => self::ERROR === $level ? self::ERROR : self::WARNING,
			'source'  => (string) $source,
			'message' => (string) $message,
		);
	}

	/**
	 * Record an error.
	 *
	 * @internal
	 *
	 * @param string $source  Source identifier.
	 * @param string $message Message.
	 * @return void
	 */
	public static function error( $source, $message ) {
		self::add( self::ERROR, $source, $message );
	}

	/**
	 * Record a warning.
	 *
	 * @internal
	 *
	 * @param string $source  Source identifier.
	 * @param string $message Message.
	 * @return void
	 */
	public static function warn( $source, $message ) {
		self::add( self::WARNING, $source, $message );
	}

	/**
	 * All recorded problems.
	 *
	 * @param string|null $level Optional level filter.
	 * @return array<int,array{level:string,source:string,message:string}>
	 */
	public static function errors( $level = null ) {
		$items = self::$items;
		if ( null !== $level ) {
			$items = array_values(
				array_filter(
					$items,
					function ( $item ) use ( $level ) {
						return $item['level'] === $level;
					}
				)
			);
		}

		/**
		 * Filter the recorded diagnostics.
		 *
		 * @since 0.3.0
		 *
		 * @param array       $items Recorded problems.
		 * @param string|null $level Level filter in effect, if any.
		 */
		return apply_filters( 'wpds/diagnostics/errors', $items, $level );
	}

	/**
	 * Whether anything at ERROR level was recorded.
	 *
	 * @return bool
	 */
	public static function has_errors() {
		foreach ( self::$items as $item ) {
			if ( self::ERROR === $item['level'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reset the log. Used by the test suite between cases.
	 *
	 * @internal
	 *
	 * @return void
	 */
	public static function reset() {
		self::$items = array();
	}

	/**
	 * Hook the administrator-facing notice.
	 *
	 * @internal
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
	}

	/**
	 * Print an admin notice listing framework problems.
	 *
	 * A broken component is not a silent condition: if a manifest is invalid, the
	 * component did not register, and whoever installed it needs to know why.
	 *
	 * @internal
	 *
	 * @return void
	 */
	public static function render_notice() {
		if ( ! current_user_can( 'manage_options' ) || empty( self::$items ) ) {
			return;
		}
		$errors = self::errors( self::ERROR );
		if ( empty( $errors ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>';
		echo esc_html__( 'WPDS: one or more components failed to register.', 'wpds' );
		echo '</strong></p><ul style="margin-left:1.5em;list-style:disc">';
		foreach ( $errors as $item ) {
			printf(
				'<li><code>%s</code> — %s</li>',
				esc_html( $item['source'] ),
				esc_html( $item['message'] )
			);
		}
		echo '</ul></div>';
	}
}
