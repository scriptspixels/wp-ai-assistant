<?php
/**
 * Front-end chat UI: script modules, styles, the AI Assistant block, and the
 * [sp_ai_assistant] shortcode.
 *
 * Assets load on pages that contain the block or the shortcode, or wherever the
 * sp_ai_assistant_load_assets filter turns them on. Any element with
 * data-sp-assistant-open opens the chat.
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

	const BLOCK = 'scriptsandpixels/ai-assistant';

	/**
	 * Entry module. Its ID also names the data tag the UI reads: wp-script-module-data-sp-assistant.
	 */
	const MODULE = 'sp-assistant';

	const STYLE = 'sp-ai-assistant';

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'init', array( __CLASS__, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_filter( 'script_module_data_' . self::MODULE, array( __CLASS__, 'module_data' ) );
	}

	/**
	 * Register the block. The editor script handle is named in block.json.
	 */
	public static function register_block() {
		$editor_script = SP_AI_ASSISTANT_PATH . 'blocks/ai-assistant/index.js';
		wp_register_script(
			'sp-ai-assistant-block',
			SP_AI_ASSISTANT_URL . 'blocks/ai-assistant/index.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ),
			file_exists( $editor_script ) ? (string) filemtime( $editor_script ) : SP_AI_ASSISTANT_VERSION,
			true
		);

		register_block_type_from_metadata(
			SP_AI_ASSISTANT_PATH . 'blocks/ai-assistant',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Register the shortcode. Kept so pages that already use it keep working.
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
				self::asset_version( 'assets/assistant/js/' . $name . '.js' )
			);
		}

		wp_register_script_module(
			self::MODULE,
			$base . 'js/main.js',
			array( '@sp-assistant/store', '@sp-assistant/conversation', '@sp-assistant/ui', '@sp-assistant/adapter' ),
			self::asset_version( 'assets/assistant/js/main.js' )
		);

		wp_register_style( self::STYLE, $base . 'assistant.css', array(), self::asset_version( 'assets/assistant/assistant.css' ) );
	}

	/**
	 * Load the UI on singular pages whose content has the block or the shortcode.
	 */
	public static function maybe_enqueue() {
		$post = get_post();
		$load = is_singular() && $post && ( has_block( self::BLOCK, $post ) || has_shortcode( $post->post_content, self::SHORTCODE ) );

		/**
		 * Whether to load the chat UI on this request. Themes can return true to load it on pages
		 * that open the chat with their own [data-sp-assistant-open] markup.
		 *
		 * @param bool $load True when the current post content has the block or the shortcode.
		 */
		if ( apply_filters( 'sp_ai_assistant_load_assets', $load ) ) {
			self::enqueue();
		}
	}

	/**
	 * Cache-bust a plugin file when it changes. Falls back to the plugin version.
	 *
	 * @param string $relative Path relative to the plugin root.
	 * @return string
	 */
	private static function asset_version( $relative ) {
		$path = SP_AI_ASSISTANT_PATH . ltrim( $relative, '/' );
		return file_exists( $path ) ? (string) filemtime( $path ) : SP_AI_ASSISTANT_VERSION;
	}

	/**
	 * Enqueue the UI. Safe to call more than once.
	 */
	public static function enqueue() {
		wp_enqueue_script_module( self::MODULE );
		wp_enqueue_style( self::STYLE );
	}

	/**
	 * Block output: a button that opens the chat, inside the block wrapper.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$label = isset( $attributes['label'] ) ? trim( wp_strip_all_tags( (string) $attributes['label'] ) ) : '';
		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), self::render_button( $label ) );
	}

	/**
	 * Shortcode output. Same button as the block.
	 *
	 * @param array|string $atts Shortcode attributes: label.
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array( 'label' => '' ),
			$atts,
			self::SHORTCODE
		);
		return self::render_button( $atts['label'] );
	}

	/**
	 * Button that opens the chat. Also enqueues the UI.
	 *
	 * @param string $label Button label. Blank uses the default.
	 * @return string
	 */
	private static function render_button( $label ) {
		$label = trim( wp_strip_all_tags( (string) $label ) );
		if ( '' === $label ) {
			$label = __( 'AI Assistant', 'scriptsandpixels-ai-assistant' );
		}
		self::enqueue();
		return sprintf(
			'<button type="button" class="wp-element-button spa-launch" data-sp-assistant-open>%s</button>',
			esc_html( $label )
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
