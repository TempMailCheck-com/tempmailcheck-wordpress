<?php
/**
 * PHPUnit bootstrap: WordPress stubs, then the plugin.
 *
 * @package TempMailCheck\Tests
 */

// phpcs:ignoreFile

require __DIR__ . '/stubs/wordpress.php';
require __DIR__ . '/TestCase.php';

define( 'ABSPATH', __DIR__ . '/' );

require dirname( __DIR__ ) . '/tempmailcheck/tempmailcheck.php';
