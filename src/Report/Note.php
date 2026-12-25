<?php
/**
 * Turns a search result into the stored record, its one-line summary and the plain-text note.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Report;

use Performant\ConflictFinder\Plugins\Inventory;

/**
 * Pure apart from environment(), which reads the site's URL and versions. Nothing is stored here: the Actions
 * component keeps the record (SPEC F5, CORE C8). The note holds no email, path, URL past the host or option value,
 * because a support request is pasted somewhere public.
 *
 * @phpstan-type Entry array{file: string, name: string, version: string, half: ?string}
 * @phpstan-type Names array<string, array{name: string, version: string}>
 */
final class Note {

	private const EMAIL = '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+/';

	/**
	 * The record the Actions component stores for a result that is not a step.
	 *
	 * @param array<string, mixed>                $result    A result of Bisect::next(), with its history.
	 * @param array<string, array<string, mixed>> $inventory Inventory::active().
	 * @return array{type: string, plugins: array<int, Entry>, names: Names, history: array<int, array<string, mixed>>, time: int}
	 */
	public static function record( array $result, array $inventory ): array {
		$history = $result['history'] ?? array();
		$plugins = self::plugins_of( $result, $inventory );
		$files   = array_column( $plugins, 'file' );
		foreach ( $history as $entry ) {
			$files = array_merge( $files, $entry['off'] );
		}
		$names = array();
		foreach ( array_unique( $files ) as $file ) {
			$names[ $file ] = self::describe( $file, $inventory );
		}
		return array(
			'type'    => (string) $result['type'],
			'plugins' => $plugins,
			'names'   => $names,
			'history' => $history,
			'time'    => time(),
		);
	}

	/**
	 * The one line the screen and the note share.
	 *
	 * @param array<string, mixed> $record A record from record(), or a fatal record from the loader.
	 * @return string
	 */
	public static function summary( array $record ): string {
		$names   = $record['names'] ?? array();
		$plugins = $record['plugins'] ?? array();
		switch ( $record['type'] ) {
			case 'culprit':
				return sprintf(
					/* translators: %s: the plugin's name and version. */
					__( 'Found it: %s.', 'performant-plugin-conflict-finder' ),
					self::labels( $plugins, $names )
				);
			case 'group':
				return sprintf(
					/* translators: %s: the plugins' names and versions, comma-separated. */
					__( 'These plugins depend on each other and could only be tested together: %s.', 'performant-plugin-conflict-finder' ),
					self::labels( $plugins, $names )
				);
			case 'needs_two':
				return sprintf(
					/* translators: 1: the names of one half, 2: the names of the other half. */
					__( 'Needs two plugins together: the problem stays with either half switched off. One of: %1$s. And one of: %2$s.', 'performant-plugin-conflict-finder' ),
					self::labels( $plugins, $names, 'a' ),
					self::labels( $plugins, $names, 'b' )
				);
			case 'not_a_plugin':
				return __( 'Not a plugin: the problem remains with every optional plugin off. Likely causes: the theme, WordPress core, the server, a plugin you kept on, or a must-use plugin.', 'performant-plugin-conflict-finder' );
			case 'nothing_to_test':
				return __( 'Nothing to test: no optional plugin is active.', 'performant-plugin-conflict-finder' );
			case 'fatal':
				return self::fatal_summary( $record );
			default:
				return '';
		}
	}

	/**
	 * The site, WordPress, PHP and this plugin's versions.
	 *
	 * @return array{site: string, wp: string, php: string, plugin: string, multisite: bool}
	 */
	public static function environment(): array {
		$parts = wp_parse_url( home_url() );
		$parts = is_array( $parts ) ? $parts : array();
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		return array(
			'site'      => ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . $port,
			'wp'        => (string) get_bloginfo( 'version' ),
			'php'       => PHP_VERSION,
			'plugin'    => PERFCONFLICT_VERSION,
			'multisite' => is_multisite(),
		);
	}

