<?php
/**
 * Uninstall cleanup for Scripts + Pixels AI Assistant.
 *
 * Removes the settings, the saved API key, and the rate-limit transients.
 * Saved inquiries (the spaia_inquiry posts) are kept.
 *
 * @package scriptsandpixels-ai-assistant
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'sp_ai_assistant_settings' );
delete_option( 'sp_ai_assistant_api_key' );
delete_option( 'sp_ai_assistant_db_version' );

global $wpdb;

$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_spaia_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_spaia_' ) . '%'
	)
);
