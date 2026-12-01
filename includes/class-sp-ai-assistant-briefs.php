<?php
/**
 * Saved inquiries: the private spaia_inquiry post type and its admin list.
 *
 * Briefs are created by the submit route, never from the admin screen.
 * Only administrators can see, edit, or delete them.
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brief storage.
 */
class SP_AI_Assistant_Briefs {

	const POST_TYPE = 'spaia_inquiry';

	/**
	 * Post type and meta prefix used before 0.1.0 was submitted to WordPress.org.
	 * Existing inquiries are moved to the current names once.
	 */
	const LEGACY_POST_TYPE = 'sp_brief';

	const LEGACY_META_PREFIX = '_sp_';

	const DB_VERSION_OPTION = 'sp_ai_assistant_db_version';

	const DB_VERSION = 2;

	const META_KEYS = array(
		'_spaia_status',
		'_spaia_topic',
		'_spaia_project',
		'_spaia_contact_first_name',
		'_spaia_contact_last_name',
		'_spaia_contact_email',
		'_spaia_company',
		'_spaia_platform',
		'_spaia_direction',
		'_spaia_integrations',
		'_spaia_timeline',
		'_spaia_budget',
		'_spaia_submission_id',
		'_spaia_email_status',
		'_spaia_model',
	);

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_migrate' ), 1 );
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'config_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'email_failed_notice' ) );
	}

	/**
	 * Move inquiries saved under the old sp_brief post type and _sp_ meta keys to the current
	 * names, and drop the old rate-limit transients. Runs once per site.
	 */
	public static function maybe_migrate() {
		if ( (int) get_option( self::DB_VERSION_OPTION, 0 ) >= self::DB_VERSION ) {
			return;
		}

		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( $wpdb->posts, array( 'post_type' => self::POST_TYPE ), array( 'post_type' => self::LEGACY_POST_TYPE ) );

		foreach ( self::META_KEYS as $key ) {
			$legacy = self::LEGACY_META_PREFIX . substr( $key, strlen( '_spaia_' ) );
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id SET pm.meta_key = %s WHERE pm.meta_key = %s AND p.post_type = %s",
					$key,
					$legacy,
					self::POST_TYPE
				)
			);
		}

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_sp_ai_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_sp_ai_' ) . '%'
			)
		);
		// phpcs:enable

		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'posts' );
			wp_cache_flush_group( 'post_meta' );
		} else {
			wp_cache_flush();
		}
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Save a confirmed inquiry. Title is "AI-{ID} — {subject}"; content is the summary plus transcript.
	 *
	 * @param array       $brief         Sanitized brief (see SP_AI_Assistant_Rest::sanitize_brief()).
	 * @param string|null $topic         Topic key.
	 * @param array       $messages      Sanitized transcript: [ { role, text } ].
	 * @param string      $submission_id Frontend submission ID.
	 * @return int Post ID, or 0 on failure.
	 */
	public static function create( array $brief, $topic, array $messages, $submission_id ) {
		// Fields are already tag-stripped plain text; kses would only entity-encode characters like "&".
		$had_kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $had_kses ) {
			kses_remove_filters();
		}

		$post_id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $brief['project'],
				'post_content' => self::content( $brief['summary'], $messages ),
				'meta_input'   => array(
					'_spaia_status'        => 'new',
					'_spaia_topic'         => (string) $topic,
					'_spaia_project'       => $brief['project'],
					'_spaia_contact_first_name' => $brief['contact']['first_name'],
					'_spaia_contact_last_name'  => $brief['contact']['last_name'],
					'_spaia_contact_email'      => $brief['contact']['email'],
					'_spaia_company'            => $brief['company'],
					'_spaia_platform'           => $brief['platform'],
					'_spaia_direction'          => $brief['direction'],
					'_spaia_integrations'       => $brief['integrations'],
					'_spaia_timeline'           => $brief['timeline'],
					'_spaia_budget'             => $brief['budget'],
					'_spaia_submission_id'      => $submission_id,
					'_spaia_model'              => 'mock' === SP_AI_Assistant_Config::provider() ? 'mock' : SP_AI_Assistant_Config::model(),
				),
			),
			true
		);
		if ( ! is_wp_error( $post_id ) && $post_id ) {
			wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => self::ref( $post_id ) . ( '' !== $brief['project'] ? ' — ' . $brief['project'] : '' ),
				)
			);
		}

		if ( $had_kses ) {
			kses_init_filters();
		}

		return is_wp_error( $post_id ) ? 0 : (int) $post_id;
	}

	/**
	 * Brief already saved for a submission ID (so a retried submit doesn't duplicate).
	 *
	 * @param string $submission_id Frontend submission ID.
	 * @return int Post ID, or 0.
	 */
	public static function find_by_submission_id( $submission_id ) {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'any',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_key'         => '_spaia_submission_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $submission_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Plain-text post content: summary, then the conversation.
	 *
	 * @param string $summary  Brief summary.
	 * @param array  $messages Transcript: [ { role, text } ].
	 * @return string
	 */
	private static function content( $summary, array $messages ) {
		$lines = array( __( 'Summary', 'scriptsandpixels-ai-assistant' ), '', '' !== $summary ? $summary : '—', '', __( 'Transcript', 'scriptsandpixels-ai-assistant' ), '' );
		foreach ( $messages as $message ) {
			$speaker = 'user' === $message['role'] ? __( 'Visitor', 'scriptsandpixels-ai-assistant' ) : __( 'Assistant', 'scriptsandpixels-ai-assistant' );
			$lines[] = $speaker . ': ' . $message['text'];
			$lines[] = '';
		}
		return trim( implode( "\n", $lines ) );
	}

	/**
	 * Status labels, keyed by the stored _sp_status value.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'new'       => __( 'New', 'scriptsandpixels-ai-assistant' ),
			'contacted' => __( 'Contacted', 'scriptsandpixels-ai-assistant' ),
			'closed'    => __( 'Closed', 'scriptsandpixels-ai-assistant' ),
			'spam'      => __( 'Spam', 'scriptsandpixels-ai-assistant' ),
		);
	}

	/**
	 * Topic labels, keyed by the frontend topic key. The welcome cards send these labels as the
	 * visitor's first message.
	 *
	 * @return array
	 */
	public static function topics() {
		return SP_AI_Assistant_Config::topics();
	}

	/**
	 * Private post type, visible in admin to administrators only.
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Inquiries', 'scriptsandpixels-ai-assistant' ),
					'singular_name'      => __( 'Inquiry', 'scriptsandpixels-ai-assistant' ),
					'menu_name'          => __( 'AI Assistant', 'scriptsandpixels-ai-assistant' ),
					'all_items'          => __( 'Inquiries', 'scriptsandpixels-ai-assistant' ),
					'edit_item'          => __( 'Edit Inquiry', 'scriptsandpixels-ai-assistant' ),
					'view_item'          => __( 'View Inquiry', 'scriptsandpixels-ai-assistant' ),
					'search_items'       => __( 'Search Inquiries', 'scriptsandpixels-ai-assistant' ),
					'not_found'          => __( 'No inquiries yet.', 'scriptsandpixels-ai-assistant' ),
					'not_found_in_trash' => __( 'No inquiries in Trash.', 'scriptsandpixels-ai-assistant' ),
				),
				'description'         => __( 'Inquiries submitted through the AI Assistant.', 'scriptsandpixels-ai-assistant' ),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'menu_position'       => 26,
				'menu_icon'           => 'dashicons-clipboard',
				'supports'            => array( 'title', 'editor' ),
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => true,
				'delete_with_user'    => false,
				'map_meta_cap'        => true,
				'capabilities'        => array(
					'create_posts'           => 'do_not_allow',
					'edit_posts'             => 'manage_options',
					'edit_others_posts'      => 'manage_options',
					'edit_published_posts'   => 'manage_options',
					'edit_private_posts'     => 'manage_options',
					'publish_posts'          => 'manage_options',
					'read_private_posts'     => 'manage_options',
					'delete_posts'           => 'manage_options',
					'delete_others_posts'    => 'manage_options',
					'delete_published_posts' => 'manage_options',
					'delete_private_posts'   => 'manage_options',
				),
			)
		);
	}

	/**
	 * Brief fields are private meta (leading underscore), editable only by administrators.
	 */
	public static function register_meta() {
		foreach ( self::META_KEYS as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => '_spaia_contact_email' === $key ? 'sanitize_email' : 'sanitize_text_field',
					'auth_callback'     => static function () {
						return current_user_can( 'manage_options' );
					},
				)
			);
		}
	}

	/**
	 * List columns: Ref, Project (title), First name, Last name, Email, Topic, Status, Received.
	 *
	 * @param array $columns Default columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		return array(
			'cb'            => $columns['cb'] ?? '<input type="checkbox" />',
			'sp_ref'        => __( 'Ref', 'scriptsandpixels-ai-assistant' ),
			'title'         => __( 'Subject', 'scriptsandpixels-ai-assistant' ),
			'sp_first_name' => __( 'First name', 'scriptsandpixels-ai-assistant' ),
			'sp_last_name'  => __( 'Last name', 'scriptsandpixels-ai-assistant' ),
			'sp_email'      => __( 'Email', 'scriptsandpixels-ai-assistant' ),
			'sp_topic'      => __( 'Topic', 'scriptsandpixels-ai-assistant' ),
			'sp_status'     => __( 'Status', 'scriptsandpixels-ai-assistant' ),
			'date'          => __( 'Received', 'scriptsandpixels-ai-assistant' ),
		);
	}

	/**
	 * Output for the custom columns.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Brief ID.
	 */
	public static function render_column( $column, $post_id ) {
		switch ( $column ) {
			case 'sp_ref':
				echo esc_html( self::ref( $post_id ) );
				break;

			case 'sp_first_name':
				echo esc_html( get_post_meta( $post_id, '_spaia_contact_first_name', true ) );
				break;

			case 'sp_last_name':
				echo esc_html( get_post_meta( $post_id, '_spaia_contact_last_name', true ) );
				break;

			case 'sp_email':
				$email = get_post_meta( $post_id, '_spaia_contact_email', true );
				if ( $email ) {
					printf( '<a href="%s">%s</a>', esc_url( 'mailto:' . $email ), esc_html( $email ) );
				}
				break;

			case 'sp_topic':
				$topics = self::topics();
				$topic  = get_post_meta( $post_id, '_spaia_topic', true );
				echo esc_html( $topics[ $topic ] ?? ( '' !== (string) $topic ? $topic : '—' ) );
				break;

			case 'sp_status':
				$statuses = self::statuses();
				$status   = get_post_meta( $post_id, '_spaia_status', true );
				echo esc_html( $statuses[ $status ] ?? $statuses['new'] );
				break;
		}
	}

	/**
	 * Reference shown to the visitor and in the inbox, e.g. AI-1042.
	 *
	 * @param int $post_id Brief ID.
	 * @return string
	 */
	public static function ref( $post_id ) {
		return 'AI-' . absint( $post_id );
	}

	/**
	 * "First Last" for display.
	 *
	 * @param int $post_id Brief ID.
	 * @return string
	 */
	public static function contact_name( $post_id ) {
		return trim( get_post_meta( $post_id, '_spaia_contact_first_name', true ) . ' ' . get_post_meta( $post_id, '_spaia_contact_last_name', true ) );
	}

	/**
	 * Warn administrators on the Briefs and Settings screens when a real provider has no API key.
	 */
	public static function config_notice() {
		if ( SP_AI_Assistant_Config::is_ready() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( self::POST_TYPE !== $screen->post_type && false === strpos( $screen->id, SP_AI_Assistant_Settings::PAGE ) ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'AI Assistant: the selected provider is not configured (no API key is saved), so the assistant reports itself unavailable.', 'scriptsandpixels-ai-assistant' ),
			esc_url( SP_AI_Assistant_Settings::url() ),
			esc_html__( 'Add a key in Settings.', 'scriptsandpixels-ai-assistant' )
		);
	}

	/**
	 * List briefs whose notification email failed, on the Briefs screens.
	 */
	public static function email_failed_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_spaia_email_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => 'failed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( ! $ids ) {
			return;
		}
		$links = array_map(
			static fn( $id ) => sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ), esc_html( self::ref( $id ) ) ),
			$ids
		);
		printf(
			'<div class="notice notice-error"><p>%s %s</p></div>',
			esc_html__( 'AI Assistant: the notification email failed for these inquiries. Check your site\'s email delivery, then follow up manually:', 'scriptsandpixels-ai-assistant' ),
			wp_kses( implode( ', ', $links ), array( 'a' => array( 'href' => array() ) ) )
		);
	}
}
