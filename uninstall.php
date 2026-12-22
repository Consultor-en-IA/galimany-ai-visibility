<?php
/**
 * Uninstall handler for Galimany AI Visibility.
 *
 * Removes plugin options, cron jobs, analytics tables, and managed robots.txt markers
 * when deleted from WordPress Admin. Supports Multisite.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

function gav_uninstall_site() {
	global $wpdb;

	wp_clear_scheduled_hook( 'gav_cleanup_logs' );
	wp_clear_scheduled_hook( 'gav_flush_indexnow_queue' );

	foreach ( array( 'gav_settings', 'gav_db_version', 'gav_indexnow_queue' ) as $option ) {
		delete_option( $option );
	}

	foreach ( array( 'gav_ai_bot_hits', 'gav_ai_referrals' ) as $table ) {
		$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $table ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}

function gav_uninstall_robots() {
	$path = trailingslashit( ABSPATH ) . 'robots.txt';
	if ( ! file_exists( $path ) || ! is_readable( $path ) || ! is_writable( $path ) ) {
		return;
	}
	$existing = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( false === $existing ) {
		return;
	}
	$pattern = '/\n?' . preg_quote( '# BEGIN Galimany AI Visibility', '/' ) . '.*?' . preg_quote( '# END Galimany AI Visibility', '/' ) . '\s*/s';
	$clean   = trim( (string) preg_replace( $pattern, '', $existing ) );
	if ( $clean !== trim( $existing ) ) {
		$final = '' !== $clean ? $clean . "\n" : '';
		file_put_contents( $path, $final, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}
}

if ( is_multisite() ) {
	$gav_sites = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( (array) $gav_sites as $gav_blog_id ) {
		switch_to_blog( (int) $gav_blog_id );
		gav_uninstall_site();
		restore_current_blog();
	}
	gav_uninstall_robots();
} else {
	gav_uninstall_site();
	gav_uninstall_robots();
}