	/**
	 * The plain-text note a tester pastes into a support request.
	 *
	 * @param array<string, mixed> $record      A record from record(), or a fatal record.
	 * @param array<string, mixed> $environment environment().
	 * @return string
	 */
	public static function text( array $record, array $environment ): string {
		$names = $record['names'] ?? array();
		$lines = array(
			__( 'Performant Plugin Conflict Finder result', 'performant-plugin-conflict-finder' ),
			/* translators: %s: the site's scheme and host. */
			sprintf( __( 'Site: %s', 'performant-plugin-conflict-finder' ), $environment['site'] ),
			sprintf(
				/* translators: 1: WordPress version, 2: PHP version, 3: this plugin's version, 4: ", multisite" or nothing. */
				__( 'WordPress %1$s, PHP %2$s, Performant Plugin Conflict Finder %3$s%4$s', 'performant-plugin-conflict-finder' ),
				$environment['wp'],
				$environment['php'],
				$environment['plugin'],
				$environment['multisite'] ? __( ', multisite', 'performant-plugin-conflict-finder' ) : ''
			),
			/* translators: %s: the time the result was recorded, Y-m-d H:i. */
			sprintf( __( 'Date: %s', 'performant-plugin-conflict-finder' ), wp_date( 'Y-m-d H:i', (int) $record['time'] ) ),
			/* translators: %s: the one-line result. */
			sprintf( __( 'Result: %s', 'performant-plugin-conflict-finder' ), self::clean( self::summary( $record ) ) ),
			__( 'Steps:', 'performant-plugin-conflict-finder' ),
		);
		foreach ( self::steps( $record['history'] ?? array(), $names ) as $line ) {
			$lines[] = $line;
		}
		$lines[] = __( 'Nothing on the site was changed.', 'performant-plugin-conflict-finder' );
		return implode( "\n", $lines );
	}

	/**
	 * The plugins of a result, each with its name, version and half (for needs_two).
	 *
	 * @param array<string, mixed>                $result    The result.
	 * @param array<string, array<string, mixed>> $inventory Inventory::active().
	 * @return array<int, Entry>
	 */
	private static function plugins_of( array $result, array $inventory ): array {
		switch ( $result['type'] ) {
			case 'culprit':
				return array( self::entry( (string) $result['plugin'], null, $inventory ) );
			case 'group':
				return self::entries( $result['plugins'], null, $inventory );
			case 'needs_two':
				return array_merge(
					self::entries( $result['a'], 'a', $inventory ),
					self::entries( $result['b'], 'b', $inventory )
				);
			default:
				return array();
		}
	}

	/**
	 * Entries for several plugin files, all with the same half.
	 *
	 * @param string[]                            $files     Plugin files.
	 * @param string|null                         $half      'a', 'b' or null.
	 * @param array<string, array<string, mixed>> $inventory The inventory.
	 * @return array<int, Entry>
	 */
	private static function entries( array $files, ?string $half, array $inventory ): array {
		return array_map(
			static fn ( string $file ): array => self::entry( $file, $half, $inventory ),
			$files
		);
	}

	/**
	 * One plugin's entry.
	 *
	 * @param string                              $file      The plugin file.
	 * @param string|null                         $half      'a', 'b' or null.
	 * @param array<string, array<string, mixed>> $inventory The inventory.
	 * @return Entry
	 */
	private static function entry( string $file, ?string $half, array $inventory ): array {
		$described = self::describe( $file, $inventory );
		return array(
			'file'    => $file,
			'name'    => $described['name'],
			'version' => $described['version'],
			'half'    => $half,
		);
	}

	/**
	 * Name and version from the inventory; a file the inventory lacks is named by the file itself.
	 *
	 * @param string                              $file      The plugin file.
	 * @param array<string, array<string, mixed>> $inventory The inventory.
	 * @return array{name: string, version: string}
	 */
	private static function describe( string $file, array $inventory ): array {
		if ( ! isset( $inventory[ $file ] ) ) {
			return array(
				'name'    => $file,
				'version' => '',
			);
		}
		return array(
			'name'    => (string) $inventory[ $file ]['name'],
			'version' => (string) $inventory[ $file ]['version'],
		);
	}

