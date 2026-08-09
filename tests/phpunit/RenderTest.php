<?php
/**
 * Rendering — dynamic render callbacks, the icon registry, escaping, and the
 * guarantee that no design values are baked into markup.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use WPDS\Component_API;
use WPDS\Icons;
use WPDS\Registry;
use WPDS\Variant_System;

/**
 * Test case.
 *
 * @covers \WPDS\Registry
 * @covers \WPDS\Icons
 */
class RenderTest extends TestCase {

	/**
	 * Boot a registry over the shipped components and return it.
	 *
	 * @return Registry
	 */
	protected function booted() {
		$registry = new Registry( new Component_API(), new Variant_System() );
		$registry->register_directory( WPDS_DIR . 'src/components' );
		$registry->boot();
		return $registry;
	}

	/**
	 * Render a block through its registered callback.
	 *
	 * @param string $name  Block name.
	 * @param array  $attrs Attributes.
	 * @return string
	 */
	protected function render( $name, array $attrs ) {
		$blocks = wpds_test_registered_blocks();
		return call_user_func( $blocks[ $name ]->render_callback, $attrs, '' );
	}

	/**
	 * The dynamic component renders semantic, accessible markup.
	 *
	 * @return void
	 */
	public function test_dynamic_component_renders_semantic_markup() {
		$this->booted();

		$html = $this->render(
			'wpds/service-card',
			array(
				'icon'        => 'code',
				'title'       => 'Custom Development',
				'description' => 'Bespoke builds.',
				'buttonText'  => 'Learn More',
				'buttonUrl'   => 'https://example.test/dev',
			)
		);

		$this->assertStringContainsString( '<article', $html );
		$this->assertStringContainsString( '<h3 class="wpds-service-card__title">Custom Development</h3>', $html );
		$this->assertStringContainsString( '<p class="wpds-service-card__desc">Bespoke builds.</p>', $html );
		$this->assertStringContainsString( 'aria-hidden="true"', $html );
		$this->assertStringContainsString( 'class="wpds-button wpds-button--primary"', $html );
	}

