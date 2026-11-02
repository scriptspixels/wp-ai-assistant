<?php
/**
 * Notification email for new briefs.
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brief notification mailer.
 */
class SP_AI_Assistant_Mailer {

	/**
	 * Email a saved inquiry to the notify address and record whether it went out.
	 *
	 * @param int $post_id Brief ID.
	 * @return bool
	 */
	public static function send_brief( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}

		$ref     = SP_AI_Assistant_Briefs::ref( $post_id );
		$project = get_post_meta( $post_id, '_sp_project', true );
		$name    = SP_AI_Assistant_Briefs::contact_name( $post_id );
		$email   = get_post_meta( $post_id, '_sp_contact_email', true );

		$subject = sprintf(
			/* translators: 1: site title, 2: inquiry reference, 3: inquiry subject. */
			__( '[%1$s] New inquiry %2$s: %3$s', 'sp-ai-assistant' ),
			SP_AI_Assistant_Config::site_name(),
			$ref,
			$project ? $project : __( 'Inquiry', 'sp-ai-assistant' )
		);

		$headers = array();
		if ( is_email( $email ) ) {
			// Header-unsafe characters are removed so the name can't add headers or recipients.
			$reply_name = trim( preg_replace( '/[\s<>",;:]+/', ' ', (string) $name ) );
			$headers[]  = 'Reply-To: ' . ( $reply_name ? $reply_name . ' <' . $email . '>' : $email );
		}

		$sent = wp_mail( SP_AI_Assistant_Config::notify_email(), $subject, self::body( $post ), $headers );
		update_post_meta( $post_id, '_sp_email_status', $sent ? 'sent' : 'failed' );

		return $sent;
	}

	/**
	 * Plain-text body: fields, admin link, then the summary and transcript stored as the post content.
	 *
	 * @param WP_Post $post Brief.
	 * @return string
	 */
	private static function body( $post ) {
		$topics = SP_AI_Assistant_Briefs::topics();
		$topic  = get_post_meta( $post->ID, '_sp_topic', true );

		$fields = array(
			__( 'Ref', 'sp-ai-assistant' )          => SP_AI_Assistant_Briefs::ref( $post->ID ),
			__( 'Topic', 'sp-ai-assistant' )        => $topics[ $topic ] ?? '',
			__( 'Subject', 'sp-ai-assistant' )      => get_post_meta( $post->ID, '_sp_project', true ),
			__( 'First name', 'sp-ai-assistant' )   => get_post_meta( $post->ID, '_sp_contact_first_name', true ),
			__( 'Last name', 'sp-ai-assistant' )    => get_post_meta( $post->ID, '_sp_contact_last_name', true ),
			__( 'Email', 'sp-ai-assistant' )        => get_post_meta( $post->ID, '_sp_contact_email', true ),
			__( 'Company', 'sp-ai-assistant' )      => get_post_meta( $post->ID, '_sp_company', true ),
			__( 'Platform', 'sp-ai-assistant' )     => get_post_meta( $post->ID, '_sp_platform', true ),
			__( 'Direction', 'sp-ai-assistant' )    => get_post_meta( $post->ID, '_sp_direction', true ),
			__( 'Integrations', 'sp-ai-assistant' ) => get_post_meta( $post->ID, '_sp_integrations', true ),
			__( 'Timeline', 'sp-ai-assistant' )     => get_post_meta( $post->ID, '_sp_timeline', true ),
			__( 'Budget', 'sp-ai-assistant' )       => get_post_meta( $post->ID, '_sp_budget', true ),
		);

		$lines = array();
		foreach ( $fields as $label => $value ) {
			if ( '' !== (string) $value ) {
				$lines[] = $label . ': ' . $value;
			}
		}

		$lines[] = '';
		$lines[] = __( 'View in admin:', 'sp-ai-assistant' ) . ' ' . admin_url( 'post.php?post=' . $post->ID . '&action=edit' );
		$lines[] = '';
		$lines[] = $post->post_content;

		return implode( "\n", $lines );
	}
}
