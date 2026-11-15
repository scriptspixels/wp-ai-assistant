<?php
/**
 * Front-end chat UI: script modules, styles, and the [sp_ai_assistant] shortcode.
 *
 * Assets load only on pages that use the shortcode, or wherever the sp_ai_assistant_load_assets
 * filter turns them on. Any element with data-sp-assistant-open opens the chat.
 *
 * The browser receives the REST URL, follow-up name, icons URL, and topics. Never the API key.
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end loader.
 */
class SP_AI_Assistant_Frontend {

	const SHORTCODE = 'sp_ai_assistant';

	/**
	 * Entry module. Its ID also names the data tag the UI reads: wp-script-module-data-sp-assistant.
	 */
	const MODULE = 'sp-assistant';

	const STYLE = 'sp-ai-assistant';

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_filter( 'script_module_data_' . self::MODULE, array( __CLASS__, 'module_data' ) );
	}

	/**
	 * Register the shortcode.
	 */
	public static function register_shortcode() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render_shortcode' ) );
	}

	/**
	 * Register the UI's ES modules (no build step) and stylesheet.
	 */
	public static function register_assets() {
		$base = SP_AI_ASSISTANT_URL . 'assets/assistant/';

		$modules = array(
			'schema'       => array(),
			'mock'         => array( 'schema' ),
			'adapter'      => array( 'mock' ),
			'store'        => array( 'schema' ),
			'dictation'    => array(),
			'conversation' => array( 'adapter', 'schema' ),
			'ui'           => array( 'schema', 'dictation', 'adapter' ),
		);
		foreach ( $modules as $name => $deps ) {
			wp_register_script_module(
				'@sp-assistant/' . $name,
				$base . 'js/' . $name . '.js',
				array_map( static fn( $dep ) => '@sp-assistant/' . $dep, $deps ),
				SP_AI_ASSISTANT_VERSION
			);
		}

		wp_register_script_module(
			self::MODULE,
			$base . 'js/main.js',
			array( '@sp-assistant/store', '@sp-assistant/conversation', '@sp-assistant/ui', '@sp-assistant/adapter' ),
			SP_AI_ASSISTANT_VERSION
		);

		wp_register_style( self::STYLE, $base . 'assistant.css', array(), SP_AI_ASSISTANT_VERSION );
	}

	/**
	 * Load the UI on singular pages whose content has the shortcode, or wherever the filter says.
	 */
	public static function maybe_enqueue() {
		$post = get_post();
		$load = is_singular() && $post && has_shortcode( $post->post_content, self::SHORTCODE );

		/**
		 * Whether to load the chat UI on this request. Themes can return true to load it on pages
		 * that open the chat with their own [data-sp-assistant-open] markup.
		 *
		 * @param bool $load True when the current post content has the shortcode.
		 */
		if ( apply_filters( 'sp_ai_assistant_load_assets', $load ) ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueue the UI. Safe to call more than once.
	 */
	public static function enqueue() {
		wp_enqueue_script_module( self::MODULE );
		wp_enqueue_style( self::STYLE );
	}

	/**
	 * Button that opens the chat. Also enqueues the UI, for shortcodes outside post content.
	 *
	 * @param array|string $atts Shortcode attributes: label.
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array( 'label' => __( 'Start a conversation', 'scriptsandpixels-ai-assistant' ) ),
			$atts,
			self::SHORTCODE
		);
		self::enqueue();
		return sprintf(
			'<button type="button" class="wp-element-button spa-launch" data-sp-assistant-open>%s</button>',
			esc_html( $atts['label'] )
		);
	}

	/**
	 * Config the UI reads from the wp-script-module-data-sp-assistant tag.
	 *
	 * @param array $data Data from other filters.
	 * @return array
	 */
	public static function module_data( $data ) {
		$topics = array();
		foreach ( SP_AI_Assistant_Briefs::topics() as $key => $label ) {
			$topics[] = array(
				'key'   => (string) $key,
				'label' => (string) $label,
			);
		}

		return array_merge(
			is_array( $data ) ? $data : array(),
			array(
				'restUrl'     => esc_url_raw( rest_url( SP_AI_Assistant_Rest::NAMESPACE . '/' ) ),
				'contactName' => SP_AI_Assistant_Config::contact_name(),
				'title'       => SP_AI_Assistant_Config::title(),
				'subtitle'    => SP_AI_Assistant_Config::subtitle(),
				'description' => SP_AI_Assistant_Config::description(),
				'iconsUrl'    => SP_AI_ASSISTANT_URL . 'assets/assistant/icons/',
				'topics'      => $topics,
			)
		);
	}
}
