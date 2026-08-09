<?php
/**
 * Extension API — the versioned surface third parties use to add components, tokens,
 * variants and icons without editing WPDS core.
 *
 * Every hook is namespaced under `wpds/` and covered by the stability policy in
 * `docs/VERSIONING.md`. The canonical list lives in {@see Extension_API::hooks()} so
 * that the documentation, the tests and the code cannot drift apart: a test asserts
 * that every hook listed here is actually fired somewhere in the source.
 *
 * @package WPDS
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

/**
 * Declares and initialises the extension surface.
 *
 * PUBLIC API: `hooks()`, plus every hook it lists.
 */
class Extension_API {

	/**
	 * The component registry.
	 *
	 * @var Registry
	 */
	protected $registry;

	/**
	 * The token engine.
	 *
	 * @var Token_Engine
	 */
	protected $tokens;

	/**
	 * Constructor.
	 *
	 * @param Registry     $registry Component registry.
	 * @param Token_Engine $tokens   Token engine.
	 */
	public function __construct( Registry $registry, Token_Engine $tokens ) {
		$this->registry = $registry;
		$this->tokens   = $tokens;
	}

	/**
	 * The complete public hook surface.
	 *
	 * @return array<string,array{type:string,since:string,args:string,summary:string}>
	 */
	public static function hooks() {
		return array(
			'wpds/register'           => array(
				'type'    => 'action',
				'since'   => '0.2.0',
				'args'    => 'Registry $registry',
				'summary' => 'Register your own components. The only supported way to add a component from outside the plugin.',
			),
			'wpds/booted'             => array(
				'type'    => 'action',
				'since'   => '0.3.0',
				'args'    => 'Framework $framework',
				'summary' => 'Fires once every component is registered and composition is wired.',
			),
			'wpds/tokens'             => array(
				'type'    => 'filter',
				'since'   => '0.2.0',
				'args'    => 'array $data',
				'summary' => 'Filter the decoded tokens.json before it is used.',
			),
			'wpds/token_overrides'    => array(
				'type'    => 'filter',
				'since'   => '0.2.0',
				'args'    => 'array $overrides, array $ctx',
				'summary' => 'Site-level token overrides, emitted as inline :root CSS. Values are sanitised.',
			),
			'wpds/component/manifest' => array(
				'type'    => 'filter',
				'since'   => '0.2.0',
				'args'    => 'array $manifest, string $name',
				'summary' => 'Adjust a component manifest at load time (after validation).',
			),
			'wpds/component/render'   => array(
				'type'    => 'filter',
				'since'   => '0.2.0',
				'args'    => 'string $html, string $name, array $attributes',
				'summary' => "Filter a dynamic component's rendered HTML.",
			),
			'wpds/variant/classes'    => array(
				'type'    => 'filter',
				'since'   => '0.2.0',
				'args'    => 'string[] $classes, string $base, string $variant',
				'summary' => 'Filter the resolved variant class list for an instance.',
			),
			'wpds/icons'              => array(
				'type'    => 'filter',
				'since'   => '0.2.1',
				'args'    => 'array $icons',
				'summary' => 'Add or replace icons. Applies to the editor and the front end at once.',
			),
			'wpds/diagnostics/errors' => array(
				'type'    => 'filter',
				'since'   => '0.3.0',
				'args'    => 'array $items, string|null $level',
				'summary' => 'Filter the recorded framework diagnostics.',
			),
			'wpds/block_category'     => array(
				'type'    => 'filter',
				'since'   => '0.3.0',
				'args'    => 'array $category',
				'summary' => 'Change the inserter category WPDS components are grouped under.',
			),
		);
	}

	/**
	 * Register the inserter category WPDS components group under.
	 *
	 * @internal
	 *
	 * @return void
	 */
	public function init() {
		add_filter(
			'block_categories_all',
			function ( $categories ) {
				/**
				 * Filter the WPDS block category (Extension API).
				 *
				 * @since 0.3.0
				 *
				 * @param array $category Category definition.
				 */
				$category = apply_filters(
					'wpds/block_category',
					array(
						'slug'  => 'wpds-cards',
						'title' => __( 'WPDS Components', 'wpds' ),
						'icon'  => null,
					)
				);

				foreach ( $categories as $existing ) {
					if ( isset( $existing['slug'] ) && $existing['slug'] === $category['slug'] ) {
						return $categories;
					}
				}
				array_unshift( $categories, $category );
				return $categories;
			}
		);
	}
}
