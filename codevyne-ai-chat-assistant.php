<?php
/**
 * Plugin Name:       Codevyne AI Chat Assistant
 * Description:       An AI chat assistant for any business website. It answers visitor questions from your pages, posts, WooCommerce products and your own FAQ, collects leads and hands off to WhatsApp. Uses Claude, ChatGPT or Gemini with your own API key, and switches service automatically if one fails.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      8.2
 * Author:            Pradeep Maurya
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codevyne-ai-chat-assistant
 * Domain Path:       /languages
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

defined( 'ABSPATH' ) || exit;

// Another copy of this plugin (for example an earlier test build in a different folder) is already loaded.
if ( defined( 'CODEVYNEWP_AI_FILE' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Two copies of Codevyne AI Chat Assistant are active. Only the first one runs. Deactivate and delete the older copy; your settings, leads and chats are kept.', 'codevyne-ai-chat-assistant' ) . '</p></div>';
		}
	);
	return;
}

define( 'CODEVYNEWP_AI_VERSION', '1.0.0' );
define( 'CODEVYNEWP_AI_DB_VERSION', '1' );
define( 'CODEVYNEWP_AI_FILE', __FILE__ );
define( 'CODEVYNEWP_AI_DIR', plugin_dir_path( __FILE__ ) );
define( 'CODEVYNEWP_AI_URL', plugin_dir_url( __FILE__ ) );

if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Codevyne AI Chat Assistant needs PHP 8.2 or newer. Ask your host to upgrade PHP, then activate the plugin again.', 'codevyne-ai-chat-assistant' ) . '</p></div>';
		}
	);
	return;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Codevynewp\\AIChat\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$name = substr( $class_name, strlen( $prefix ) );
		$file = CODEVYNEWP_AI_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'Codevynewp\\AIChat\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Codevynewp\\AIChat\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Codevynewp\\AIChat\\Plugin', 'instance' ) );
