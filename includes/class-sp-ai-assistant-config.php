<?php
/**
 * Settings read from wp-config.php constants, with safe defaults.
 *
 * The API key is only ever read from a constant or the host environment. It is never stored
 * in the database or printed into a page.
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin configuration.
 */
class SP_AI_Assistant_Config {

	const PROVIDERS = array( 'anthropic', 'openai', 'mock' );

	/**
	 * Model provider: anthropic, openai, or mock. Defaults to mock so nothing calls a paid API
	 * until it is configured on purpose.
	 *
	 * @return string
	 */
	public static function provider() {
		$provider = defined( 'SP_AI_ASSISTANT_PROVIDER' ) ? strtolower( (string) SP_AI_ASSISTANT_PROVIDER ) : 'mock';
		return in_array( $provider, self::PROVIDERS, true ) ? $provider : 'mock';
	}

	/**
	 * Model ID sent to the provider.
	 *
	 * @return string
	 */
	public static function model() {
		return defined( 'SP_AI_ASSISTANT_MODEL' ) ? (string) SP_AI_ASSISTANT_MODEL : 'claude-haiku-5-5';
	}

	/**
	 * Provider API key from wp-config.php, or the SP_AI_ASSISTANT_API_KEY environment variable.
	 *
	 * @return string
	 */
	public static function api_key() {
		if ( defined( 'SP_AI_ASSISTANT_API_KEY' ) ) {
			return (string) SP_AI_ASSISTANT_API_KEY;
		}
		$env = getenv( 'SP_AI_ASSISTANT_API_KEY' );
		return false === $env ? '' : (string) $env;
	}

	/**
	 * Inbox that receives new briefs.
	 *
	 * @return string
	 */
	public static function notify_email() {
		$email = defined( 'SP_AI_ASSISTANT_NOTIFY_EMAIL' ) ? (string) SP_AI_ASSISTANT_NOTIFY_EMAIL : 'support@scriptspixels.com';
		return is_email( $email ) ? $email : 'support@scriptspixels.com';
	}

	/**
	 * Site-wide model calls allowed per day before the assistant reports itself unavailable.
	 *
	 * @return int
	 */
	public static function daily_turn_cap() {
		return defined( 'SP_AI_ASSISTANT_DAILY_TURN_CAP' ) ? max( 0, (int) SP_AI_ASSISTANT_DAILY_TURN_CAP ) : 2000;
	}

	/**
	 * Name the assistant uses for who follows up.
	 *
	 * @return string
	 */
	public static function contact_name() {
		return (string) apply_filters( 'sp_ai_assistant_contact_name', 'Scripts + Pixels' );
	}

	/**
	 * Whether the assistant can answer: the mock always can, real providers need a key.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		return 'mock' === self::provider() || '' !== self::api_key();
	}
}
