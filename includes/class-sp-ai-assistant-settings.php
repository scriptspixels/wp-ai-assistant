<?php
/**
 * Settings screen under AI Assistant: provider, model, API key, notify email, and assistant content.
 *
 * The API key field is write-only. It always renders empty, and the saved key is never printed,
 * sent to the browser, or exposed over REST. Values set by wp-config.php constants are shown as
 * locked and are not saved from this screen.
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings screen.
 */
class SP_AI_Assistant_Settings {

	const PAGE  = 'sp-ai-assistant';
	const GROUP = 'sp_ai_assistant';

	const ANTHROPIC_PRIVACY_URL = 'https://www.anthropic.com/legal/privacy';
	const ANTHROPIC_TERMS_URL   = 'https://www.anthropic.com/legal/commercial-terms';

	const NAME_MAX      = 100;
	const MESSAGE_MAX   = 300;
	const KNOWLEDGE_MAX = 20000;
	const TOPICS_MAX    = 8;

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SP_AI_ASSISTANT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings submenu under Briefs.
	 */
	public static function add_page() {
		add_submenu_page(
			'edit.php?post_type=' . SP_AI_Assistant_Briefs::POST_TYPE,
			__( 'AI Assistant Settings', 'scriptsandpixels-ai-assistant' ),
			__( 'Settings', 'scriptsandpixels-ai-assistant' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Settings screen URL.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'edit.php?post_type=' . SP_AI_Assistant_Briefs::POST_TYPE . '&page=' . self::PAGE );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'scriptsandpixels-ai-assistant' ) ) );
		return $links;
	}

	/**
	 * Register the options, sections, and fields.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			SP_AI_Assistant_Config::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'show_in_rest'      => false,
			)
		);
		register_setting(
			self::GROUP,
			SP_AI_Assistant_Config::KEY_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_api_key' ),
				'show_in_rest'      => false,
			)
		);

		add_settings_section( 'provider', __( 'Model provider', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_provider_section' ), self::PAGE );
		add_settings_field( 'provider', __( 'Provider', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_provider_field' ), self::PAGE, 'provider', array( 'label_for' => 'sp-ai-assistant-provider' ) );
		add_settings_field( 'model', __( 'Model', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_model_field' ), self::PAGE, 'provider', array( 'label_for' => 'sp-ai-assistant-model' ) );
		add_settings_field( 'api_key', __( 'Anthropic API key', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_api_key_field' ), self::PAGE, 'provider', array( 'label_for' => 'sp-ai-assistant-api-key' ) );

		add_settings_section( 'notifications', __( 'Notifications', 'scriptsandpixels-ai-assistant' ), null, self::PAGE );
		add_settings_field( 'notify_email', __( 'Send inquiries to', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_notify_email_field' ), self::PAGE, 'notifications', array( 'label_for' => 'sp-ai-assistant-notify-email' ) );

		add_settings_section( 'content', __( 'Assistant content', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_content_section' ), self::PAGE );
		add_settings_field( 'title', __( 'Title', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_title_field' ), self::PAGE, 'content', array( 'label_for' => 'sp-ai-assistant-title' ) );
		add_settings_field( 'subtitle', __( 'Sub-header', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_subtitle_field' ), self::PAGE, 'content', array( 'label_for' => 'sp-ai-assistant-subtitle' ) );
		add_settings_field( 'description', __( 'Description', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_description_field' ), self::PAGE, 'content', array( 'label_for' => 'sp-ai-assistant-description' ) );
		add_settings_field( 'contact_name', __( 'Follow-up name', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_contact_name_field' ), self::PAGE, 'content', array( 'label_for' => 'sp-ai-assistant-contact-name' ) );
		add_settings_field( 'topics', __( 'Topics', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_topics_field' ), self::PAGE, 'content', array( 'label_for' => 'sp-ai-assistant-topics' ) );
		add_settings_field( 'knowledge', __( 'Knowledge', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_knowledge_field' ), self::PAGE, 'content', array( 'label_for' => 'sp-ai-assistant-knowledge' ) );
		add_settings_field( 'off_topic_message', __( 'Off-topic reply', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_off_topic_field' ), self::PAGE, 'content', array( 'label_for' => 'sp-ai-assistant-off-topic' ) );
		add_settings_field( 'forbidden_message', __( 'Other-site error', 'scriptsandpixels-ai-assistant' ), array( __CLASS__, 'render_forbidden_field' ), self::PAGE, 'content', array( 'label_for' => 'sp-ai-assistant-forbidden' ) );
	}

	/**
	 * Merge submitted values over the saved ones. Fields that were not posted (for example,
	 * locked by a constant) keep their saved value.
	 *
	 * @param mixed $input Submitted settings.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$saved = get_option( SP_AI_Assistant_Config::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$input = is_array( $input ) ? $input : array();

		if ( isset( $input['provider'] ) ) {
			$provider          = sanitize_key( $input['provider'] );
			$saved['provider'] = array_key_exists( $provider, SP_AI_Assistant_Config::providers() ) ? $provider : 'mock';
		}

		if ( isset( $input['model'] ) ) {
			$saved['model'] = substr( preg_replace( '/[^A-Za-z0-9._:@\-]/', '', (string) $input['model'] ), 0, 100 );
		}

		if ( isset( $input['notify_email'] ) ) {
			$raw   = trim( (string) $input['notify_email'] );
			$email = sanitize_email( $raw );
			if ( '' !== $raw && ! is_email( $email ) ) {
				add_settings_error( SP_AI_Assistant_Config::OPTION, 'sp_ai_notify_email', __( 'That notification email is not valid, so the previous address was kept.', 'scriptsandpixels-ai-assistant' ) );
			} else {
				$saved['notify_email'] = $email;
			}
		}

		if ( isset( $input['contact_name'] ) ) {
			$saved['contact_name'] = mb_substr( sanitize_text_field( (string) $input['contact_name'] ), 0, self::NAME_MAX );
		}

		foreach ( array( 'title', 'subtitle' ) as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$saved[ $field ] = mb_substr( sanitize_text_field( (string) $input[ $field ] ), 0, self::NAME_MAX );
			}
		}

		if ( isset( $input['description'] ) ) {
			$saved['description'] = mb_substr( sanitize_text_field( (string) $input['description'] ), 0, self::MESSAGE_MAX );
		}

		if ( isset( $input['knowledge'] ) ) {
			$saved['knowledge'] = mb_substr( sanitize_textarea_field( (string) $input['knowledge'] ), 0, self::KNOWLEDGE_MAX );
		}

		if ( isset( $input['topics'] ) ) {
			$saved['topics'] = is_array( $input['topics'] ) ? self::clean_topics( $input['topics'] ) : self::parse_topics( (string) $input['topics'] );
		}

		foreach ( array( 'off_topic_message', 'forbidden_message' ) as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$saved[ $field ] = mb_substr( sanitize_text_field( (string) $input[ $field ] ), 0, self::MESSAGE_MAX );
			}
		}

		return $saved;
	}

	/**
	 * Topics from the textarea: one per line, "key | Label", or just "Label" to derive the key.
	 *
	 * @param string $raw Textarea value.
	 * @return array Label keyed by topic key. Empty means use the defaults.
	 */
	private static function parse_topics( $raw ) {
		$topics = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$label = isset( $parts[1] ) ? $parts[1] : $parts[0];
			$key   = isset( $parts[1] ) ? $parts[0] : sanitize_title( $label );
			$topics[ $key ] = $label;
		}
		return self::clean_topics( $topics );
	}

	/**
	 * Valid, unique topics, capped in count and length.
	 *
	 * @param array $raw Label keyed by topic key.
	 * @return array
	 */
	private static function clean_topics( array $raw ) {
		$topics = array();
		foreach ( $raw as $key => $label ) {
			$key   = substr( sanitize_key( (string) $key ), 0, 40 );
			$label = mb_substr( sanitize_text_field( (string) $label ), 0, 60 );
			if ( '' === $key || '' === $label || isset( $topics[ $key ] ) ) {
				continue;
			}
			$topics[ $key ] = $label;
			if ( count( $topics ) >= self::TOPICS_MAX ) {
				break;
			}
		}
		return $topics;
	}

	/**
	 * Keep the saved key when the field is left blank. The form posts { key, remove }.
	 *
	 * @param mixed $input Submitted key.
	 * @return string
	 */
	public static function sanitize_api_key( $input ) {
		$current = (string) get_option( SP_AI_Assistant_Config::KEY_OPTION, '' );

		if ( is_array( $input ) ) {
			if ( ! empty( $input['remove'] ) ) {
				return '';
			}
			$input = $input['key'] ?? '';
		}

		$key = preg_replace( '/[^\x21-\x7E]/', '', is_string( $input ) ? $input : '' );
		return '' !== $key ? $key : $current;
	}

	/**
	 * The screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php settings_errors(); ?>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Data-sharing notice, shown above the provider and key fields.
	 */
	public static function render_provider_section() {
		echo '<p>' . esc_html__( 'Mock is the default. It answers with a scripted conversation, runs entirely on your site, and sends nothing to an outside service.', 'scriptsandpixels-ai-assistant' ) . '</p>';
		echo '<p><strong>' . wp_kses( self::disclosure(), self::link_tags() ) . '</strong></p>';
	}

	/**
	 * Provider select.
	 */
	public static function render_provider_field() {
		$labels = SP_AI_Assistant_Config::providers();
		$locked = SP_AI_Assistant_Config::is_locked( 'provider' );
		printf(
			'<select id="sp-ai-assistant-provider" name="%s[provider]"%s>',
			esc_attr( SP_AI_Assistant_Config::OPTION ),
			disabled( $locked, true, false )
		);
		foreach ( $labels as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( SP_AI_Assistant_Config::provider(), $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		self::locked_note( 'provider' );
	}

	/**
	 * Model ID.
	 */
	public static function render_model_field() {
		$locked = SP_AI_Assistant_Config::is_locked( 'model' );
		$value  = $locked ? SP_AI_Assistant_Config::model() : (string) SP_AI_Assistant_Config::settings()['model'];
		printf(
			'<input type="text" id="sp-ai-assistant-model" class="regular-text code" name="%s[model]" value="%s" placeholder="%s"%s />',
			esc_attr( SP_AI_Assistant_Config::OPTION ),
			esc_attr( $value ),
			esc_attr( SP_AI_Assistant_Config::DEFAULT_MODEL ),
			disabled( $locked, true, false )
		);
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %s: default model ID. */
				__( 'Used only with Anthropic. Leave blank for %s.', 'scriptsandpixels-ai-assistant' ),
				SP_AI_Assistant_Config::DEFAULT_MODEL
			)
		) . '</p>';
		self::locked_note( 'model' );
	}

	/**
	 * Write-only key field. The saved key is never echoed.
	 */
	public static function render_api_key_field() {
		$source = SP_AI_Assistant_Config::api_key_source();
		if ( 'constant' === $source || 'environment' === $source ) {
			echo '<p>' . esc_html__( 'Set in wp-config.php or the server environment (SP_AI_ASSISTANT_API_KEY). It is not shown here.', 'scriptsandpixels-ai-assistant' ) . '</p>';
			return;
		}

		printf(
			'<input type="password" id="sp-ai-assistant-api-key" class="regular-text code" name="%s[key]" value="" autocomplete="new-password" spellcheck="false" />',
			esc_attr( SP_AI_Assistant_Config::KEY_OPTION )
		);

		$connectors_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-connectors.php' ) ),
			esc_html__( 'Settings → Connectors', 'scriptsandpixels-ai-assistant' )
		);

		if ( 'option' === $source ) {
			echo '<p class="description">' . esc_html__( 'A key is saved. Leave this blank to keep it.', 'scriptsandpixels-ai-assistant' ) . '</p>';
			printf(
				'<p><label><input type="checkbox" name="%s[remove]" value="1" /> %s</label></p>',
				esc_attr( SP_AI_Assistant_Config::KEY_OPTION ),
				esc_html__( 'Remove the saved key', 'scriptsandpixels-ai-assistant' )
			);
		} elseif ( 'connector' === $source ) {
			echo '<p class="description">' . wp_kses(
				sprintf(
					/* translators: %s: link to the Connectors screen. */
					__( 'Using the Anthropic key from %s. Enter a key here only to use a different one.', 'scriptsandpixels-ai-assistant' ),
					$connectors_link
				),
				self::link_tags()
			) . '</p>';
		} elseif ( SP_AI_Assistant_Config::has_connectors() ) {
			echo '<p class="description">' . wp_kses(
				sprintf(
					/* translators: %s: link to the Connectors screen. */
					__( 'No key is saved. Add one here or in %s. The assistant will not call Anthropic until one is.', 'scriptsandpixels-ai-assistant' ),
					$connectors_link
				),
				self::link_tags()
			) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'No key is saved. The assistant will not call Anthropic until one is.', 'scriptsandpixels-ai-assistant' ) . '</p>';
		}

		echo '<p class="description">' . esc_html__( 'The key is stored on your server and is never shown again or sent to visitors\' browsers.', 'scriptsandpixels-ai-assistant' ) . '</p>';
	}

	/**
	 * Notify email.
	 */
	public static function render_notify_email_field() {
		$locked = SP_AI_Assistant_Config::is_locked( 'notify_email' );
		$value  = $locked ? SP_AI_Assistant_Config::notify_email() : (string) SP_AI_Assistant_Config::settings()['notify_email'];
		printf(
			'<input type="email" id="sp-ai-assistant-notify-email" class="regular-text" name="%s[notify_email]" value="%s" placeholder="%s"%s />',
			esc_attr( SP_AI_Assistant_Config::OPTION ),
			esc_attr( $value ),
			esc_attr( (string) get_option( 'admin_email' ) ),
			disabled( $locked, true, false )
		);
		echo '<p class="description">' . esc_html__( 'Confirmed inquiries are emailed here. Leave blank to use the site admin email.', 'scriptsandpixels-ai-assistant' ) . '</p>';
		self::locked_note( 'notify_email' );
	}

	/**
	 * Intro for the content section.
	 */
	public static function render_content_section() {
		echo '<p>' . esc_html__( 'What the assistant says about you. Blank fields use the default shown in grey.', 'scriptsandpixels-ai-assistant' ) . '</p>';
	}

	/**
	 * Chat title.
	 */
	public static function render_title_field() {
		self::render_text_setting( 'title', 'sp-ai-assistant-title', SP_AI_Assistant_Config::default_title(), self::NAME_MAX );
		echo '<p class="description">' . esc_html__( 'Shown beside the chat and in the card header.', 'scriptsandpixels-ai-assistant' ) . '</p>';
	}

	/**
	 * Card sub-header.
	 */
	public static function render_subtitle_field() {
		self::render_text_setting( 'subtitle', 'sp-ai-assistant-subtitle', SP_AI_Assistant_Config::default_subtitle(), self::NAME_MAX );
		echo '<p class="description">' . esc_html__( 'The line under the title inside the card.', 'scriptsandpixels-ai-assistant' ) . '</p>';
	}

	/**
	 * Intro paragraph.
	 */
	public static function render_description_field() {
		self::render_text_setting( 'description', 'sp-ai-assistant-description', SP_AI_Assistant_Config::default_description(), self::MESSAGE_MAX );
		echo '<p class="description">' . esc_html__( 'The paragraph beside the chat.', 'scriptsandpixels-ai-assistant' ) . '</p>';
	}

	/**
	 * One-line setting with the default as its placeholder.
	 *
	 * @param string $field       Setting key.
	 * @param string $id          Input ID.
	 * @param string $placeholder Default text.
	 * @param int    $max         Max characters.
	 */
	private static function render_text_setting( $field, $id, $placeholder, $max ) {
		printf(
			'<input type="text" id="%s" class="large-text" name="%s[%s]" value="%s" placeholder="%s" maxlength="%d" />',
			esc_attr( $id ),
			esc_attr( SP_AI_Assistant_Config::OPTION ),
			esc_attr( $field ),
			esc_attr( (string) SP_AI_Assistant_Config::settings()[ $field ] ),
			esc_attr( $placeholder ),
			(int) $max
		);
	}

	/**
	 * Follow-up name.
	 */
	public static function render_contact_name_field() {
		printf(
			'<input type="text" id="sp-ai-assistant-contact-name" class="regular-text" name="%s[contact_name]" value="%s" placeholder="%s" maxlength="%d" />',
			esc_attr( SP_AI_Assistant_Config::OPTION ),
			esc_attr( (string) SP_AI_Assistant_Config::settings()['contact_name'] ),
			esc_attr( SP_AI_Assistant_Config::site_name() ),
			(int) self::NAME_MAX
		);
		echo '<p class="description">' . esc_html__( 'Who replies to visitors, such as your business or team name. Defaults to the site title.', 'scriptsandpixels-ai-assistant' ) . '</p>';
	}

	/**
	 * Topics, one "key | Label" per line.
	 */
	public static function render_topics_field() {
		$lines = array();
		foreach ( SP_AI_Assistant_Config::topics() as $key => $label ) {
			$lines[] = $key . ' | ' . $label;
		}
		printf(
			'<textarea id="sp-ai-assistant-topics" class="large-text code" rows="%d" name="%s[topics]">%s</textarea>',
			(int) self::TOPICS_MAX,
			esc_attr( SP_AI_Assistant_Config::OPTION ),
			esc_textarea( implode( "\n", $lines ) )
		);
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %d: maximum number of topics. */
				__( 'One per line as key | Label, up to %d. Visitors pick one to start. Each inquiry stores the key, so you can rename a label later but should not change a key. Clear the box to restore the defaults.', 'scriptsandpixels-ai-assistant' ),
				self::TOPICS_MAX
			)
		) . '</p>';
	}

	/**
	 * Knowledge the model may state.
	 */
	public static function render_knowledge_field() {
		printf(
			'<textarea id="sp-ai-assistant-knowledge" class="large-text" rows="12" name="%s[knowledge]">%s</textarea>',
			esc_attr( SP_AI_Assistant_Config::OPTION ),
			esc_textarea( (string) SP_AI_Assistant_Config::settings()['knowledge'] )
		);
		echo '<p class="description">' . esc_html__( 'Facts the assistant may share: what you do, your services or products, published prices, and how quickly you reply. It will not state anything that is not written here. Plain text or Markdown. With Anthropic, this text is sent with every request.', 'scriptsandpixels-ai-assistant' ) . '</p>';
	}

	/**
	 * Off-topic reply.
	 */
	public static function render_off_topic_field() {
		self::render_message_field( 'off_topic_message', 'sp-ai-assistant-off-topic', SP_AI_Assistant_Config::default_off_topic_message() );
		echo '<p class="description">' . esc_html__( 'Shown instead of the model\'s answer when a visitor asks about something unrelated.', 'scriptsandpixels-ai-assistant' ) . '</p>';
	}

	/**
	 * 403 message.
	 */
	public static function render_forbidden_field() {
		self::render_message_field( 'forbidden_message', 'sp-ai-assistant-forbidden', SP_AI_Assistant_Config::default_forbidden_message() );
		echo '<p class="description">' . esc_html__( 'Returned when another website tries to use this assistant.', 'scriptsandpixels-ai-assistant' ) . '</p>';
	}

	/**
	 * One-line message input with the default as its placeholder.
	 *
	 * @param string $field       Setting key.
	 * @param string $id          Input ID.
	 * @param string $placeholder Default text.
	 */
	private static function render_message_field( $field, $id, $placeholder ) {
		printf(
			'<input type="text" id="%s" class="large-text" name="%s[%s]" value="%s" placeholder="%s" maxlength="%d" />',
			esc_attr( $id ),
			esc_attr( SP_AI_Assistant_Config::OPTION ),
			esc_attr( $field ),
			esc_attr( (string) SP_AI_Assistant_Config::settings()[ $field ] ),
			esc_attr( $placeholder ),
			(int) self::MESSAGE_MAX
		);
	}

	/**
	 * What is sent to Anthropic, with links to its policies. Contains <a> tags.
	 *
	 * @return string
	 */
	public static function disclosure() {
		return sprintf(
			/* translators: 1: Anthropic privacy policy URL, 2: Anthropic commercial terms URL. */
			__( 'When the provider is Anthropic, each visitor message, the recent conversation, and the inquiry details collected so far are sent to Anthropic (api.anthropic.com) to generate replies. See Anthropic\'s <a href="%1$s" target="_blank" rel="noopener noreferrer">Privacy Policy</a> and <a href="%2$s" target="_blank" rel="noopener noreferrer">Commercial Terms</a>, and update your site\'s privacy policy before turning it on.', 'scriptsandpixels-ai-assistant' ),
			esc_url( self::ANTHROPIC_PRIVACY_URL ),
			esc_url( self::ANTHROPIC_TERMS_URL )
		);
	}

	/**
	 * Allowed markup for the disclosure.
	 *
	 * @return array
	 */
	private static function link_tags() {
		return array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		);
	}

	/**
	 * Note under a field that a constant controls it.
	 *
	 * @param string $setting Setting name.
	 */
	private static function locked_note( $setting ) {
		if ( ! SP_AI_Assistant_Config::is_locked( $setting ) ) {
			return;
		}
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %s: PHP constant name. */
				__( 'Set by %s in wp-config.php.', 'scriptsandpixels-ai-assistant' ),
				SP_AI_Assistant_Config::CONSTANTS[ $setting ]
			)
		) . '</p>';
	}
}
