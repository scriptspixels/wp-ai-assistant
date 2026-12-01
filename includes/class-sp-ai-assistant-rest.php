<?php
/**
 * REST routes for the assistant frontend.
 *
 * Routes are public (no login, no nonce: the homepage is page-cached) and rely on strict input
 * validation instead.
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller.
 */
class SP_AI_Assistant_Rest {

	const NAMESPACE = 'sp-ai-assistant/v1';

	const BRIEF_FIELDS = array( 'project', 'platform', 'direction', 'integrations', 'timeline', 'budget', 'company', 'summary' );

	const FIELD_MAX   = 500;
	const SUMMARY_MAX = 2000;

	const HISTORY_ITEMS     = 24;
	const HISTORY_ITEM_MAX  = 2000;
	const HISTORY_TOTAL_MAX = 24000;

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/message',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'message' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * One assistant turn.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function message( WP_REST_Request $request ) {
		$origin = self::check_origin();
		if ( is_wp_error( $origin ) ) {
			return $origin;
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) || ! is_string( $params['message'] ?? null ) ) {
			return self::error( 'sp_ai_invalid_request', __( 'Invalid request.', 'scriptsandpixels-ai-assistant' ), 400 );
		}

		$raw_message = trim( $params['message'] );
		if ( '' === $raw_message || mb_strlen( $raw_message ) > self::HISTORY_ITEM_MAX ) {
			return self::error( 'sp_ai_invalid_request', __( 'Messages must be 1–2,000 characters.', 'scriptsandpixels-ai-assistant' ), 400 );
		}
		$message = self::clean_text( $raw_message, self::HISTORY_ITEM_MAX, true );
		if ( '' === $message ) {
			return self::error( 'sp_ai_invalid_request', __( 'Invalid request.', 'scriptsandpixels-ai-assistant' ), 400 );
		}

		$state    = is_array( $params['state'] ?? null ) ? $params['state'] : array();
		$messages = self::sanitize_messages( $state['messages'] ?? array() );

		// The frontend has normally appended the new message already; add it only if it hasn't.
		$last = end( $messages );
		if ( ! $last || 'user' !== $last['role'] || $last['text'] !== $message ) {
			$messages[] = array(
				'role' => 'user',
				'text' => $message,
			);
		}

		if ( ! SP_AI_Assistant_Limiter::allow_message() ) {
			return self::error( 'sp_ai_rate_limited', __( 'You have sent a lot of messages. Please try again later.', 'scriptsandpixels-ai-assistant' ), 429 );
		}

		$reply = SP_AI_Assistant_Chat::reply(
			$message,
			array(
				'topic'    => self::sanitize_topic( $state['topic'] ?? null ),
				'step'     => self::sanitize_step( $state['step'] ?? null ),
				'brief'    => self::sanitize_brief( $state['brief'] ?? array() ),
				'messages' => $messages,
			)
		);

		return is_wp_error( $reply ) ? $reply : rest_ensure_response( $reply );
	}

	/**
	 * Save a confirmed brief and email it. Retrying with the same submissionId returns the same ref.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function submit( WP_REST_Request $request ) {
		$origin = self::check_origin();
		if ( is_wp_error( $origin ) ) {
			return $origin;
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			return self::error( 'sp_ai_invalid_request', __( 'Invalid request.', 'scriptsandpixels-ai-assistant' ), 400 );
		}

		$submission_id = self::sanitize_submission_id( $params['submissionId'] ?? '' );
		if ( '' === $submission_id ) {
			return self::error( 'sp_ai_invalid_brief', __( 'Missing submission ID.', 'scriptsandpixels-ai-assistant' ), 422 );
		}

		$existing = SP_AI_Assistant_Briefs::find_by_submission_id( $submission_id );
		if ( $existing ) {
			return rest_ensure_response( array( 'ref' => SP_AI_Assistant_Briefs::ref( $existing ) ) );
		}

		$brief = self::sanitize_brief( $params['brief'] ?? array() );
		if ( '' === $brief['contact']['email'] ) {
			return self::error( 'sp_ai_invalid_brief', __( 'A valid email address is required.', 'scriptsandpixels-ai-assistant' ), 422 );
		}

		if ( ! SP_AI_Assistant_Limiter::allow_submit() ) {
			return self::error( 'sp_ai_rate_limited', __( 'You have sent several inquiries recently. Please try again later.', 'scriptsandpixels-ai-assistant' ), 429 );
		}

		$state    = is_array( $params['state'] ?? null ) ? $params['state'] : array();
		$topic    = self::sanitize_topic( $state['topic'] ?? null );
		$messages = self::sanitize_messages( $state['messages'] ?? array() );

		$post_id = SP_AI_Assistant_Briefs::create( $brief, $topic, $messages, $submission_id );
		if ( ! $post_id ) {
			return self::error( 'sp_ai_save_failed', __( 'Your inquiry could not be saved.', 'scriptsandpixels-ai-assistant' ), 500 );
		}

		SP_AI_Assistant_Mailer::send_brief( $post_id );

		/**
		 * After a confirmed inquiry is saved and the notification email was attempted
		 * (_sp_email_status is sent or failed). Not fired again for a retried submission.
		 *
		 * @param int         $post_id  Inquiry (spaia_inquiry) post ID.
		 * @param array       $brief    Sanitized brief, see sanitize_brief().
		 * @param string|null $topic    Topic key.
		 * @param array       $messages Sanitized transcript: [ { role, text } ].
		 */
		do_action( 'sp_ai_assistant_inquiry_saved', $post_id, $brief, $topic, $messages );

		return rest_ensure_response( array( 'ref' => SP_AI_Assistant_Briefs::ref( $post_id ) ) );
	}

	/**
	 * Known brief keys only, plain text, length-capped. Invalid emails become empty.
	 *
	 * @param mixed $raw Brief from the request.
	 * @return array
	 */
	public static function sanitize_brief( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$brief = array();
		foreach ( self::BRIEF_FIELDS as $key ) {
			$max           = 'summary' === $key ? self::SUMMARY_MAX : self::FIELD_MAX;
			$brief[ $key ] = self::clean_text( $raw[ $key ] ?? '', $max, 'summary' === $key );
		}

		$contact = is_array( $raw['contact'] ?? null ) ? $raw['contact'] : array();
		$email   = sanitize_email( self::clean_text( $contact['email'] ?? '', 254 ) );
		$first   = self::clean_text( $contact['firstName'] ?? '', 100 );
		$last    = self::clean_text( $contact['lastName'] ?? '', 100 );
		if ( '' === $first && '' === $last ) {
			list( $first, $last ) = self::split_name( self::clean_text( $contact['name'] ?? '', 200 ) );
		}

		$brief['contact'] = array(
			'first_name' => $first,
			'last_name'  => $last,
			'email'      => is_email( $email ) ? $email : '',
		);

		return $brief;
	}

	/**
	 * Split a full name: the first word is the first name, the rest is the last name.
	 *
	 * @param string $name Full name.
	 * @return array [ first, last ]
	 */
	public static function split_name( $name ) {
		$parts = preg_split( '/\s+/u', trim( $name ), 2, PREG_SPLIT_NO_EMPTY );
		return array( mb_substr( $parts[0] ?? '', 0, 100 ), mb_substr( $parts[1] ?? '', 0, 100 ) );
	}

	/**
	 * Last user/assistant messages as { role, text }, capped per item and in total.
	 *
	 * @param mixed $raw Messages from the request.
	 * @return array
	 */
	public static function sanitize_messages( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$messages = array();
		foreach ( array_slice( $raw, -self::HISTORY_ITEMS ) as $item ) {
			$role = is_array( $item ) ? ( $item['role'] ?? '' ) : '';
			if ( 'user' !== $role && 'assistant' !== $role ) {
				continue;
			}
			$text = self::clean_text( $item['text'] ?? '', self::HISTORY_ITEM_MAX, true );
			if ( '' !== $text ) {
				$messages[] = array(
					'role' => $role,
					'text' => $text,
				);
			}
		}

		// Drop the oldest messages until the history fits the total cap.
		$total = array_sum( array_map( static fn( $m ) => mb_strlen( $m['text'] ), $messages ) );
		while ( $total > self::HISTORY_TOTAL_MAX && $messages ) {
			$total -= mb_strlen( array_shift( $messages )['text'] );
		}

		return $messages;
	}

	/**
	 * One of the four topic keys, or null.
	 *
	 * @param mixed $raw Topic from the request.
	 * @return string|null
	 */
	public static function sanitize_topic( $raw ) {
		return is_string( $raw ) && array_key_exists( $raw, SP_AI_Assistant_Briefs::topics() ) ? $raw : null;
	}

	/**
	 * Short step key (the question being asked), or null.
	 *
	 * @param mixed $raw Step from the request.
	 * @return string|null
	 */
	public static function sanitize_step( $raw ) {
		return is_string( $raw ) && preg_match( '/^[a-z_]{1,40}$/', $raw ) ? $raw : null;
	}

	/**
	 * UUID-like ID generated by the frontend once per brief.
	 *
	 * @param mixed $raw Submission ID from the request.
	 * @return string
	 */
	private static function sanitize_submission_id( $raw ) {
		return is_string( $raw ) && preg_match( '/^[A-Za-z0-9-]{8,64}$/', $raw ) ? $raw : '';
	}

	/**
	 * Strip tags and cap length. Single-line fields also collapse whitespace.
	 *
	 * @param mixed $value     Raw value.
	 * @param int   $max       Max characters.
	 * @param bool  $multiline Keep line breaks.
	 * @return string
	 */
	private static function clean_text( $value, $max, $multiline = false ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = $multiline ? sanitize_textarea_field( (string) $value ) : sanitize_text_field( (string) $value );
		return mb_substr( trim( $value ), 0, $max );
	}

	/**
	 * Reject a browser call whose Origin is some other site. Requests with no Origin, such as
	 * same-server tools, are allowed. The homepage is cached, so this is not a nonce check.
	 *
	 * @return true|WP_Error
	 */
	private static function check_origin() {
		$origin = get_http_origin();
		if ( ! $origin ) {
			return true;
		}

		$site = wp_parse_url( home_url() );
		$sent = wp_parse_url( $origin );
		if ( self::origin_part( $site, 'host' ) === self::origin_part( $sent, 'host' )
			&& self::origin_part( $site, 'scheme' ) === self::origin_part( $sent, 'scheme' )
			&& self::origin_port( $site ) === self::origin_port( $sent ) ) {
			return true;
		}

		return self::error( 'sp_ai_forbidden', SP_AI_Assistant_Config::forbidden_message(), 403 );
	}

	/**
	 * Lowercased scheme or host from wp_parse_url(), or an empty string.
	 *
	 * @param array|false $parts URL parts.
	 * @param string      $key   scheme or host.
	 * @return string
	 */
	private static function origin_part( $parts, $key ) {
		return strtolower( (string) ( is_array( $parts ) ? ( $parts[ $key ] ?? '' ) : '' ) );
	}

	/**
	 * Port from URL parts, using the scheme default when the URL omits one.
	 *
	 * @param array|false $parts URL parts.
	 * @return int
	 */
	private static function origin_port( $parts ) {
		if ( is_array( $parts ) && isset( $parts['port'] ) ) {
			return (int) $parts['port'];
		}
		return 'https' === self::origin_part( $parts, 'scheme' ) ? 443 : 80;
	}

	/**
	 * Error response with an HTTP status.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $status ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
