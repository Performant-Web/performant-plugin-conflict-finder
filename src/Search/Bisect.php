<?php
/**
 * The search in halves: from the units and the answers so far, the next step or the result.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Search;

/**
 * Pure: no WordPress calls, no storage. The answers are replayed from the start every time (SPEC F2, F3, §6.8).
 */
final class Bisect {

	/**
	 * What to do next.
	 *
	 * Step 0 is the baseline (all units off). Each later level asks up to two questions: switch off the first
	 * half of the suspects, and only if that stays broken, the second half.
	 *
	 * @phpstan-param list<list<string>>     $units
	 * @phpstan-param list<'broken'|'fixed'> $answers
	 *
	 * @param array $units   Plugin files, grouped: a unit of several plugins can't be split.
	 * @param array $answers The answers so far, in order.
	 * @return array<string, mixed> A step, or a result; results carry `history`.
	 */
	public static function next( array $units, array $answers ): array {
		if ( array() === $units ) {
			return array(
				'type'    => 'nothing_to_test',
				'history' => array(),
			);
		}

		$history = array();
		$asked   = 0;

		$ask  = static function ( array $off ) use ( &$asked, &$history, $answers ): ?string {
			if ( ! isset( $answers[ $asked ] ) ) {
				return null;
			}
			$answer    = $answers[ $asked ];
			$history[] = array(
				'step'   => $asked,
				'off'    => $off,
				'answer' => $answer,
			);
			++$asked;
			return $answer;
		};
		$done = static function ( array $result ) use ( &$history ): array {
			return $result + array( 'history' => $history );
		};

		$answer = $ask( self::files( $units ) );
		if ( null === $answer ) {
			return self::step( self::files( $units ), 0, 1 );
		}
		if ( 'broken' === $answer ) {
			return $done( array( 'type' => 'not_a_plugin' ) );
		}

		$suspects = $units;
		$level    = 1;
		while ( true ) {
			if ( 1 === count( $suspects ) ) {
				return $done(
					1 === count( $suspects[0] )
						? array(
							'type'   => 'culprit',
							'plugin' => $suspects[0][0],
						)
						: array(
							'type'    => 'group',
							'plugins' => $suspects[0],
						)
				);
			}

			$half   = (int) ceil( count( $suspects ) / 2 );
			$first  = array_slice( $suspects, 0, $half );
			$second = array_slice( $suspects, $half );

			$answer = $ask( self::files( $first ) );
			if ( null === $answer ) {
				return self::step( self::files( $first ), $level, 1 );
			}
			if ( 'fixed' === $answer ) {
				$suspects = $first;
				++$level;
				continue;
			}

			$answer = $ask( self::files( $second ) );
			if ( null === $answer ) {
				return self::step( self::files( $second ), $level, 2 );
			}
			if ( 'fixed' === $answer ) {
				$suspects = $second;
				++$level;
				continue;
			}

			return $done(
				array(
					'type' => 'needs_two',
					'a'    => self::files( $first ),
					'b'    => self::files( $second ),
				)
			);
		}
	}

	/**
	 * A step to show.
	 *
	 * @param string[] $off      Plugin files to switch off.
	 * @param int      $level    The level; 0 is the baseline.
	 * @param int      $question 1 or 2.
	 * @return array<string, mixed>
	 */
	private static function step( array $off, int $level, int $question ): array {
		return array(
			'type'     => 'step',
			'off'      => $off,
			'level'    => $level,
			'question' => $question,
		);
	}

	/**
	 * The plugin files of some units, in order.
	 *
	 * @phpstan-param list<list<string>> $units
	 *
	 * @param array $units Units.
	 * @return string[]
	 */
	private static function files( array $units ): array {
		return array_merge( ...$units );
	}
}