	/**
	 * THE CORE GUARANTEE, asserted on the markup itself: a rendered component carries
	 * no colours, radii, shadows or spacing. Every visual value arrives from a token
	 * at paint time, which is what lets one token change restyle every instance.
	 *
	 * @return void
	 */
	public function test_rendered_markup_contains_no_design_values() {
		$this->booted();

		$html = $this->render(
			'wpds/service-card',
			array(
				'icon'        => 'star',
				'title'       => 'Title',
				'description' => 'Description',
				'buttonText'  => 'Go',
				'buttonUrl'   => '#',
			)
		);

		// Strip the icon SVG: it is framework-owned geometry, not instance design.
		$markup = preg_replace( '#<svg.*?</svg>#s', '', $html );

		$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3,8}\b/i', $markup, 'A colour literal reached the markup.' );
		$this->assertDoesNotMatchRegularExpression( '/\d+(px|rem|em)\b/i', $markup, 'A dimension literal reached the markup.' );
		$this->assertStringNotContainsString( 'rgba(', $markup );
		$this->assertStringNotContainsString( 'box-shadow', $markup );
		$this->assertStringNotContainsString( 'font-family', $markup );
	}

	/**
	 * Structure choices become class names — never inline style.
	 *
	 * @return void
	 */
	public function test_structure_becomes_classes() {
		$this->booted();

		$html = $this->render(
			'wpds/service-card',
			array(
				'title'     => 'T',
				'variant'   => 'elevated',
				'alignment' => 'center',
				'layout'    => 'horizontal',
			)
		);

		$this->assertStringContainsString( 'wpds-service-card--elevated', $html );
		$this->assertStringContainsString( 'wpds-service-card--align-center', $html );
		$this->assertStringContainsString( 'wpds-service-card--horizontal', $html );
	}

	/**
	 * An out-of-enum structure value cannot smuggle a class name onto the page.
	 *
	 * @return void
	 */
	public function test_invalid_structure_value_cannot_reach_the_markup() {
		$this->booted();

		$html = $this->render(
			'wpds/service-card',
			array(
				'title'   => 'T',
				'variant' => 'evil" onmouseover="x',
			)
		);

		$this->assertStringNotContainsString( 'onmouseover', $html );
		$this->assertStringContainsString( 'class="wpds-service-card ', $html );
	}

	/**
	 * Content is escaped.
	 *
	 * @return void
	 */
	public function test_content_is_escaped() {
		$this->booted();

		$html = $this->render(
			'wpds/service-card',
			array(
				'title'       => '<script>alert(1)</script>',
				'description' => '"><img src=x onerror=alert(1)>',
				'buttonText'  => 'Go',
				'buttonUrl'   => 'javascript:alert(1)',
			)
		);

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	/**
	 * THE REASON SERVICE CARD IS DYNAMIC: the post stores an icon NAME, and the SVG
	 * is derived on the server at render time. Change the registry, and every
	 * existing instance changes — with no post edited and nothing re-saved.
	 *
	 * @return void
	 */
	public function test_icon_is_resolved_at_render_time_from_the_registry() {
		$this->booted();

		$before = $this->render(
			'wpds/service-card',
			array(
				'icon'  => 'code',
				'title' => 'T',
			)
		);
		$this->assertStringContainsString( '<svg', $before );
		$this->assertStringContainsString( 'polyline', $before );

		// Swap the icon pack the way a third party would.
		add_filter(
			'wpds/icons',
			function ( $icons ) {
				$icons['code'] = '<svg data-pack="custom"></svg>';
				return $icons;
			}
		);

		$after = $this->render(
			'wpds/service-card',
			array(
				'icon'  => 'code',
				'title' => 'T',
			)
		);

		$this->assertStringContainsString( 'data-pack="custom"', $after );
		$this->assertStringNotContainsString( 'polyline', $after );
	}

	/**
	 * An unknown icon name falls back to the escaped raw value rather than emitting
	 * nothing or raising an error.
	 *
	 * @return void
	 */
	public function test_unknown_icon_falls_back_to_escaped_text() {
		$this->booted();

		$html = $this->render(
			'wpds/service-card',
			array(
				'icon'  => '<b>x</b>',
				'title' => 'T',
			)
		);

		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( '&lt;b&gt;x&lt;/b&gt;', $html );
	}

	/**
	 * The icon registry is filterable, and reports what it holds.
	 *
	 * @return void
	 */
	public function test_icon_registry_surface() {
		$this->assertTrue( Icons::exists( 'star' ) );
		$this->assertFalse( Icons::exists( 'nope' ) );
		$this->assertContains( 'rocket', Icons::names() );
		$this->assertNull( Icons::resolve( 'nope' ) );

		add_filter(
			'wpds/icons',
			function ( $icons ) {
				$icons['brand'] = '<svg id="brand"></svg>';
				return $icons;
			}
		);

		$this->assertTrue( Icons::exists( 'brand' ) );
	}

	/**
	 * Every built-in icon is well-formed SVG with a viewBox, and none carries a
	 * hard-coded colour — they inherit `currentColor` so tokens control them.
	 *
	 * @return void
	 */
	public function test_built_in_icons_are_tokenisable() {
		foreach ( Icons::registry() as $name => $svg ) {
			$this->assertStringStartsWith( '<svg', $svg, "$name is not an SVG." );
			$this->assertStringContainsString( 'viewBox', $svg, "$name has no viewBox." );
			$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3,6}\b/i', $svg, "$name hard-codes a colour." );
			$this->assertStringContainsString( 'currentColor', $svg, "$name does not inherit its colour." );
		}
	}

	/**
	 * A whitelisted instance override reaches the markup as a custom property, and
	 * nothing else does.
	 *
	 * @return void
	 */
	public function test_whitelisted_instance_override_renders_as_a_custom_property() {
		$registry = new Registry( new Component_API(), new Variant_System() );
		$registry->register_component( $this->fixture( 'overrides' ) );
		$registry->boot();

		$html = $this->render(
			'fixture/overrides',
			array(
				'ovr_radius_card' => '2px',
				'label'           => 'x',
			)
		);
		$this->assertStringContainsString( 'style="--wpds-radius-card:2px;"', $html );

		$unsafe = $this->render( 'fixture/overrides', array( 'ovr_radius_card' => '2px;}body{display:none' ) );
		$this->assertStringNotContainsString( 'style=', $unsafe );
	}

	/**
	 * The render filter can post-process a component's HTML.
	 *
	 * @return void
	 */
	public function test_render_filter_receives_name_and_attributes() {
		$this->booted();

		$seen = array();
		add_filter(
			'wpds/component/render',
			function ( $html, $name, $attrs ) use ( &$seen ) {
				$seen = array( $name, $attrs );
				return $html . '<!-- filtered -->';
			},
			10,
			3
		);

		$html = $this->render( 'wpds/service-card', array( 'title' => 'T' ) );

		$this->assertStringContainsString( '<!-- filtered -->', $html );
		$this->assertSame( 'wpds/service-card', $seen[0] );
		$this->assertSame( 'T', $seen[1]['title'] );
	}

	/**
	 * The variant class filter is applied.
	 *
	 * @return void
	 */
	public function test_variant_class_filter_is_applied() {
		$this->booted();

		add_filter(
			'wpds/variant/classes',
			function ( $classes ) {
				$classes[] = 'my-theme-card';
				return $classes;
			}
		);

		$this->assertStringContainsString( 'my-theme-card', $this->render( 'wpds/service-card', array( 'title' => 'T' ) ) );
	}

	/**
	 * Empty content produces no empty elements.
	 *
	 * @return void
	 */
	public function test_empty_fields_render_nothing() {
		$this->booted();

		$html = $this->render(
			'wpds/service-card',
			array(
				'icon'        => '',
				'title'       => '',
				'description' => '',
				'buttonText'  => '',
			)
		);

		$this->assertStringNotContainsString( '<h3', $html );
		$this->assertStringNotContainsString( '<p ', $html );
		$this->assertStringNotContainsString( '<a ', $html );
		$this->assertStringNotContainsString( '__icon', $html );
	}
}
