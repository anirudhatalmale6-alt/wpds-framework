<?php
/**
 * Dependency Resolver — the component composition graph.
 *
 * A component declares what it renders internally:
 *
 *     "uses": [ "wpds/button" ]
 *
 * From those declarations this class builds a directed graph and answers the three
 * questions the framework needs before a component library can grow:
 *
 *   1. What is the FULL set of components an instance drags in?  {@see resolve()}
 *      Direct edges are not enough. `hero → container → button` must load Button's
 *      CSS even though Hero never names Button, and even if Container ships no CSS
 *      of its own (which would break a naive one-level wiring).
 *   2. Is the graph acyclic?  {@see cycles()}
 *      `a → b → a` is a design error. WordPress's dependency system would silently
 *      drop such a chain; WPDS reports it instead.
 *   3. Does every declared dependency exist?  {@see missing()}
 *      A typo in `uses` must not fail silently at render time.
 *
 * The graph is pure data — no WordPress calls — so it is fully unit-testable.
 *
 * @package WPDS
 * @since   0.3.0
 */

namespace WPDS;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves component composition (`uses`) into a dependency order.
 *
 * PUBLIC API: `resolve()`, `order()`, `cycles()`, `missing()`, `graph()`, `dependents_of()`.
 */
class Dependency_Resolver {

	/**
	 * Adjacency list: component name => list of component names it uses.
	 *
	 * @var array<string,string[]>
	 */
	protected $graph = array();

	/**
	 * Cycles discovered during traversal, keyed by a canonical signature.
	 *
	 * @var array<string,string[]>
	 */
	protected $cycles = array();

	/**
	 * Add (or replace) a node and its outgoing edges.
	 *
	 * @param string   $name Component name, e.g. `wpds/service-card`.
	 * @param string[] $uses Component names this one renders internally.
	 * @return $this
	 */
	public function add( $name, array $uses = array() ) {
		$clean = array();
		foreach ( $uses as $use ) {
			$use = is_string( $use ) ? trim( $use ) : '';
			if ( '' !== $use && ! in_array( $use, $clean, true ) && $use !== $name ) {
				$clean[] = $use;
			}
		}
		$this->graph[ $name ] = $clean;
		return $this;
	}

	/**
	 * The raw adjacency list.
	 *
	 * @return array<string,string[]>
	 */
	public function graph() {
		return $this->graph;
	}

	/**
	 * Whether a component is present in the graph.
	 *
	 * @param string $name Component name.
	 * @return bool
	 */
	public function has( $name ) {
		return isset( $this->graph[ $name ] );
	}

	/**
	 * Every component `$name` depends on, transitively, dependency-first.
	 *
	 * Dependency-first ordering matters for stylesheet registration: a dependency's
	 * handle must exist before anything declares a dependency on it.
	 *
	 * @param string $name Component name.
	 * @return string[] Transitive dependencies, excluding `$name` itself.
	 */
	public function resolve( $name ) {
		$out   = array();
		$state = array();
		$stack = array();
		$this->visit( $name, $out, $state, $stack );

		return array_values(
			array_filter(
				$out,
				function ( $dep ) use ( $name ) {
					return $dep !== $name;
				}
			)
		);
	}

	/**
	 * A topological ordering of the whole graph, dependencies first.
	 *
	 * Nodes involved in a cycle are still emitted (after the cycle is recorded) so
	 * that a single bad component cannot take the rest of the library offline.
	 *
	 * @return string[]
	 */
	public function order() {
		$out   = array();
		$state = array();
		$names = array_keys( $this->graph );
		sort( $names );
		foreach ( $names as $name ) {
			$stack = array();
			$this->visit( $name, $out, $state, $stack );
		}
		return $out;
	}

	/**
	 * Cycles found during the most recent traversal.
	 *
	 * Call {@see order()} or {@see resolve()} first — detection happens while walking.
	 *
	 * @return string[][] Each entry is a path whose first and last element match.
	 */
	public function cycles() {
		return array_values( $this->cycles );
	}

	/**
	 * Declared dependencies that were never registered.
	 *
	 * @return array<int,array{component:string,missing:string}>
	 */
	public function missing() {
		$missing = array();
		foreach ( $this->graph as $name => $uses ) {
			foreach ( $uses as $use ) {
				if ( ! isset( $this->graph[ $use ] ) ) {
					$missing[] = array(
						'component' => $name,
						'missing'   => $use,
					);
				}
			}
		}
		return $missing;
	}

	/**
	 * Components that depend on `$name`, directly or transitively.
	 *
	 * Used to answer "what breaks if I change this component?" — the question a
	 * maintainer asks before touching a widely-composed primitive like Button.
	 *
	 * @param string $name Component name.
	 * @return string[]
	 */
	public function dependents_of( $name ) {
		$dependents = array();
		foreach ( array_keys( $this->graph ) as $candidate ) {
			if ( $candidate === $name ) {
				continue;
			}
			if ( in_array( $name, $this->resolve( $candidate ), true ) ) {
				$dependents[] = $candidate;
			}
		}
		sort( $dependents );
		return $dependents;
	}

	/**
	 * Depth-first traversal with three-colour marking for cycle detection.
	 *
	 * @internal
	 *
	 * @param string   $name  Node being visited.
	 * @param string[] $out   Accumulated post-order output (by reference).
	 * @param array    $state name => 1 (in progress) | 2 (done) (by reference).
	 * @param string[] $stack Current path, for cycle reporting (by reference).
	 * @return void
	 */
	protected function visit( $name, array &$out, array &$state, array &$stack ) {
		if ( isset( $state[ $name ] ) && 2 === $state[ $name ] ) {
			return;
		}
		if ( isset( $state[ $name ] ) && 1 === $state[ $name ] ) {
			$this->record_cycle( $name, $stack );
			return;
		}
		if ( ! isset( $this->graph[ $name ] ) ) {
			// Unregistered dependency. Reported separately by missing(); traversal
			// continues so one typo cannot hide the rest of the graph.
			return;
		}

		$state[ $name ] = 1;
		$stack[]        = $name;

		foreach ( $this->graph[ $name ] as $dep ) {
			$this->visit( $dep, $out, $state, $stack );
		}

		array_pop( $stack );
		$state[ $name ] = 2;
		$out[]          = $name;
	}

	/**
	 * Record a cycle, de-duplicated by rotation so `a→b→a` and `b→a→b` count once.
	 *
	 * @internal
	 *
	 * @param string   $name  Node that closed the cycle.
	 * @param string[] $stack Current traversal path.
	 * @return void
	 */
	protected function record_cycle( $name, array $stack ) {
		$start = array_search( $name, $stack, true );
		if ( false === $start ) {
			return;
		}
		$path = array_slice( $stack, $start );

		// Canonical signature: rotate so the alphabetically first node leads.
		$rotation = array_search( min( $path ), $path, true );
		$rotated  = array_merge( array_slice( $path, $rotation ), array_slice( $path, 0, $rotation ) );

		$path[]                                   = $name;
		$this->cycles[ implode( '>', $rotated ) ] = $path;
	}
}
