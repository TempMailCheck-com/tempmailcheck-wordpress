<?php
/**
 * Counters shown on the settings page.
 *
 * @package TempMailCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Counts refused addresses and checks skipped because the API could not answer.
 *
 * Only counts and the last API error are stored, never email addresses.
 */
class TempMailCheck_Stats {

	/**
	 * Option name.
	 */
	const OPTION = 'tempmailcheck_stats';

	/**
	 * Current counters.
	 *
	 * @return array {
	 *     @type int        $blocked    Addresses refused.
	 *     @type int[]      $contexts   Refused addresses per integration ID.
	 *     @type int        $skipped    Checks skipped because the API could not answer.
	 *     @type int        $since      Unix time the counters started.
	 *     @type array|null $last_error Last API problem: 'message' and 'time'.
	 * }
	 */
	public static function get() {
		$stats = get_option( self::OPTION, array() );
		$stats = is_array( $stats ) ? $stats : array();

		return array(
			'blocked'    => isset( $stats['blocked'] ) ? absint( $stats['blocked'] ) : 0,
			'contexts'   => isset( $stats['contexts'] ) && is_array( $stats['contexts'] ) ? array_map( 'absint', $stats['contexts'] ) : array(),
			'skipped'    => isset( $stats['skipped'] ) ? absint( $stats['skipped'] ) : 0,
			'since'      => isset( $stats['since'] ) ? absint( $stats['since'] ) : 0,
			'last_error' => isset( $stats['last_error'] ) && is_array( $stats['last_error'] ) ? $stats['last_error'] : null,
		);
	}

	/**
	 * Counts a refused address.
	 *
	 * @param string $context Integration ID.
	 * @return void
	 */
	public static function record_block( $context ) {
		$stats   = self::get();
		$context = sanitize_key( $context );

		++$stats['blocked'];
		$stats['contexts'][ $context ] = ( isset( $stats['contexts'][ $context ] ) ? $stats['contexts'][ $context ] : 0 ) + 1;

		self::save( $stats );
	}

	/**
	 * Counts a check skipped because the API could not answer, and remembers why.
	 *
	 * @param WP_Error $error The API error.
	 * @return void
	 */
	public static function record_skip( $error ) {
		$stats = self::get();

		++$stats['skipped'];
		$stats['last_error'] = array(
			'code'    => is_wp_error( $error ) ? sanitize_key( $error->get_error_code() ) : '',
			'message' => is_wp_error( $error ) ? sanitize_text_field( $error->get_error_message() ) : '',
			'time'    => time(),
		);

		self::save( $stats );
	}

	/**
	 * Clears the counters.
	 *
	 * @return void
	 */
	public static function reset() {
		delete_option( self::OPTION );
	}

	/**
	 * Stores the counters (not autoloaded: they are only read on the settings page and when counting).
	 *
	 * @param array $stats Counters.
	 * @return void
	 */
	private static function save( array $stats ) {
		if ( empty( $stats['since'] ) ) {
			$stats['since'] = time();
		}
		update_option( self::OPTION, $stats, false );
	}
}
