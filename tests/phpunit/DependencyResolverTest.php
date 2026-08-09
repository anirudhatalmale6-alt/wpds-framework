<?php
/**
 * Component composition — the dependency graph.
 *
 * @package WPDS
 */

namespace WPDS\Tests;

use WPDS\Dependency_Resolver;

/**
 * Test case.
 *
 * @covers \WPDS\Dependency_Resolver
 */
class DependencyResolverTest extends TestCase {

	/**
	 * The shape the client asked to be established before the library grows:
	 *
	 *   Hero → Container → Button
	 *   Pricing Card → Badge, Feature List, Button
	 *
	 * @return array{0:Dependency_Resolver}
	 */
	protected function library_graph() {
		$r = new Dependency_Resolver();
		$r->add( 'wpds/button', array() );
		$r->add( 'wpds/badge', array() );
		$r->add( 'wpds/heading', array() );
		$r->add( 'wpds/feature-list', array( 'wpds/badge' ) );
		$r->add( 'wpds/container', array( 'wpds/button' ) );
		$r->add( 'wpds/hero', array( 'wpds/container', 'wpds/heading' ) );
		$r->add( 'wpds/pricing-card', array( 'wpds/badge', 'wpds/feature-list', 'wpds/button' ) );
		return $r;
	}

	/**
	 * Direct dependencies resolve.
	 *
	 * @return void
	 */
	public function test_resolves_direct_dependencies() {
		$r = $this->library_graph();
		$this->assertSame( array( 'wpds/button' ), $r->resolve( 'wpds/container' ) );
	}

	/**
	 * TRANSITIVE dependencies resolve. This is the property one-level wiring lacked:
	 * Hero never names Button, but a page with a Hero on it needs Button's CSS.
	 *
	 * @return void
	 */
	public function test_resolves_transitive_dependencies() {
		$r    = $this->library_graph();
		$deps = $r->resolve( 'wpds/hero' );

		$this->assertContains( 'wpds/button', $deps, 'Hero → Container → Button was not resolved transitively.' );
		$this->assertContains( 'wpds/container', $deps );
		$this->assertContains( 'wpds/heading', $deps );
		$this->assertCount( 3, $deps );
	}

	/**
	 * Dependencies come out before the things that need them.
	 *
	 * @return void
	 */
	public function test_dependencies_precede_their_dependents() {
		$r     = $this->library_graph();
		$order = $r->order();

		$this->assertLessThan(
			array_search( 'wpds/container', $order, true ),
			array_search( 'wpds/button', $order, true ),
			'Button must be ordered before Container, which depends on it.'
		);
		$this->assertLessThan(
			array_search( 'wpds/hero', $order, true ),
			array_search( 'wpds/container', $order, true )
		);
	}

	/**
	 * A shared dependency appears once, not once per path to it.
	 *
	 * @return void
	 */
	public function test_diamond_dependency_is_not_duplicated() {
		$r = new Dependency_Resolver();
		$r->add( 'wpds/button', array() );
		$r->add( 'wpds/left', array( 'wpds/button' ) );
		$r->add( 'wpds/right', array( 'wpds/button' ) );
		$r->add( 'wpds/top', array( 'wpds/left', 'wpds/right' ) );

		$deps = $r->resolve( 'wpds/top' );

		$this->assertCount( 3, $deps );
		$this->assertSame( 1, count( array_keys( $deps, 'wpds/button', true ) ) );
	}

	/**
	 * A direct cycle is detected and reported rather than recursing forever.
	 *
	 * @return void
	 */
	public function test_detects_a_direct_cycle() {
		$r = new Dependency_Resolver();
		$r->add( 'wpds/a', array( 'wpds/b' ) );
		$r->add( 'wpds/b', array( 'wpds/a' ) );

		$r->order();

		$this->assertCount( 1, $r->cycles() );
		$this->assertContains( 'wpds/a', $r->cycles()[0] );
		$this->assertContains( 'wpds/b', $r->cycles()[0] );
	}

	/**
	 * An indirect cycle is detected too, and reported once rather than once per entry
	 * point into it.
	 *
	 * @return void
	 */
	public function test_detects_an_indirect_cycle_once() {
		$r = new Dependency_Resolver();
		$r->add( 'wpds/a', array( 'wpds/b' ) );
		$r->add( 'wpds/b', array( 'wpds/c' ) );
		$r->add( 'wpds/c', array( 'wpds/a' ) );

		$r->order();

		$this->assertCount( 1, $r->cycles(), 'The same cycle should not be reported three times.' );
	}

	/**
	 * A self-reference is dropped at insertion; it can never form a cycle.
	 *
	 * @return void
	 */
	public function test_self_reference_is_dropped() {
		$r = new Dependency_Resolver();
		$r->add( 'wpds/a', array( 'wpds/a' ) );

		$this->assertSame( array(), $r->graph()['wpds/a'] );
		$this->assertSame( array(), $r->resolve( 'wpds/a' ) );
	}

	/**
	 * A typo in `uses` is reported, and does not hide the rest of the graph.
	 *
	 * @return void
	 */
	public function test_reports_missing_dependencies_without_losing_the_rest() {
		$r = new Dependency_Resolver();
		$r->add( 'wpds/button', array() );
		$r->add( 'wpds/card', array( 'wpds/buton', 'wpds/button' ) );

		$missing = $r->missing();

		$this->assertCount( 1, $missing );
		$this->assertSame( 'wpds/buton', $missing[0]['missing'] );
		$this->assertSame( 'wpds/card', $missing[0]['component'] );
		$this->assertContains( 'wpds/button', $r->resolve( 'wpds/card' ) );
	}

	/**
	 * "What breaks if I change Button?" — the question a maintainer asks before
	 * touching a widely-composed primitive.
	 *
	 * @return void
	 */
	public function test_reverse_lookup_finds_every_dependent() {
		$r = $this->library_graph();

		$this->assertSame(
			array( 'wpds/container', 'wpds/hero', 'wpds/pricing-card' ),
			$r->dependents_of( 'wpds/button' )
		);
		$this->assertSame( array(), $r->dependents_of( 'wpds/hero' ) );
	}

	/**
	 * An empty graph is not an error.
	 *
	 * @return void
	 */
	public function test_empty_graph_is_safe() {
		$r = new Dependency_Resolver();
		$this->assertSame( array(), $r->order() );
		$this->assertSame( array(), $r->resolve( 'wpds/nope' ) );
		$this->assertSame( array(), $r->missing() );
		$this->assertSame( array(), $r->cycles() );
	}

	/**
	 * Duplicated entries in `uses` collapse.
	 *
	 * @return void
	 */
	public function test_duplicate_uses_entries_collapse() {
		$r = new Dependency_Resolver();
		$r->add( 'wpds/button', array() );
		$r->add( 'wpds/card', array( 'wpds/button', 'wpds/button', ' wpds/button ' ) );

		$this->assertSame( array( 'wpds/button' ), $r->graph()['wpds/card'] );
	}
}
