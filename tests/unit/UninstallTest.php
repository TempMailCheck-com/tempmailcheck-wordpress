<?php
/**
 * uninstall.php removes options and cached answers.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

class UninstallTest extends TempMailCheck_TestCase {

	private function seed() {
		$this->set_settings();
		TempMailCheck_Stats::record_block( 'cf7' );
		WP_Stub::$options['other_plugin_option'] = 'keep me';
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_uninstall_does_nothing_unless_called_by_wordpress() {
		$this->seed();
		$exit_code = null;
		$output    = array();
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( 'define("ABSPATH", "/"); require ' . var_export( dirname( __DIR__, 2 ) . '/tempmailcheck/uninstall.php', true ) . '; echo "still running";' ), $output, $exit_code );
		$this->assertSame( array(), $output, 'uninstall.php must exit without WP_UNINSTALL_PLUGIN.' );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_uninstall_single_site() {
		$this->seed();
		$GLOBALS['wpdb'] = new WPDB_Stub();
		define( 'WP_UNINSTALL_PLUGIN', 'tempmailcheck/tempmailcheck.php' );

		require dirname( __DIR__, 2 ) . '/tempmailcheck/uninstall.php';

		$this->assertArrayNotHasKey( TempMailCheck_Settings::OPTION, WP_Stub::$options );
		$this->assertArrayNotHasKey( TempMailCheck_Stats::OPTION, WP_Stub::$options );
		$this->assertSame( 'keep me', WP_Stub::$options['other_plugin_option'] );

		$this->assertCount( 1, $GLOBALS['wpdb']->queries );
		$expected = <<<'SQL'
DELETE FROM wp_options WHERE option_name LIKE '\_transient\_tempmailcheck\_%' OR option_name LIKE '\_transient\_timeout\_tempmailcheck\_%'
SQL;
		$this->assertSame( $expected, $GLOBALS['wpdb']->queries[0] );
		$this->assertSame( array(), WP_Stub::$switched );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_uninstall_multisite_cleans_every_site() {
		$this->seed();
		$GLOBALS['wpdb']    = new WPDB_Stub();
		WP_Stub::$multisite = true;
		WP_Stub::$sites     = array( 1, 2, 5 );
		define( 'WP_UNINSTALL_PLUGIN', 'tempmailcheck/tempmailcheck.php' );

		require dirname( __DIR__, 2 ) . '/tempmailcheck/uninstall.php';

		$this->assertSame( array( 1, 2, 5 ), WP_Stub::$switched );
		$this->assertCount( 3, $GLOBALS['wpdb']->queries );
	}

	public function test_transient_prefix_matches_uninstall_pattern() {
		$this->assertStringStartsWith( 'tempmailcheck_', TempMailCheck_API::CACHE_PREFIX );
	}
}
