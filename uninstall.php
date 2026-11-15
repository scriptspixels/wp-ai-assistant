<?php
/**
 * Uninstall cleanup for Scripts + Pixels AI Assistant.
 *
 * Removes the settings, the saved API key, and the rate-limit transients.
 * Saved inquiries (the sp_brief posts) are kept.
 *
 * @package scriptsandpixels-ai-assistant
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'sp_ai_assistant_settings' );
delete_option( 'sp_ai_assistant_api_key' );

global $wpdb;

$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_sp_ai_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_sp_ai_' ) . '%'
	)
);
