<?php
/**
 * Covers the search in halves.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Search;

use Performant\ConflictFinder\Search\Bisect;
use PHPUnit\Framework\TestCase;

/**
 * Plays the search against oracles.
 */
class BisectTest extends TestCase {

	/**
	 * Plays the search against an oracle: broken when $is_broken( off ) says so.
	 *
	 * @param array    $units     Units.
	 * @param callable $is_broken Takes the files switched off.
	 * @return array{0: array<string, mixed>, 1: list<string>}
	 */
	private function run_search( array $units, callable $is_broken ): array {
		$answers = array();
		for ( $i = 0; $i < 500; $i++ ) {
			$result = Bisect::next( $units, $answers );
			if ( 'step' !== $result['type'] ) {
				return array( $result, $answers );
			}
			$answers[] = $is_broken( $result['off'] ) ? 'broken' : 'fixed';
		}
		$this->fail( 'The search did not end.' );
	}

	private function singles( int $n ): array {
		$units = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$units[] = array( "p$i/p$i.php" );
		}
		return $units;
	}

	public function test_finds_every_culprit_within_the_level_bound(): void {
		for ( $n = 1; $n <= 64; $n++ ) {
			$units = $this->singles( $n );
			for ( $c = 0; $c < $n; $c++ ) {
				$culprit = "p$c/p$c.php";
				$run     = $this->run_search(
					$units,
					static fn( array $off ) => ! in_array( $culprit, $off, true )
				);
				$result  = $run[0];
				$answers = $run[1];
				$this->assertSame( 'culprit', $result['type'], "n=$n c=$c" );
				$this->assertSame( $culprit, $result['plugin'] );
				$this->assertLessThanOrEqual( 1 + 2 * (int) ceil( log( $n, 2 ) ), count( $answers ), "n=$n c=$c" );
				$this->assertCount( count( $answers ), $result['history'] );
			}
		}
	}

	public function test_24_plugins_take_at_most_five_levels(): void {
		$units = $this->singles( 24 );
		for ( $c = 0; $c < 24; $c++ ) {
			$culprit = "p$c/p$c.php";
			$run     = $this->run_search( $units, static fn( array $off ) => ! in_array( $culprit, $off, true ) );
			$this->assertLessThanOrEqual( 1 + 2 * 5, count( $run[1] ) );
			$this->assertSame( $culprit, $run[0]['plugin'] );
		}
	}

	/**
	 * Uses one culprit per half, as SPEC F2 describes: switching off half A leaves the
	 * problem (p1 on) and switching off half B leaves it too (p6 on), so both halves are needed.
	 */
	public function test_one_culprit_in_each_half_gives_needs_two(): void {
		$units  = $this->singles( 8 );
		$run    = $this->run_search(
			$units,
			static fn( array $off ) => ! in_array( 'p1/p1.php', $off, true ) || ! in_array( 'p6/p6.php', $off, true )
		);
		$result = $run[0];
		$this->assertSame( 'needs_two', $result['type'] );
		$this->assertSame( array( 'p0/p0.php', 'p1/p1.php', 'p2/p2.php', 'p3/p3.php' ), $result['a'] );
		$this->assertSame( array( 'p4/p4.php', 'p5/p5.php', 'p6/p6.php', 'p7/p7.php' ), $result['b'] );
	}

	/**
	 * A pair that breaks only when both p (first half) and q (second half) are on.
	 * Pair testing is out of v0.1 (SPEC §7), so the walk names p, a real cause, not needs_two.
	 */
	public function test_a_pair_that_breaks_only_together_names_the_first_half_plugin(): void {
		$units  = $this->singles( 8 );
		$run    = $this->run_search(
			$units,
			static fn( array $off ) => ! in_array( 'p1/p1.php', $off, true ) && ! in_array( 'p6/p6.php', $off, true )
		);
		$result = $run[0];
		$this->assertSame( 'culprit', $result['type'] );
		$this->assertSame( 'p1/p1.php', $result['plugin'] );
		$this->assertLessThanOrEqual( 1 + 2 * 3, count( $run[1] ) );
	}

	public function test_broken_baseline_is_not_a_plugin(): void {
		$result = Bisect::next( $this->singles( 5 ), array( 'broken' ) );
		$this->assertSame( 'not_a_plugin', $result['type'] );
		$this->assertCount( 1, $result['history'] );
	}

	public function test_a_last_unit_of_three_is_a_group(): void {
		$group  = array( 'a/a.php', 'b/b.php', 'c/c.php' );
		$units  = array( array( 'x/x.php' ), $group );
		$run    = $this->run_search( $units, static fn( array $off ) => ! in_array( 'a/a.php', $off, true ) );
		$result = $run[0];
		$this->assertSame( 'group', $result['type'] );
		$this->assertSame( $group, $result['plugins'] );
	}

	public function test_one_plugin_is_the_culprit_right_after_the_baseline(): void {
		$result = Bisect::next( $this->singles( 1 ), array( 'fixed' ) );
		$this->assertSame( 'culprit', $result['type'] );
	}

	public function test_no_units(): void {
		$this->assertSame( 'nothing_to_test', Bisect::next( array(), array() )['type'] );
	}

	public function test_first_step_is_the_baseline_and_results_are_pure(): void {
		$units = $this->singles( 4 );
		$step  = Bisect::next( $units, array() );
		$this->assertSame( 'step', $step['type'] );
		$this->assertSame( 0, $step['level'] );
		$this->assertCount( 4, $step['off'] );
		$answers = array( 'fixed', 'fixed', 'fixed' );
		$this->assertSame( Bisect::next( $units, $answers ), Bisect::next( $units, $answers ) );
		$result = Bisect::next( $units, $answers );
		$this->assertSame( 'culprit', $result['type'] );
		$this->assertSame( array( 0, 1, 2 ), array_column( $result['history'], 'step' ) );
	}
}
