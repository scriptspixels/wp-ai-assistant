<?php
/**
 * Plugin Name: Scripts + Pixels AI Assistant
 * Description: Backend for the S+P Assistant on the homepage: model replies and saved project briefs.
 * Version: 0.1.0
 * Requires at least: 6.8
 * Requires PHP: 7.4
 * Author: Scripts + Pixels
 * Text Domain: sp-ai-assistant
 *
 * @package sp-ai-assistant
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SP_AI_ASSISTANT_VERSION', '0.1.0' );
define( 'SP_AI_ASSISTANT_FILE', __FILE__ );
define( 'SP_AI_ASSISTANT_PATH', plugin_dir_path( __FILE__ ) );
define( 'SP_AI_ASSISTANT_URL', plugin_dir_url( __FILE__ ) );

require_once SP_AI_ASSISTANT_PATH . 'includes/class-sp-ai-assistant-config.php';
require_once SP_AI_ASSISTANT_PATH . 'includes/class-sp-ai-assistant-briefs.php';
require_once SP_AI_ASSISTANT_PATH . 'includes/class-sp-ai-assistant-mailer.php';
require_once SP_AI_ASSISTANT_PATH . 'includes/class-sp-ai-assistant-mock.php';
require_once SP_AI_ASSISTANT_PATH . 'includes/class-sp-ai-assistant-limiter.php';
require_once SP_AI_ASSISTANT_PATH . 'includes/providers/class-sp-ai-assistant-provider-anthropic.php';
require_once SP_AI_ASSISTANT_PATH . 'includes/class-sp-ai-assistant-chat.php';
require_once SP_AI_ASSISTANT_PATH . 'includes/class-sp-ai-assistant-rest.php';
require_once SP_AI_ASSISTANT_PATH . 'includes/class-sp-ai-assistant-settings.php';
require_once SP_AI_ASSISTANT_PATH . 'includes/class-sp-ai-assistant-frontend.php';

SP_AI_Assistant_Briefs::init();
SP_AI_Assistant_Rest::init();
SP_AI_Assistant_Settings::init();
SP_AI_Assistant_Frontend::init();

/**
 * Register the post type before flushing so the admin screens work right after activation.
 */
function sp_ai_assistant_activate() {
	SP_AI_Assistant_Briefs::register_post_type();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'sp_ai_assistant_activate' );

/**
 * Remove the post type's rewrite rules. Saved briefs are kept.
 */
function sp_ai_assistant_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'sp_ai_assistant_deactivate' );
