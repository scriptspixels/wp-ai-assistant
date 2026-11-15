<?php
/**
 * Settings from wp-config.php constants, then the settings screen, then safe defaults.
 *
 * A constant always wins, so a site configured in wp-config.php keeps working after the
 * settings screen exists. The API key is never printed into a page or sent to the browser.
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

	const DEFAULT_MODEL = 'claude-haiku-5-5';

	/**
	 * Option holding every setting except the API key.
	 */
	const OPTION = 'sp_ai_assistant_settings';

	/**
	 * Option holding the provider API key, kept apart from the other settings.
	 */
	const KEY_OPTION = 'sp_ai_assistant_api_key';

	/**
	 * wp-config.php constant that overrides each setting.
	 */
	const CONSTANTS = array(
		'provider'     => 'SP_AI_ASSISTANT_PROVIDER',
		'model'        => 'SP_AI_ASSISTANT_MODEL',
		'api_key'      => 'SP_AI_ASSISTANT_API_KEY',
		'notify_email' => 'SP_AI_ASSISTANT_NOTIFY_EMAIL',
	);

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'provider'          => 'mock',
				'model'             => '',
				'notify_email'      => '',
				'contact_name'      => '',
				'title'             => '',
				'subtitle'          => '',
				'description'       => '',
				'knowledge'         => '',
				'topics'            => array(),
				'off_topic_message' => '',
				'forbidden_message' => '',
			)
		);
	}

	/**
	 * Whether a wp-config.php constant sets this value, so the settings screen can't change it.
	 *
	 * @param string $setting provider, model, api_key, or notify_email.
	 * @return bool
	 */
	public static function is_locked( $setting ) {
		return isset( self::CONSTANTS[ $setting ] ) && defined( self::CONSTANTS[ $setting ] );
	}

	/**
	 * Available providers, label keyed by provider key. Mock is always available.
	 *
	 * @return array
	 */
	public static function providers() {
		$mock = __( 'Mock (scripted demo, no external calls)', 'scriptsandpixels-ai-assistant' );

		/**
		 * Providers offered on the settings screen. An add-on that adds one here should also
		 * register its callable with sp_ai_assistant_provider_callbacks.
		 *
		 * @param array $providers Label keyed by provider key.
		 */
		$providers = apply_filters(
			'sp_ai_assistant_providers',
			array(
				'mock'      => $mock,
				'anthropic' => __( 'Anthropic (Claude)', 'scriptsandpixels-ai-assistant' ),
			)
		);
		$providers = is_array( $providers ) ? array_map( 'strval', $providers ) : array();

		return array_merge( array( 'mock' => $mock ), $providers );
	}

	/**
	 * Selected model provider. Defaults to mock so nothing calls a paid API until it is
	 * configured on purpose.
	 *
	 * @return string
	 */
	public static function provider() {
		$provider = self::is_locked( 'provider' ) ? (string) SP_AI_ASSISTANT_PROVIDER : (string) self::settings()['provider'];
		$provider = strtolower( $provider );
		return array_key_exists( $provider, self::providers() ) ? $provider : 'mock';
	}

	/**
	 * Model ID sent to the provider.
	 *
	 * @return string
	 */
	public static function model() {
		$model = self::is_locked( 'model' ) ? (string) SP_AI_ASSISTANT_MODEL : (string) self::settings()['model'];
		return '' !== $model ? $model : self::DEFAULT_MODEL;
	}

	/**
	 * Where the API key comes from: constant, environment, option, connector, or an empty string
	 * when none is set.
	 *
	 * @return string
	 */
	public static function api_key_source() {
		if ( self::is_locked( 'api_key' ) ) {
			return 'constant';
		}
		if ( false !== getenv( 'SP_AI_ASSISTANT_API_KEY' ) && '' !== getenv( 'SP_AI_ASSISTANT_API_KEY' ) ) {
			return 'environment';
		}
		if ( '' !== (string) get_option( self::KEY_OPTION, '' ) ) {
			return 'option';
		}
		return '' !== self::connector_api_key() ? 'connector' : '';
	}

	/**
	 * Provider API key from wp-config.php, the SP_AI_ASSISTANT_API_KEY environment variable,
	 * the settings screen, or the Anthropic key in Settings > Connectors.
	 *
	 * @return string
	 */
	public static function api_key() {
		switch ( self::api_key_source() ) {
			case 'constant':
				return (string) SP_AI_ASSISTANT_API_KEY;
			case 'environment':
				return (string) getenv( 'SP_AI_ASSISTANT_API_KEY' );
			case 'option':
				return (string) get_option( self::KEY_OPTION, '' );
			case 'connector':
				return self::connector_api_key();
		}
		return '';
	}

	/**
	 * Whether this WordPress has the Connectors screen (7.0+).
	 *
	 * @return bool
	 */
	public static function has_connectors() {
		return function_exists( 'wp_get_connector' ) && is_array( wp_get_connector( 'anthropic' ) );
	}

	/**
	 * Anthropic key from WordPress core's Settings > Connectors, read the same way core does:
	 * environment variable, then constant, then the saved option. Empty before WordPress 7.0.
	 *
	 * @return string
	 */
	public static function connector_api_key() {
		if ( ! function_exists( 'wp_get_connector' ) ) {
			return '';
		}

		$connector = wp_get_connector( 'anthropic' );
		$auth      = is_array( $connector ) && is_array( $connector['authentication'] ?? null ) ? $connector['authentication'] : array();
		if ( 'api_key' !== ( $auth['method'] ?? '' ) ) {
			return '';
		}

		if ( ! empty( $auth['env_var_name'] ) ) {
			$env = getenv( $auth['env_var_name'] );
			if ( is_string( $env ) && '' !== $env ) {
				return $env;
			}
		}

		if ( ! empty( $auth['constant_name'] ) && defined( $auth['constant_name'] ) ) {
			$constant = constant( $auth['constant_name'] );
			if ( is_string( $constant ) && '' !== $constant ) {
				return $constant;
			}
		}

		$saved = ! empty( $auth['setting_name'] ) ? get_option( $auth['setting_name'], '' ) : '';
		return is_string( $saved ) ? $saved : '';
	}

	/**
	 * Inbox that receives new briefs. Falls back to the site admin email.
	 *
	 * @return string
	 */
	public static function notify_email() {
		$email = self::is_locked( 'notify_email' ) ? (string) SP_AI_ASSISTANT_NOTIFY_EMAIL : (string) self::settings()['notify_email'];
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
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
	 * Site title as plain text.
	 *
	 * @return string
	 */
	public static function site_name() {
		return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Name the assistant uses for who follows up. Defaults to the site title.
	 *
	 * @return string
	 */
	public static function contact_name() {
		$name = trim( (string) self::settings()['contact_name'] );
		return (string) apply_filters( 'sp_ai_assistant_contact_name', '' !== $name ? $name : self::site_name() );
	}

	/**
	 * Heading shown beside the chat and in the card. Defaults to "AI Assistant".
	 *
	 * @return string
	 */
	public static function title() {
		return self::text_setting( 'title', 'sp_ai_assistant_title', self::default_title() );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public static function default_title() {
		return __( 'AI Assistant', 'scriptsandpixels-ai-assistant' );
	}

	/**
	 * Line under the heading inside the card.
	 *
	 * @return string
	 */
	public static function subtitle() {
		return self::text_setting( 'subtitle', 'sp_ai_assistant_subtitle', self::default_subtitle() );
	}

	/**
	 * Default sub-header.
	 *
	 * @return string
	 */
	public static function default_subtitle() {
		return __( 'Ask a question', 'scriptsandpixels-ai-assistant' );
	}

	/**
	 * Intro paragraph beside the chat.
	 *
	 * @return string
	 */
	public static function description() {
		return self::text_setting( 'description', 'sp_ai_assistant_description', self::default_description() );
	}

	/**
	 * Default intro paragraph.
	 *
	 * @return string
	 */
	public static function default_description() {
		return __( 'Ask a question or tell me what you need. I can answer questions and help you put together an inquiry.', 'scriptsandpixels-ai-assistant' );
	}

	/**
	 * A saved text setting, or its default when blank.
	 *
	 * @param string $key      Setting key.
	 * @param string $filter   Filter name.
	 * @param string $default  Default text.
	 * @return string
	 */
	private static function text_setting( $key, $filter, $default ) {
		$value = trim( (string) self::settings()[ $key ] );
		return (string) apply_filters( $filter, '' !== $value ? $value : $default );
	}

	/**
	 * Facts the model may state about the site owner. Empty means none were provided.
	 *
	 * @return string
	 */
	public static function knowledge() {
		return trim( (string) apply_filters( 'sp_ai_assistant_knowledge', trim( (string) self::settings()['knowledge'] ) ) );
	}

	/**
	 * Topic labels keyed by topic key. Keys are stored with each inquiry.
	 *
	 * @return array
	 */
	public static function topics() {
		$saved  = self::settings()['topics'];
		$topics = is_array( $saved ) && $saved ? $saved : self::default_topics();
		$topics = apply_filters( 'sp_ai_assistant_topics', $topics );
		return is_array( $topics ) && $topics ? array_map( 'strval', $topics ) : self::default_topics();
	}

	/**
	 * Topics used until the site owner sets their own.
	 *
	 * @return array
	 */
	public static function default_topics() {
		return array(
			'general' => __( 'General question', 'scriptsandpixels-ai-assistant' ),
			'sales'   => __( 'Sales inquiry', 'scriptsandpixels-ai-assistant' ),
			'support' => __( 'Support', 'scriptsandpixels-ai-assistant' ),
		);
	}

	/**
	 * Fixed reply that replaces an off-topic model answer.
	 *
	 * @return string
	 */
	public static function off_topic_message() {
		$message = trim( (string) self::settings()['off_topic_message'] );
		return (string) apply_filters( 'sp_ai_assistant_off_topic_message', '' !== $message ? $message : self::default_off_topic_message() );
	}

	/**
	 * Default off-topic reply.
	 *
	 * @return string
	 */
	public static function default_off_topic_message() {
		return sprintf(
			/* translators: %s: name of the person or business who follows up. */
			__( 'I can only help with questions for %s. What can I help you with?', 'scriptsandpixels-ai-assistant' ),
			self::contact_name()
		);
	}

	/**
	 * Error message for a request sent from another site (HTTP 403).
	 *
	 * @return string
	 */
	public static function forbidden_message() {
		$message = trim( (string) self::settings()['forbidden_message'] );
		return (string) apply_filters( 'sp_ai_assistant_forbidden_message', '' !== $message ? $message : self::default_forbidden_message() );
	}

	/**
	 * Default 403 message.
	 *
	 * @return string
	 */
	public static function default_forbidden_message() {
		return sprintf(
			/* translators: %s: site title. */
			__( 'This assistant can only be used on %s.', 'scriptsandpixels-ai-assistant' ),
			self::site_name()
		);
	}

	/**
	 * Whether the assistant can answer: the mock always can, real providers need a key.
	 *
	 * @return bool
	 */
	public static function is_ready() {
		$provider = self::provider();
		if ( 'mock' === $provider ) {
			return true;
		}

		/**
		 * Whether the selected provider is configured. Add-on providers with their own key
		 * can answer here.
		 *
		 * @param bool   $ready    True when the plugin's API key is set.
		 * @param string $provider Selected provider key.
		 */
		return (bool) apply_filters( 'sp_ai_assistant_is_ready', '' !== self::api_key(), $provider );
	}
}
