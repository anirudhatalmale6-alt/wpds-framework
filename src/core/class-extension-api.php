<?php
/**
 * Extension API — the stable, versioned surface third-party developers use to add
 * components, tokens and variants without editing WPDS core. All hooks are namespaced
 * under `wpds/` and covered by the SemVer stability policy.
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

class Extension_API {

	/** @var Registry */
	protected $registry;

	/** @var Token_Engine */
	protected $tokens;

	public function __construct( Registry $registry, Token_Engine $tokens ) {
		$this->registry = $registry;
		$this->tokens   = $tokens;
	}

	/**
	 * Register a custom block category so WPDS components group together in the inserter.
	 */
	public function init() {
		add_filter(
			'block_categories_all',
			function ( $categories ) {
				array_unshift(
					$categories,
					array(
						'slug'  => 'wpds-cards',
						'title' => __( 'WPDS Components', 'wpds' ),
						'icon'  => null,
					)
				);
				return $categories;
			}
		);
	}

	/**
	 * Documented public hooks (for reference / docs generation):
	 *
	 *   do_action( 'wpds/register', Registry $registry )
	 *       Register your own components: $registry->register_component( $dir ).
	 *
	 *   apply_filters( 'wpds/tokens', array $tokens )
	 *       Add or override token definitions before CSS generation.
	 *
	 *   apply_filters( 'wpds/token_overrides', array $overrides, array $ctx )
	 *       Site-level (Level 2) token overrides emitted as inline :root CSS.
	 *
	 *   apply_filters( 'wpds/component/render', string $html, string $name, array $attrs )
	 *       Filter a dynamic component's rendered HTML.
	 *
	 *   apply_filters( 'wpds/variant/classes', array $classes, string $base, string $variant )
	 *       Filter the resolved variant class list for an instance.
	 *
	 *   apply_filters( 'wpds/component/manifest', array $manifest, string $name )
	 *       Adjust a component's manifest at load time.
	 */
}
