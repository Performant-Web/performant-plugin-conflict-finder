<?php
/**
 * Covers the stored result, its one-line summary and the plain-text note (SPEC F5, §12).
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Report;

use Performant\ConflictFinder\Report\Note;
use PHPUnit\Framework\TestCase;

/**
 * The note must never hold an email, a path, a URL past the host, or an option value.
 */
class NoteTest extends TestCase {

	private const TIME = 1767225600;

	/**
	 * Three active plugins: Alpha, Beta and Gamma.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function inventory(): array {
		return array(
			'a/a.php' => array(
				'name'     => 'Alpha',
				'version'  => '1.0',
				'requires' => array(),
				'network'  => false,
				'self'     => false,
			),
			'b/b.php' => array(
				'name'     => 'Beta',
				'version'  => '2.1',
				'requires' => array(),
				'network'  => false,
				'self'     => false,
			),
			'c/c.php' => array(
				'name'     => 'Gamma',
				'version'  => '1.0',
				'requires' => array(),
				'network'  => false,
				'self'     => false,
			),
		);
	}

	/**
	 * A fixed environment, so the note can be compared exactly.
	 *
	 * @return array<string, mixed>
	 */
	private function environment(): array {
		return array(
			'site'      => 'http://example.org',
			'wp'        => '6.9',
			'php'       => '8.3',
			'plugin'    => '0.1.0',
			'multisite' => false,
		);
	}

	/**
	 * Three steps, given out of order: the note must still list them ascending.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function history(): array {
		return array(
			array(
				'step'   => 2,
				'off'    => array( 'a/a.php' ),
				'answer' => 'fixed',
			),
			array(
				'step'   => 0,
				'off'    => array( 'a/a.php', 'b/b.php', 'c/c.php' ),
				'answer' => 'fixed',
			),
			array(
				'step'   => 1,
				'off'    => array( 'b/b.php', 'c/c.php' ),
				'answer' => 'broken',
			),
		);
	}

	/**
	 * A culprit record built the way the Actions component builds it.
	 *
	 * @return array<string, mixed>
	 */
	private function culprit_record(): array {
		return Note::record(
			array(
				'type'    => 'culprit',
				'plugin'  => 'a/a.php',
				'history' => $this->history(),
			),
			$this->inventory()
		);
	}

	public function test_record_culprit_holds_the_one_plugin_without_a_half(): void {
		$record = $this->culprit_record();
		$this->assertSame( 'culprit', $record['type'] );
		$this->assertSame(
			array(
				array(
					'file'    => 'a/a.php',
					'name'    => 'Alpha',
					'version' => '1.0',
					'half'    => null,
				),
			),
			$record['plugins']
		);
		$this->assertSame( $this->history(), $record['history'] );
		$this->assertIsInt( $record['time'] );
	}

	public function test_record_names_every_file_in_plugins_and_history(): void {
		$this->assertSame(
			array(
				'a/a.php' => array(
					'name'    => 'Alpha',
					'version' => '1.0',
				),
				'b/b.php' => array(
					'name'    => 'Beta',
					'version' => '2.1',
				),
				'c/c.php' => array(
					'name'    => 'Gamma',
					'version' => '1.0',
				),
			),
			$this->culprit_record()['names']
		);
	}

	public function test_record_group_holds_its_plugins(): void {
		$record = Note::record(
			array(
				'type'    => 'group',
				'plugins' => array( 'a/a.php', 'b/b.php' ),
				'history' => array(),
			),
			$this->inventory()
		);
		$this->assertSame( 'group', $record['type'] );
		$this->assertSame(
			array(
				array(
					'file'    => 'a/a.php',
					'name'    => 'Alpha',
					'version' => '1.0',
					'half'    => null,
				),
				array(
					'file'    => 'b/b.php',
					'name'    => 'Beta',
					'version' => '2.1',
					'half'    => null,
				),
			),
			$record['plugins']
		);
	}

