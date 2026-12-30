<?php
/**
 * Removes the plugin's options and cached answers when it is deleted.
 *
 * @package TempMailCheck
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes the plugin's data on the current site.
 *
 * Cached answers in a persistent object cache (Redis, Memcached) are not in the
 * database; they expire on their own within 10 minutes.
 *
 * @return void
 */
function tempmailcheck_uninstall_site() {
	global $wpdb;

	delete_option( 'tempmailcheck_settings' );
	delete_option( 'tempmailcheck_stats' );

	// Cached API answers are transients named tempmailcheck_r_<hash>; there is no API to list transients.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_tempmailcheck_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_tempmailcheck_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $tempmailcheck_site_id ) {
		switch_to_blog( $tempmailcheck_site_id );
		tempmailcheck_uninstall_site();
		restore_current_blog();
	}
} else {
	tempmailcheck_uninstall_site();
}
