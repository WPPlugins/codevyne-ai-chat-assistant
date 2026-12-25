<?php
/**
 * Runs when the plugin is deleted. Removes its data only when the admin chose to in settings.
 *
 * Also covers data still under the pmwp_ai_ prefix of early test builds, in case the
 * plugin was updated while inactive and deleted before it ever ran.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'codevynewp_ai_daily_cleanup' );
wp_clear_scheduled_hook( 'pmwp_ai_daily_cleanup' );

$codevynewp_ai_settings = get_option( 'codevynewp_ai_settings', get_option( 'pmwp_ai_settings', array() ) );
if ( empty( $codevynewp_ai_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'codevynewp_ai_', 'pmwp_ai_' ) as $codevynewp_ai_prefix ) {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing this plugin's own tables; names come from fixed strings.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $codevynewp_ai_prefix . 'leads' ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $codevynewp_ai_prefix . 'chats' ) );
	// phpcs:enable

	foreach ( array( 'settings', 'api_key', 'openai_key', 'gemini_key', 'db_version', 'usage', 'last_error', 'last_switch', 'version' ) as $codevynewp_ai_option ) {
		delete_option( $codevynewp_ai_prefix . $codevynewp_ai_option );
	}

	$codevynewp_ai_like = $wpdb->esc_like( $codevynewp_ai_prefix );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing this plugin's own transients.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", '\_transient\_' . $codevynewp_ai_like . '%', '\_transient\_timeout\_' . $codevynewp_ai_like . '%' ) );
}
