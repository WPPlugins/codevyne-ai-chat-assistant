<?php
/**
 * Plugin bootstrap.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin's parts to WordPress hooks.
 */
final class Plugin {

	/** Daily clean-up of old chat logs. */
	public const CRON_HOOK = 'codevynewp_ai_daily_cleanup';

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Returns the plugin instance, creating it on first call.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks.
	 */
	private function __construct() {
		Migration::run();

		if ( get_option( 'codevynewp_ai_version' ) !== CODEVYNEWP_AI_VERSION ) {
			// A new version may fix the problem behind the last saved chat error, so start clean.
			delete_option( 'codevynewp_ai_last_error' );
			update_option( 'codevynewp_ai_version', CODEVYNEWP_AI_VERSION, false );
		}

		if ( get_option( 'codevynewp_ai_db_version' ) !== CODEVYNEWP_AI_DB_VERSION ) {
			self::create_tables();
		}

		( new Rest_Api() )->register();
		( new Frontend() )->register();
		( new Block() )->register();

		add_action( self::CRON_HOOK, array( Chat_Log::class, 'delete_expired' ) );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}

		if ( is_admin() ) {
			( new Admin() )->register();
		}
	}

	/**
	 * Creates or updates the plugin's tables.
	 */
	public static function create_tables(): void {
		Leads::create_table();
		Chat_Log::create_table();
		update_option( 'codevynewp_ai_db_version', CODEVYNEWP_AI_DB_VERSION );
	}

	/**
	 * Activation: creates the tables and default settings.
	 */
	public static function activate(): void {
		Migration::run();
		self::create_tables();
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults() );
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Deactivation: stops the scheduled clean-up.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}
}
