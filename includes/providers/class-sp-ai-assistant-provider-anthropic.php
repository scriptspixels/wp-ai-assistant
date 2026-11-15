<?php
/**
 * Anthropic Messages API with JSON-schema structured output.
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Anthropic provider.
 */
class SP_AI_Assistant_Provider_Anthropic {

	const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	/**
	 * One model call.
	 *
	 * Errors carry 'retryable' => true when the call succeeded but the output was unusable,
	 * so the caller can retry once; transport and HTTP errors are not retried.
	 *
	 * @param string $system  System prompt.
	 * @param string $context Conversation state, sent as a second system block.
	 * @param array  $turns   Messages: [ { role, content } ], starting with the visitor.
	 * @param array  $schema  JSON schema for the reply.
	 * @return array|WP_Error Decoded reply.
	 */
	public static function complete( $system, $context, array $turns, array $schema ) {
		$started  = microtime( true );
		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout' => 20,
				'headers' => array(
					'content-type'      => 'application/json',
					'x-api-key'         => SP_AI_Assistant_Config::api_key(),
					'anthropic-version' => '2023-06-01',
				),
				'body'    => wp_json_encode(
					array(
						'model'         => SP_AI_Assistant_Config::model(),
						// Haiku 5.5 thinks by default and thinking counts toward this limit.
						'max_tokens'    => 2048,
						'system'        => array(
							array(
								'type' => 'text',
								'text' => $system,
							),
							array(
								'type' => 'text',
								'text' => $context,
							),
						),
						'messages'      => $turns,
						'output_config' => array(
							'effort' => 'low',
							'format' => array(
								'type'   => 'json_schema',
								'schema' => $schema,
							),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			self::log( 'request failed: ' . $response->get_error_code(), $started );
			return self::error( false );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $body ) ) {
			$type = is_array( $body ) ? ( $body['error']['type'] ?? 'unknown' ) : 'invalid_body';
			self::log( sprintf( 'HTTP %d (%s)', $status, $type ), $started );
			return self::error( false );
		}

		$stop = $body['stop_reason'] ?? '';
		if ( 'refusal' === $stop || 'max_tokens' === $stop ) {
			self::log( 'unusable stop_reason: ' . $stop, $started, $body );
			return self::error( true );
		}

		foreach ( (array) ( $body['content'] ?? array() ) as $block ) {
			if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) ) {
				$output = json_decode( (string) ( $block['text'] ?? '' ), true );
				if ( is_array( $output ) ) {
					return $output;
				}
			}
		}

		self::log( 'no JSON text block', $started, $body );
		return self::error( true );
	}

	/**
	 * Provider error (HTTP 502 to the browser).
	 *
	 * @param bool $retryable Whether a retry might succeed.
	 * @return WP_Error
	 */
	private static function error( $retryable ) {
		return new WP_Error(
			'sp_ai_provider_error',
			__( 'The assistant is unavailable right now.', 'scriptsandpixels-ai-assistant' ),
			array(
				'status'    => 502,
				'retryable' => $retryable,
			)
		);
	}

	/**
	 * Log failures with status, timing and token counts only, never message content.
	 *
	 * @param string     $what    What happened.
	 * @param float      $started microtime() at the start of the call.
	 * @param array|null $body    Decoded response, for token usage.
	 */
	private static function log( $what, $started, $body = null ) {
		$usage = is_array( $body ) ? ( $body['usage'] ?? array() ) : array();
		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			sprintf(
				'[sp-ai-assistant] Anthropic %s after %dms (in %d, out %d tokens)',
				$what,
				(int) round( ( microtime( true ) - $started ) * 1000 ),
				(int) ( $usage['input_tokens'] ?? 0 ),
				(int) ( $usage['output_tokens'] ?? 0 )
			)
		);
	}
}
