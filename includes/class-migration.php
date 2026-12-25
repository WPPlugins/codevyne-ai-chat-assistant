<?php
/**
 * Moves data saved by early test builds under the old PMWP prefix to the codevynewp prefix.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * One-time move of options, tables, page templates and the cron job from pmwp_ai_ to codevynewp_ai_.
 */
final class Migration {

	/** Prefix used by early test builds. */
	public const OLD_PREFIX = 'pmwp_ai_';

	/** Shortcode used by early test builds, still shown so old pages keep working. */
	public const OLD_SHORTCODE = 'pmwp_ai_chat';

	/** Block name used by early test builds. */
	public const OLD_BLOCK = 'pmwp-ai/chat';

	/** Page template file name used by early test builds. */
	public const OLD_TEMPLATE = 'pmwp-ai-chat-full-page.php';

	/** Options carried over, without the prefix. */
	private const OPTIONS = array( 'settings', 'api_key', 'openai_key', 'gemini_key', 'usage', 'last_switch' );

	/** Options that hold API keys and stay out of autoload. */
	private const KEY_OPTIONS = array( 'api_key', 'openai_key', 'gemini_key' );

	/** Old options that are simply removed. */
	private const DROP_OPTIONS = array( 'version', 'db_version', 'last_error' );

	/** Plugin tables, without the table prefix and the plugin prefix. */
	private const TABLES = array( 'leads', 'chats' );

	/**
	 * Runs the move when data from an older version is found. Cheap when there is none.
	 */
	public static function run(): void {
		if ( false === get_option( self::OLD_PREFIX . 'settings' ) && ! self::has_old_tables() ) {
			return;
		}

		foreach ( self::OPTIONS as $name ) {
			$value = get_option( self::OLD_PREFIX . $name );
			if ( false === $value ) {
				continue;
			}
			$new      = 'codevynewp_ai_' . $name;
			$autoload = ! in_array( $name, self::KEY_OPTIONS, true );
			// The old value is the site owner's real data, so it wins over defaults made on activation.
			delete_option( $new );
			add_option( $new, $value, '', $autoload );
			delete_option( self::OLD_PREFIX . $name );
		}
		foreach ( self::DROP_OPTIONS as $name ) {
			delete_option( self::OLD_PREFIX . $name );
		}

		self::move_tables();

		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- one-time rename of this plugin's own data.
		$pages = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_page_template' AND meta_value = %s", self::OLD_TEMPLATE ) );
		foreach ( $pages as $page_id ) {
			update_post_meta( (int) $page_id, '_wp_page_template', Frontend::TEMPLATE );
		}
		// Open chats and rate-limit counters are short-lived; they start fresh under the new prefix.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_pmwp\\_ai\\_%' OR option_name LIKE '\\_transient\\_timeout\\_pmwp\\_ai\\_%'" );
		// phpcs:enable

		wp_clear_scheduled_hook( self::OLD_PREFIX . 'daily_cleanup' );
		delete_option( 'codevynewp_ai_db_version' );
	}

	/**
	 * Whether a table from an older version is still there.
	 */
	private static function has_old_tables(): bool {
		global $wpdb;
		foreach ( self::TABLES as $table ) {
			if ( self::table_exists( $wpdb->prefix . self::OLD_PREFIX . $table ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Moves the old tables to the new names. Renames them where the database allows it, and
	 * otherwise copies the rows into fresh tables. An old table is removed only once its rows
	 * are all in the new one.
	 */
	private static function move_tables(): void {
		global $wpdb;
		foreach ( self::TABLES as $table ) {
			$old = $wpdb->prefix . self::OLD_PREFIX . $table;
			$new = $wpdb->prefix . 'codevynewp_ai_' . $table;
			if ( ! self::table_exists( $old ) ) {
				continue;
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names built from $wpdb->prefix and fixed strings.
			$old_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$old}`" );
			if ( self::table_exists( $new ) ) {
				if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$new}`" ) > 0 ) {
					continue; // Both hold data: keep the old table rather than lose anything.
				}
				$wpdb->query( "DROP TABLE `{$new}`" );
			}
			$errors = $wpdb->suppress_errors( true );
			$wpdb->query( "RENAME TABLE `{$old}` TO `{$new}`" );
			$wpdb->suppress_errors( $errors );
			if ( self::table_exists( $new ) && ! self::table_exists( $old ) ) {
				continue;
			}
			// Rename not supported (for example on SQLite): copy the rows instead.
			if ( ! self::table_exists( $new ) ) {
				if ( 'leads' === $table ) {
					Leads::create_table();
				} else {
					Chat_Log::create_table();
				}
			}
			$wpdb->query( "INSERT INTO `{$new}` SELECT * FROM `{$old}`" );
			if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$new}`" ) === $old_rows ) {
				$wpdb->query( "DROP TABLE `{$old}`" );
			}
			// phpcs:enable
		}
	}

	/**
	 * Whether a database table exists.
	 *
	 * @param string $table Full table name.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Name of the wp-config.php constant for a service key used by early test builds.
	 *
	 * @param string $provider Service ID.
	 */
	public static function old_key_constant( string $provider ): string {
		return 'PMWP_AI_' . strtoupper( $provider ) . '_API_KEY';
	}
}