	/**
	 * The names of the plugins in one half (or all of them), comma-separated.
	 *
	 * @param array<int, Entry>          $plugins The record's plugins.
	 * @param Names|array<string, mixed> $names   The record's names.
	 * @param string|null                $half    'a' or 'b'; null for every plugin.
	 * @return string
	 */
	private static function labels( array $plugins, array $names, ?string $half = null ): string {
		$labels = array();
		foreach ( $plugins as $plugin ) {
			if ( null === $half || $plugin['half'] === $half ) {
				$labels[] = self::label( $plugin['file'], $names );
			}
		}
		return implode( ', ', $labels );
	}

	/**
	 * "Name version" for a file. A file the inventory lacks gives its folder, never its path.
	 *
	 * @param string                     $file  The plugin file.
	 * @param Names|array<string, mixed> $names The record's names.
	 * @return string
	 */
	private static function label( string $file, array $names ): string {
		$entry   = $names[ $file ] ?? array();
		$name    = (string) ( $entry['name'] ?? '' );
		$version = (string) ( $entry['version'] ?? '' );
		if ( '' === $name || $name === $file ) {
			return Inventory::slug_of( $file );
		}
		return trim( $name . ' ' . $version );
	}

	/**
	 * The fatal line: the plugin's folder when the loader knew it.
	 *
	 * @param array<string, mixed> $record A fatal record.
	 * @return string
	 */
	private static function fatal_summary( array $record ): string {
		if ( empty( $record['plugin'] ) ) {
			return __( 'A fatal error ended the test.', 'performant-plugin-conflict-finder' );
		}
		return sprintf(
			/* translators: %s: the plugin's folder name. */
			__( 'A fatal error ended the test (in %s).', 'performant-plugin-conflict-finder' ),
			Inventory::slug_of( (string) $record['plugin'] )
		);
	}

	/**
	 * The steps, ascending by step number.
	 *
	 * @param array<int, array<string, mixed>> $history The history.
	 * @param Names|array<string, mixed>       $names   The record's names.
	 * @return string[]
	 */
	private static function steps( array $history, array $names ): array {
		usort( $history, static fn ( array $a, array $b ): int => $a['step'] <=> $b['step'] );
		return array_map( static fn ( array $entry ): string => self::step_line( $entry, $names ), $history );
	}

	/**
	 * One step: what was switched off, and the answer.
	 *
	 * @param array<string, mixed>       $entry A history entry.
	 * @param Names|array<string, mixed> $names The record's names.
	 * @return string
	 */
	private static function step_line( array $entry, array $names ): string {
		if ( 0 === $entry['step'] ) {
			$off = sprintf(
				/* translators: %d: how many optional plugins were switched off. */
				__( 'all optional plugins (%d)', 'performant-plugin-conflict-finder' ),
				count( $entry['off'] )
			);
		} else {
			$off = implode(
				', ',
				array_map(
					fn ( string $file ): string => self::clean( self::label( $file, $names ) ),
					$entry['off']
				)
			);
		}
		$answer = 'fixed' === $entry['answer'] ? __( 'Fixed', 'performant-plugin-conflict-finder' ) : __( 'Still broken', 'performant-plugin-conflict-finder' );
		return sprintf(
			/* translators: 1: the step number, 2: what was switched off, 3: the answer. */
			__( '%1$d. Off: %2$s. Answer: %3$s', 'performant-plugin-conflict-finder' ),
			$entry['step'],
			$off,
			$answer
		);
	}

	/**
	 * Strips markup and replaces any email address, so a plugin's name can't put one in the note.
	 *
	 * @param string $text The text.
	 * @return string
	 */
	private static function clean( string $text ): string {
		return (string) preg_replace( self::EMAIL, '[email]', wp_strip_all_tags( $text ) );
	}
}
