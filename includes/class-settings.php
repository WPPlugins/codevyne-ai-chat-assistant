<?php
/**
 * Plugin settings storage.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitises the plugin's settings.
 */
final class Settings {

	public const OPTION     = 'codevynewp_ai_settings';
	public const KEY_OPTION = 'codevynewp_ai_api_key';

	/** Longest knowledge text, in characters. */
	public const MAX_KNOWLEDGE = 30000;

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			// Business.
			'business_name'            => '',
			'business_about'           => '',
			'business_topics'          => '',
			'knowledge'                => '',
			'contact_page_id'          => 0,
			// Assistant.
			'assistant_name'           => 'AI Assistant',
			'tone'                     => 'friendly',
			'language'                 => 'visitor',
			'custom_language'          => '',
			'answer_length'            => 'short',
			'extra_instructions'       => '',
			'model'                    => 'claude-opus-5-5',
			'custom_model'             => '',
			'effort'                   => 'low',
			// More AI services, tried in this order when one fails.
			'provider_order'           => array( 'anthropic', 'openai', 'gemini' ),
			'failover'                 => 1,
			'openai_model'             => 'gpt-6.1-terra',
			'openai_custom_model'      => '',
			'gemini_model'             => 'gemini-3.8-flash',
			'gemini_custom_model'      => '',
			'max_turns'                => 15,
			// Knowledge sources.
			'search_post_types'        => array( 'post', 'page' ),
			'search_products'          => 1,
			// Chat look.
			'greeting'                 => "{greeting}! I'm {assistant}, the virtual assistant for {business}. How can I help you today?",
			'suggestions'              => "What do you offer?\nWhat are your opening hours?\nHow can I contact you?",
			'app_headline'             => 'How can we help you today?',
			'disclaimer'               => '',
			'brand_color'              => '#2563eb',
			'accent_color'             => '#f59e0b',
			'theme'                    => 'light',
			'avatar_image_id'          => 0,
			'launcher_image_id'        => 0,
			// Placement.
			'chat_page_id'             => 0,
			'chat_page_fullscreen'     => 1,
			'floating_launcher'        => 0,
			'chat_popup'               => 0,
			'floating_position'        => 'right',
			'popup_label'              => '',
			'whatsapp_number'          => '',
			'whatsapp_message'         => '',
			'floating_whatsapp'        => 0,
			// Leads.
			'lead_capture'             => 1,
			'lead_contact'             => 'phone_or_email',
			'lead_ask_city'            => 0,
			'lead_notify_email'        => '',
			'consent_text'             => '',
			// Chat history.
			'log_chats'                => 0,
			'log_days'                 => 30,
			// Limits and privacy.
			'limit_ip_hour'            => 30,
			'limit_ip_day'             => 100,
			'limit_global_day'         => 1000,
			'trust_proxy_header'       => '',
			'delete_data_on_uninstall' => 0,
		);
	}

	/**
	 * Tone choices.
	 *
	 * @return array<string, string>
	 */
	public static function tones(): array {
		return array(
			'friendly'     => __( 'Friendly and warm', 'codevyne-ai-chat-assistant' ),
			'professional' => __( 'Professional and polite', 'codevyne-ai-chat-assistant' ),
			'casual'       => __( 'Casual and relaxed', 'codevyne-ai-chat-assistant' ),
			'enthusiastic' => __( 'Enthusiastic and upbeat', 'codevyne-ai-chat-assistant' ),
			'concise'      => __( 'Short and to the point', 'codevyne-ai-chat-assistant' ),
		);
	}

	/**
	 * Language choices.
	 *
	 * @return array<string, string>
	 */
	public static function languages(): array {
		return array(
			'visitor' => __( "Reply in the visitor's language", 'codevyne-ai-chat-assistant' ),
			'site'    => __( "Always reply in the site's language", 'codevyne-ai-chat-assistant' ),
			'custom'  => __( 'Always reply in this language:', 'codevyne-ai-chat-assistant' ),
		);
	}

	/**
	 * Answer length choices.
	 *
	 * @return array<string, string>
	 */
	public static function lengths(): array {
		return array(
			'short'    => __( 'Short (about 40 to 100 words)', 'codevyne-ai-chat-assistant' ),
			'medium'   => __( 'Medium (about 80 to 180 words)', 'codevyne-ai-chat-assistant' ),
			'detailed' => __( 'Detailed when needed (up to about 300 words)', 'codevyne-ai-chat-assistant' ),
		);
	}

	/**
	 * Which contact detail a lead needs.
	 *
	 * @return array<string, string>
	 */
	public static function lead_contacts(): array {
		return array(
			'phone_or_email' => __( 'Phone or email (either one)', 'codevyne-ai-chat-assistant' ),
			'phone'          => __( 'Phone number', 'codevyne-ai-chat-assistant' ),
			'email'          => __( 'Email address', 'codevyne-ai-chat-assistant' ),
			'both'           => __( 'Phone and email', 'codevyne-ai-chat-assistant' ),
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * The business name: the setting, or the site title.
	 */
	public static function business_name(): string {
		$name = trim( (string) self::get( 'business_name' ) );
		if ( '' === $name ) {
			$name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		}
		return '' !== $name ? $name : __( 'our business', 'codevyne-ai-chat-assistant' );
	}

	/**
	 * Replaces {business}, {assistant} and {site} in a text.
	 *
	 * @param string $text Text.
	 */
	public static function fill( string $text ): string {
		return strtr(
			$text,
			array(
				'{business}'  => self::business_name(),
				'{assistant}' => (string) self::get( 'assistant_name' ),
				'{site}'      => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);
	}

	/**
	 * The consent sentence under the lead form.
	 */
	public static function consent_text(): string {
		$text = trim( (string) self::get( 'consent_text' ) );
		if ( '' === $text ) {
			/* translators: %s: business name. */
			return sprintf( __( 'I agree that %s can contact me about my question.', 'codevyne-ai-chat-assistant' ), self::business_name() );
		}
		return self::fill( $text );
	}

	/**
	 * Post types the assistant may search, limited to public types that exist.
	 *
	 * @return array<int, string>
	 */
	public static function search_post_types(): array {
		$chosen = (array) self::get( 'search_post_types' );
		$public = get_post_types( array( 'public' => true ) );
		$types  = array_values( array_intersect( array_map( 'strval', $chosen ), array_keys( $public ) ) );
		$types  = array_values( array_diff( $types, array( 'attachment', 'product' ) ) );
		/**
		 * Filters the post types the assistant searches and reads.
		 *
		 * @param array<int, string> $types Post type names.
		 */
		return array_values( (array) apply_filters( 'codevynewp_ai_search_post_types', $types ) );
	}

	/**
	 * Whether WooCommerce product search is on and WooCommerce is active.
	 */
	public static function products_enabled(): bool {
		return (bool) self::get( 'search_products' ) && Products::available();
	}

	/**
	 * The contact page URL, or an empty string.
	 */
	public static function contact_url(): string {
		$id = absint( self::get( 'contact_page_id' ) );
		if ( ! $id || 'publish' !== get_post_status( $id ) ) {
			return '';
		}
		$url = get_permalink( $id );
		return $url ? (string) $url : '';
	}

	/**
	 * The Anthropic API key: the CODEVYNEWP_AI_ANTHROPIC_API_KEY constant wins over the saved option.
	 */
	public static function api_key(): string {
		return self::provider_key( 'anthropic' );
	}

	/**
	 * Whether the Anthropic key comes from wp-config.php.
	 */
	public static function api_key_from_constant(): bool {
		return self::provider_key_from_constant( 'anthropic' );
	}

	/**
	 * Option that holds a service's API key (not autoloaded).
	 *
	 * @param string $provider Service ID.
	 */
	public static function key_option( string $provider ): string {
		return 'anthropic' === $provider ? self::KEY_OPTION : 'codevynewp_ai_' . $provider . '_key';
	}

	/**
	 * wp-config.php constant that can hold a service's API key.
	 *
	 * @param string $provider Service ID.
	 */
	public static function key_constant( string $provider ): string {
		$name = 'CODEVYNEWP_AI_' . strtoupper( $provider ) . '_API_KEY';
		$old  = Migration::old_key_constant( $provider );
		// wp-config.php files written for early test builds (PMWP_AI_ names) still work.
		return ( ! defined( $name ) && defined( $old ) ) ? $old : $name;
	}

	/**
	 * A service's API key: the constant wins over the saved option.
	 *
	 * @param string $provider Service ID: anthropic, openai or gemini.
	 */
	public static function provider_key( string $provider ): string {
		if ( self::provider_key_from_constant( $provider ) ) {
			return (string) constant( self::key_constant( $provider ) );
		}
		return (string) get_option( self::key_option( $provider ), '' );
	}

	/**
	 * Whether a service's key comes from wp-config.php.
	 *
	 * @param string $provider Service ID.
	 */
	public static function provider_key_from_constant( string $provider ): bool {
		$name = self::key_constant( $provider );
		return defined( $name ) && is_string( constant( $name ) ) && '' !== constant( $name );
	}

	/**
	 * Whether at least one AI service has a key.
	 */
	public static function has_any_key(): bool {
		foreach ( array_keys( Providers::classes() ) as $provider ) {
			if ( '' !== self::provider_key( $provider ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * All saved API keys (used to keep them out of error messages).
	 *
	 * @return array<int, string>
	 */
	public static function all_keys(): array {
		$keys = array();
		foreach ( array_keys( Providers::classes() ) as $provider ) {
			$key = self::provider_key( $provider );
			if ( '' !== $key ) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	/**
	 * The Claude model ID to call.
	 */
	public static function model(): string {
		return Claude::model();
	}

	/**
	 * The WhatsApp click-to-chat link, or an empty string.
	 */
	public static function whatsapp_url(): string {
		$number = preg_replace( '/\D+/', '', (string) self::get( 'whatsapp_number' ) );
		if ( '' === $number ) {
			return '';
		}
		$url     = 'https://wa.me/' . $number;
		$message = trim( self::fill( (string) self::get( 'whatsapp_message' ) ) );
		if ( '' !== $message ) {
			$url .= '?text=' . rawurlencode( $message );
		}
		return $url;
	}

	/**
	 * A hex colour, or the fallback.
	 *
	 * @param mixed  $value    Raw value.
	 * @param string $fallback Fallback colour.
	 */
	private static function color( $value, string $fallback ): string {
		$color = sanitize_hex_color( (string) $value );
		return $color ? $color : $fallback;
	}

	/**
	 * Sanitises settings submitted from the admin page.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$input    = is_array( $input ) ? wp_unslash( $input ) : array();
		$defaults = self::defaults();
		$out      = array();

		$model        = isset( $input['model'] ) ? sanitize_text_field( $input['model'] ) : $defaults['model'];
		$out['model'] = array_key_exists( $model, Claude::models() ) ? $model : $defaults['model'];

		$custom              = isset( $input['custom_model'] ) ? sanitize_text_field( $input['custom_model'] ) : '';
		$out['custom_model'] = preg_match( '/^[a-z0-9.\-]{0,64}$/', $custom ) ? $custom : '';

		foreach ( array( Openai::class, Gemini::class ) as $class ) {
			$prefix                          = $class::setting_prefix();
			$chosen                          = isset( $input[ $prefix . 'model' ] ) ? sanitize_text_field( $input[ $prefix . 'model' ] ) : $defaults[ $prefix . 'model' ];
			$out[ $prefix . 'model' ]        = array_key_exists( $chosen, $class::models() ) ? $chosen : $defaults[ $prefix . 'model' ];
			$custom                          = isset( $input[ $prefix . 'custom_model' ] ) ? sanitize_text_field( $input[ $prefix . 'custom_model' ] ) : '';
			$out[ $prefix . 'custom_model' ] = preg_match( '/^[a-z0-9.\-]{0,64}$/', $custom ) ? $custom : '';
		}
		$out['provider_order'] = Providers::clean_order( isset( $input['provider_order'] ) && is_array( $input['provider_order'] ) ? array_map( 'sanitize_key', $input['provider_order'] ) : $defaults['provider_order'] );

		$effort        = isset( $input['effort'] ) ? sanitize_key( $input['effort'] ) : $defaults['effort'];
		$out['effort'] = in_array( $effort, array( 'low', 'medium', 'high' ), true ) ? $effort : $defaults['effort'];

		$choices = array(
			'tone'          => self::tones(),
			'language'      => self::languages(),
			'answer_length' => self::lengths(),
			'lead_contact'  => self::lead_contacts(),
			'theme'         => array(
				'light' => '',
				'dark'  => '',
				'auto'  => '',
			),
		);
		foreach ( $choices as $key => $options ) {
			$value       = isset( $input[ $key ] ) ? sanitize_key( $input[ $key ] ) : $defaults[ $key ];
			$out[ $key ] = array_key_exists( $value, $options ) ? $value : $defaults[ $key ];
		}

		$texts = array(
			'business_name'      => 100,
			'assistant_name'     => 60,
			'custom_language'    => 40,
			'whatsapp_message'   => 200,
			'lead_notify_email'  => 190,
			'trust_proxy_header' => 40,
			'popup_label'        => 30,
			'app_headline'       => 80,
			'consent_text'       => 200,
		);
		foreach ( $texts as $key => $max ) {
			$value       = isset( $input[ $key ] ) ? sanitize_text_field( (string) $input[ $key ] ) : (string) $defaults[ $key ];
			$out[ $key ] = mb_substr( $value, 0, $max );
		}
		if ( '' === $out['assistant_name'] ) {
			$out['assistant_name'] = $defaults['assistant_name'];
		}
		if ( '' === $out['app_headline'] ) {
			$out['app_headline'] = $defaults['app_headline'];
		}
		$out['floating_position']  = isset( $input['floating_position'] ) && 'left' === $input['floating_position'] ? 'left' : 'right';
		$out['lead_notify_email']  = is_email( $out['lead_notify_email'] ) ? $out['lead_notify_email'] : '';
		$out['trust_proxy_header'] = in_array( $out['trust_proxy_header'], array( '', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ), true ) ? $out['trust_proxy_header'] : '';

		$areas = array(
			'business_about'     => 2000,
			'business_topics'    => 1000,
			'knowledge'          => self::MAX_KNOWLEDGE,
			'extra_instructions' => 3000,
			'greeting'           => 500,
			'suggestions'        => 600,
			'disclaimer'         => 500,
		);
		foreach ( $areas as $key => $max ) {
			$value       = isset( $input[ $key ] ) ? sanitize_textarea_field( (string) $input[ $key ] ) : (string) $defaults[ $key ];
			$out[ $key ] = mb_substr( $value, 0, $max );
		}

		$out['whatsapp_number'] = isset( $input['whatsapp_number'] ) ? substr( (string) preg_replace( '/\D+/', '', (string) $input['whatsapp_number'] ), 0, 15 ) : '';
		$out['brand_color']     = self::color( $input['brand_color'] ?? '', $defaults['brand_color'] );
		$out['accent_color']    = self::color( $input['accent_color'] ?? '', $defaults['accent_color'] );

		$types                    = isset( $input['search_post_types'] ) && is_array( $input['search_post_types'] ) ? array_map( 'sanitize_key', $input['search_post_types'] ) : array();
		$out['search_post_types'] = array_values( array_diff( array_intersect( $types, array_keys( get_post_types( array( 'public' => true ) ) ) ), array( 'attachment', 'product' ) ) );

		$ints = array(
			'max_turns'        => array( 3, 50 ),
			'chat_page_id'     => array( 0, PHP_INT_MAX ),
			'contact_page_id'  => array( 0, PHP_INT_MAX ),
			'log_days'         => array( 1, 365 ),
			'limit_ip_hour'    => array( 1, 1000 ),
			'limit_ip_day'     => array( 1, 10000 ),
			'limit_global_day' => array( 1, 1000000 ),
		);
		foreach ( $ints as $key => $range ) {
			$value       = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : $defaults[ $key ];
			$out[ $key ] = max( $range[0], min( $range[1], $value ) );
		}

		foreach ( array( 'avatar_image_id', 'launcher_image_id' ) as $key ) {
			$id          = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : 0;
			$out[ $key ] = $id && wp_attachment_is_image( $id ) ? $id : 0;
		}

		foreach ( array( 'search_products', 'floating_whatsapp', 'floating_launcher', 'chat_page_fullscreen', 'chat_popup', 'lead_capture', 'lead_ask_city', 'log_chats', 'failover', 'delete_data_on_uninstall' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		return $out;
	}

	/**
	 * URL of an image chosen in settings, or '' when none is set or it was deleted.
	 *
	 * @param string $key  Setting key (avatar_image_id or launcher_image_id).
	 * @param string $size Image size.
	 */
	public static function image_url( string $key, string $size = 'thumbnail' ): string {
		$id = absint( self::get( $key ) );
		if ( ! $id ) {
			return '';
		}
		$url = wp_get_attachment_image_url( $id, $size );
		return $url ? (string) $url : '';
	}

	/**
	 * Saves a new Anthropic API key (empty input keeps the current key).
	 *
	 * @param string $key New key.
	 */
	public static function save_api_key( string $key ): void {
		self::save_provider_key( 'anthropic', $key );
	}

	/**
	 * Saves a new API key for a service (empty input keeps the current key).
	 *
	 * @param string $provider Service ID.
	 * @param string $key      New key.
	 */
	public static function save_provider_key( string $provider, string $key ): void {
		$key    = trim( $key );
		$option = self::key_option( $provider );
		if ( '' === $key ) {
			return;
		}
		if ( false === get_option( $option ) ) {
			add_option( $option, $key, '', false );
		} else {
			update_option( $option, $key, false );
		}
	}
}