	public function test_record_needs_two_marks_each_half(): void {
		$record = Note::record(
			array(
				'type'    => 'needs_two',
				'a'       => array( 'a/a.php' ),
				'b'       => array( 'b/b.php' ),
				'history' => array(),
			),
			$this->inventory()
		);
		$this->assertSame( 'needs_two', $record['type'] );
		$this->assertSame(
			array(
				array(
					'file'    => 'a/a.php',
					'name'    => 'Alpha',
					'version' => '1.0',
					'half'    => 'a',
				),
				array(
					'file'    => 'b/b.php',
					'name'    => 'Beta',
					'version' => '2.1',
					'half'    => 'b',
				),
			),
			$record['plugins']
		);
	}

	public function test_record_not_a_plugin_and_nothing_to_test_have_no_plugins(): void {
		foreach ( array( 'not_a_plugin', 'nothing_to_test' ) as $type ) {
			$record = Note::record(
				array(
					'type'    => $type,
					'history' => array(),
				),
				$this->inventory()
			);
			$this->assertSame( $type, $record['type'] );
			$this->assertSame( array(), $record['plugins'] );
		}
	}

	public function test_record_names_a_file_missing_from_the_inventory_as_the_file(): void {
		$record = Note::record(
			array(
				'type'    => 'culprit',
				'plugin'  => 'gone/gone.php',
				'history' => array(),
			),
			$this->inventory()
		);
		$this->assertSame( 'gone/gone.php', $record['plugins'][0]['name'] );
		$this->assertSame( '', $record['plugins'][0]['version'] );
		$this->assertSame(
			array(
				'name'    => 'gone/gone.php',
				'version' => '',
			),
			$record['names']['gone/gone.php']
		);
	}

	public function test_summary_gives_the_line_for_each_result_type(): void {
		$inventory = $this->inventory();
		$cases     = array(
			'culprit'         => array(
				array(
					'type'   => 'culprit',
					'plugin' => 'a/a.php',
				),
				'Found it: Alpha 1.0.',
			),
			'group'           => array(
				array(
					'type'    => 'group',
					'plugins' => array( 'a/a.php', 'b/b.php' ),
				),
				'These plugins depend on each other and could only be tested together: Alpha 1.0, Beta 2.1.',
			),
			'needs_two'       => array(
				array(
					'type' => 'needs_two',
					'a'    => array( 'a/a.php' ),
					'b'    => array( 'b/b.php' ),
				),
				'Needs two plugins together: the problem stays with either half switched off. One of: Alpha 1.0. And one of: Beta 2.1.',
			),
			'not_a_plugin'    => array(
				array( 'type' => 'not_a_plugin' ),
				'Not a plugin: the problem remains with every optional plugin off. Likely causes: the theme, WordPress core, the server, a plugin you kept on, or a must-use plugin.',
			),
			'nothing_to_test' => array(
				array( 'type' => 'nothing_to_test' ),
				'Nothing to test: no optional plugin is active.',
			),
		);
		foreach ( $cases as $type => $case ) {
			$record = Note::record( $case[0] + array( 'history' => array() ), $inventory );
			$this->assertSame( $case[1], Note::summary( $record ), $type );
		}
	}

	public function test_summary_of_a_fatal_with_and_without_its_plugin(): void {
		$with    = array(
			'type'    => 'fatal',
			'file'    => 'f/f.php',
			'plugin'  => 'f',
			'time'    => self::TIME,
			'history' => array(),
		);
		$without = array(
			'type'    => 'fatal',
			'file'    => 'f/f.php',
			'plugin'  => null,
			'time'    => self::TIME,
			'history' => array(),
		);
		$this->assertSame( 'A fatal error ended the test (in f).', Note::summary( $with ) );
		$this->assertSame( 'A fatal error ended the test.', Note::summary( $without ) );
	}

	public function test_environment_site_is_scheme_and_host_only(): void {
		$this->assertSame( 'http://example.org', Note::environment()['site'] );
	}

	public function test_environment_keeps_a_port_and_drops_the_path(): void {
		$filter = static fn () => 'https://example.org:8443/blog/';
		add_filter( 'home_url', $filter );

		$site = Note::environment()['site'];
		remove_filter( 'home_url', $filter );
		$this->assertSame( 'https://example.org:8443', $site );
	}

	public function test_environment_names_wordpress_php_and_plugin_versions(): void {
		$env = Note::environment();
		$this->assertSame( get_bloginfo( 'version' ), $env['wp'] );
		$this->assertSame( PHP_VERSION, $env['php'] );
		$this->assertSame( PERFCONFLICT_VERSION, $env['plugin'] );
		$this->assertSame( is_multisite(), $env['multisite'] );
	}

	public function test_culprit_note_has_the_headings_steps_and_closing_line_in_order(): void {
		$record         = $this->culprit_record();
		$record['time'] = self::TIME;
		$note           = Note::text( $record, $this->environment() );
		$date           = wp_date( 'Y-m-d H:i', self::TIME );
		$this->assertSame(
			implode(
				"\n",
				array(
					'Performant Plugin Conflict Finder result',
					'Site: http://example.org',
					'WordPress 6.9, PHP 8.3, Performant Plugin Conflict Finder 0.1.0',
					"Date: $date",
					'Result: Found it: Alpha 1.0.',
					'Steps:',
					'0. Off: all optional plugins (3). Answer: Fixed',
					'1. Off: Beta 2.1, Gamma 1.0. Answer: Still broken',
					'2. Off: Alpha 1.0. Answer: Fixed',
					'Nothing on the site was changed.',
				)
			),
			$note
		);
	}

	public function test_multisite_adds_its_mark_to_the_version_line(): void {
		$env              = $this->environment();
		$env['multisite'] = true;
		$this->assertStringContainsString(
			'Performant Plugin Conflict Finder 0.1.0, multisite',
			Note::text( $this->culprit_record(), $env )
		);
	}

	public function test_note_holds_no_email_path_url_past_host_or_option_value(): void {
		$inventory                    = $this->inventory();
		$inventory['a/a.php']['name'] = 'Alpha me@example.com';
		$record                       = Note::record(
			array(
				'type'    => 'culprit',
				'plugin'  => 'a/a.php',
				'history' => $this->history(),
			),
			$inventory
		);
		update_option( 'perfconflict_secret', 'SECRET-VALUE-123' );
		$note = Note::text( $record, $this->environment() );
		delete_option( 'perfconflict_secret' );

		$this->assertStringNotContainsString( '@', $note );
		$this->assertStringContainsString( 'Alpha [email] 1.0', $note );
		$this->assertMatchesRegularExpression( '#^Site: https?://[^/\s]+$#m', $note );
		$this->assertStringNotContainsString( 'wp-content', $note );
		$this->assertStringNotContainsString( 'SECRET-VALUE-123', $note );
		$this->assertStringNotContainsString( '.php', $note );
	}

	public function test_fatal_note_names_the_plugin_folder_and_not_its_file(): void {
		$record = array(
			'type'    => 'fatal',
			'file'    => 'perfconflict-fixture-fatal/perfconflict-fixture-fatal.php',
			'plugin'  => 'perfconflict-fixture-fatal',
			'time'    => self::TIME,
			'history' => array(
				array(
					'step'   => 1,
					'off'    => array( 'perfconflict-fixture-fatal/perfconflict-fixture-fatal.php' ),
					'answer' => 'broken',
				),
			),
		);
		$note   = Note::text( $record, $this->environment() );

		$this->assertStringContainsString( 'Result: A fatal error ended the test (in perfconflict-fixture-fatal).', $note );
		$this->assertStringContainsString( '1. Off: perfconflict-fixture-fatal. Answer: Still broken', $note );
		$this->assertStringNotContainsString( 'perfconflict-fixture-fatal.php', $note );
	}
}
