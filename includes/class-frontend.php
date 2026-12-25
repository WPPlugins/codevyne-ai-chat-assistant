<?php
/**
 * Front end: shortcode, full-page template, floating buttons.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Outputs the chat, the chat popup and the floating buttons.
 */
final class Frontend {

	public const SHORTCODE = 'codevyne_ai_chat';
	public const TEMPLATE  = 'codevynewp-ai-chat-full-page.php';

	/**
	 * Whether the chat was rendered on this page.
	 *
	 * @var bool
	 */
	private static bool $rendered = false;

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
		// Pages made with early test builds use the old shortcode name.
		add_shortcode( Migration::OLD_SHORTCODE, array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_footer', array( $this, 'floating' ) );
		add_filter( 'theme_page_templates', array( $this, 'add_template' ) );
		add_filter( 'template_include', array( $this, 'load_template' ) );
		add_filter( 'body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Registers scripts and styles; they are enqueued only where the chat shows.
	 */
	public function register_assets(): void {
		self::register_handles();
		if ( is_admin() ) {
			return;
		}
		if ( $this->show_floating_whatsapp() || $this->show_launcher() || $this->popup_wanted() ) {
			wp_enqueue_style( 'codevynewp-ai-floating' );
		}
		if ( $this->popup_wanted() ) {
			wp_enqueue_style( 'codevynewp-ai-chat' );
		}
		// Load the chat stylesheet in the head when the page uses the shortcode, to avoid a flash of unstyled content.
		if ( $this->page_has_chat() ) {
			wp_enqueue_style( 'codevynewp-ai-chat' );
		}
	}

	/**
	 * Registers the script and style handles (safe to call more than once).
	 * Block themes render page content before wp_enqueue_scripts runs, so render() calls this too.
	 */
	private static function register_handles(): void {
		if ( wp_script_is( 'codevynewp-ai-chat', 'registered' ) ) {
			return;
		}
		wp_register_style( 'codevynewp-ai-chat', CODEVYNEWP_AI_URL . 'assets/css/chat.css', array(), CODEVYNEWP_AI_VERSION );
		wp_register_script( 'codevynewp-ai-chat', CODEVYNEWP_AI_URL . 'assets/js/chat.js', array(), CODEVYNEWP_AI_VERSION, true );
		wp_register_style( 'codevynewp-ai-floating', CODEVYNEWP_AI_URL . 'assets/css/floating.css', array(), CODEVYNEWP_AI_VERSION );
		$colors = self::color_css();
		wp_add_inline_style( 'codevynewp-ai-chat', $colors );
		wp_add_inline_style( 'codevynewp-ai-floating', $colors );
	}

	/**
	 * CSS variables for the brand and accent colours chosen in settings.
	 */
	private static function color_css(): string {
		$brand  = (string) Settings::get( 'brand_color' );
		$accent = (string) Settings::get( 'accent_color' );
		$brand  = sanitize_hex_color( $brand ) ? $brand : '#2563eb';
		$accent = sanitize_hex_color( $accent ) ? $accent : '#f59e0b';
		$rgb    = self::rgb( $brand );
		$dark   = sprintf( '#%02x%02x%02x', (int) ( $rgb[0] * 0.82 ), (int) ( $rgb[1] * 0.82 ), (int) ( $rgb[2] * 0.82 ) );
		return sprintf(
			':root{--codevynewp-ai-brand:%1$s;--codevynewp-ai-brand-dark:%2$s;--codevynewp-ai-brand-ring:rgba(%3$d,%4$d,%5$d,.18);--codevynewp-ai-accent:%6$s;}',
			$brand,
			$dark,
			$rgb[0],
			$rgb[1],
			$rgb[2],
			$accent
		);
	}

	/**
	 * Red, green and blue values of a hex colour.
	 *
	 * @param string $hex Colour such as #2563eb or #fff.
	 * @return array{0: int, 1: int, 2: int}
	 */
	private static function rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return array( (int) hexdec( substr( $hex, 0, 2 ) ), (int) hexdec( substr( $hex, 2, 2 ) ), (int) hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * CSS class for the colour theme (light, dark or follow the visitor's device).
	 *
	 * @param string $theme Theme from a shortcode or block, or '' for the setting.
	 */
	public static function theme_class( string $theme = '' ): string {
		if ( ! in_array( $theme, array( 'light', 'dark', 'auto' ), true ) ) {
			$theme = (string) Settings::get( 'theme' );
		}
		return 'codevynewp-ai-theme-' . ( in_array( $theme, array( 'dark', 'auto' ), true ) ? $theme : 'light' );
	}

	/**
	 * [codevyne_ai_chat] shortcode.
	 *
	 * @param array<string, string>|string $atts Attributes: height (CSS height, default 640px) and theme (light, dark or auto).
	 */
	public function shortcode( $atts = array() ): string {
		$atts   = shortcode_atts(
			array(
				'height' => '640px',
				'theme'  => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);
		$height = preg_match( '/^\d{2,4}(px|vh|rem)$/', (string) $atts['height'] ) ? (string) $atts['height'] : '640px';
		return $this->render( false, $height, (string) $atts['theme'] );
	}

	/**
	 * Chat markup. The script builds the inside.
	 *
	 * @param bool   $full_page Whether it fills the screen.
	 * @param string $height    CSS height when embedded.
	 * @param string $theme     light, dark, auto, or '' for the setting.
	 */
	public function render( bool $full_page = false, string $height = '640px', string $theme = '' ): string {
		if ( self::$rendered ) {
			return '';
		}
		$class = 'codevynewp-ai-chat ' . self::theme_class( $theme ) . ( $full_page ? ' codevynewp-ai-chat--full codevynewp-ai-chat--app' : '' );
		$style = $full_page ? '' : ' style="--codevynewp-ai-height:' . esc_attr( $height ) . '"';
		return $this->chat_markup( $class, $style, $full_page ? 'app' : 'inline' );
	}

	/**
	 * Enqueues the chat once and returns the root element. The script builds the inside.
	 *
	 * @param string $classes CSS classes.
	 * @param string $style   Inline style attribute, already escaped.
	 * @param string $mode    inline or popup.
	 */
	private function chat_markup( string $classes, string $style, string $mode ): string {
		self::$rendered = true;

		self::register_handles();
		wp_enqueue_style( 'codevynewp-ai-chat' );
		wp_enqueue_script( 'codevynewp-ai-chat' );
		$config         = $this->config();
		$config['mode'] = $mode;
		wp_add_inline_script( 'codevynewp-ai-chat', 'window.CODEVYNEWP_AI_CONFIG = ' . wp_json_encode( $config ) . ';', 'before' );

		return '<div id="codevynewp-ai-chat" class="' . esc_attr( $classes ) . '"' . $style . ' data-mode="' . esc_attr( $mode ) . '" role="region" aria-label="' . esc_attr( (string) Settings::get( 'assistant_name' ) ) . '">'
			. '<noscript>' . esc_html__( 'Please turn on JavaScript to chat with the assistant.', 'codevyne-ai-chat-assistant' ) . '</noscript>'
			. '</div>';
	}

	/**
	 * Settings passed to the script.
	 *
	 * @return array<string, mixed>
	 */
	private function config(): array {
		$suggestions = array_values(
			array_filter(
				array_map( 'trim', explode( "\n", (string) Settings::get( 'suggestions' ) ) )
			)
		);
		$icon        = Settings::image_url( 'avatar_image_id' );
		if ( '' === $icon ) {
			$icon = (string) get_site_icon_url( 96 );
		}

		return array(
			'restUrl'       => esc_url_raw( rest_url( Rest_Api::NAMESPACE . '/' ) ),
			'assistantName' => (string) Settings::get( 'assistant_name' ),
			'siteName'      => Settings::business_name(),
			'homeUrl'       => esc_url_raw( home_url( '/' ) ),
			'icon'          => $icon ? esc_url_raw( $icon ) : '',
			'greeting'      => Settings::fill( (string) Settings::get( 'greeting' ) ),
			'headline'      => Settings::fill( (string) Settings::get( 'app_headline' ) ),
			'suggestions'   => array_slice( $suggestions, 0, 6 ),
			'disclaimer'    => Settings::fill( (string) Settings::get( 'disclaimer' ) ),
			'whatsappUrl'   => Settings::whatsapp_url(),
			'leadCapture'   => (bool) Settings::get( 'lead_capture' ),
			'leadContact'   => (string) Settings::get( 'lead_contact' ),
			'leadCity'      => (bool) Settings::get( 'lead_ask_city' ),
			'consentText'   => Settings::consent_text(),
			'maxLength'     => Rest_Api::MAX_MESSAGE,
			'i18n'          => array(
				'placeholder'   => __( 'Type your question...', 'codevyne-ai-chat-assistant' ),
				'send'          => __( 'Send', 'codevyne-ai-chat-assistant' ),
				'newChat'       => __( 'New chat', 'codevyne-ai-chat-assistant' ),
				'whatsapp'      => __( 'WhatsApp', 'codevyne-ai-chat-assistant' ),
				'thinking'      => __( 'Thinking...', 'codevyne-ai-chat-assistant' ),
				'error'         => __( 'Sorry, something went wrong. Please try again.', 'codevyne-ai-chat-assistant' ),
				'offline'       => __( 'You seem to be offline. Please check your connection.', 'codevyne-ai-chat-assistant' ),
				'notReady'      => __( 'The assistant is not set up yet. Please contact us directly.', 'codevyne-ai-chat-assistant' ),
				'openPage'      => __( 'Open page', 'codevyne-ai-chat-assistant' ),
				'viewProduct'   => __( 'View product', 'codevyne-ai-chat-assistant' ),
				'onSale'        => __( 'On sale', 'codevyne-ai-chat-assistant' ),
				'outOfStock'    => __( 'Out of stock', 'codevyne-ai-chat-assistant' ),
				'callback'      => __( 'Contact me', 'codevyne-ai-chat-assistant' ),
				'callbackIntro' => __( 'Leave your details and our team will get back to you.', 'codevyne-ai-chat-assistant' ),
				'name'          => __( 'Name', 'codevyne-ai-chat-assistant' ),
				'phone'         => __( 'Phone number', 'codevyne-ai-chat-assistant' ),
				'phoneOptional' => __( 'Phone number (optional)', 'codevyne-ai-chat-assistant' ),
				'email'         => __( 'Email address', 'codevyne-ai-chat-assistant' ),
				'emailOptional' => __( 'Email address (optional)', 'codevyne-ai-chat-assistant' ),
				'eitherContact' => __( 'A phone number or an email address is enough.', 'codevyne-ai-chat-assistant' ),
				'city'          => __( 'City (optional)', 'codevyne-ai-chat-assistant' ),
				'topic'         => __( 'What do you need help with?', 'codevyne-ai-chat-assistant' ),
				'consent'       => __( 'I agree to be contacted about my question.', 'codevyne-ai-chat-assistant' ),
				'submit'        => __( 'Send details', 'codevyne-ai-chat-assistant' ),
				'cancel'        => __( 'Cancel', 'codevyne-ai-chat-assistant' ),
				'leadSaved'     => __( 'Thank you! Our team will contact you soon.', 'codevyne-ai-chat-assistant' ),
				'noSensitive'   => __( 'Please never share passwords or card details in the chat.', 'codevyne-ai-chat-assistant' ),
				'morning'       => __( 'Good morning', 'codevyne-ai-chat-assistant' ),
				'afternoon'     => __( 'Good afternoon', 'codevyne-ai-chat-assistant' ),
				'evening'       => __( 'Good evening', 'codevyne-ai-chat-assistant' ),
				'limitReached'  => __( 'This chat has reached its limit. Start a new chat to continue.', 'codevyne-ai-chat-assistant' ),
				'tooLong'       => __( 'Please keep your question under 1,000 characters.', 'codevyne-ai-chat-assistant' ),
				'close'         => __( 'Close chat', 'codevyne-ai-chat-assistant' ),
				'history'       => __( 'Chat history', 'codevyne-ai-chat-assistant' ),
				'noHistory'     => __( 'Your chats will show here.', 'codevyne-ai-chat-assistant' ),
				'clearHistory'  => __( 'Clear history', 'codevyne-ai-chat-assistant' ),
				'menu'          => __( 'Open menu', 'codevyne-ai-chat-assistant' ),
				'hideMenu'      => __( 'Close menu', 'codevyne-ai-chat-assistant' ),
				'home'          => __( 'Back to the website', 'codevyne-ai-chat-assistant' ),
				'oldChat'       => __( 'This chat is older, so I may not remember the start of it. Ask again with the full details if needed.', 'codevyne-ai-chat-assistant' ),
			),
		);
	}

	/**
	 * Adds the full-page template to the Page Attributes list.
	 *
	 * @param array<string, string> $templates Templates.
	 * @return array<string, string>
	 */
	public function add_template( array $templates ): array {
		$templates[ self::TEMPLATE ] = __( 'AI chat (full page)', 'codevyne-ai-chat-assistant' );
		return $templates;
	}

	/**
	 * Loads the full-page template for pages that use it.
	 *
	 * @param string $template Template path.
	 */
	public function load_template( string $template ): string {
		if ( $this->is_app_page() ) {
			return CODEVYNEWP_AI_DIR . 'templates/full-page.php';
		}
		return $template;
	}

	/**
	 * Whether this request shows the full-screen chat app: a page with the plugin's
	 * template, or the chosen chat page while "Full-screen chat page" is on.
	 */
	private function is_app_page(): bool {
		if ( ! is_page() || is_embed() ) {
			return false;
		}
		if ( self::TEMPLATE === get_page_template_slug( get_queried_object_id() ) ) {
			return true;
		}
		$page_id = (int) Settings::get( 'chat_page_id' );
		return $page_id && Settings::get( 'chat_page_fullscreen' ) && is_page( $page_id );
	}

	/**
	 * Body class on the full-page template.
	 *
	 * @param array<int, string> $classes Classes.
	 * @return array<int, string>
	 */
	public function body_class( array $classes ): array {
		if ( $this->is_app_page() ) {
			$classes[] = 'codevynewp-ai-full-page';
			$classes[] = 'codevynewp-ai-app-page';
			$classes[] = self::theme_class();
		}
		return $classes;
	}

	/**
	 * Whether this request shows the chat page.
	 */
	private function is_chat_page(): bool {
		$page_id = (int) Settings::get( 'chat_page_id' );
		if ( $page_id && is_page( $page_id ) ) {
			return true;
		}
		return is_page() && self::TEMPLATE === get_page_template_slug( get_queried_object_id() );
	}

	/**
	 * Whether to show the floating WhatsApp button.
	 */
	private function show_floating_whatsapp(): bool {
		return ! is_admin() && Settings::get( 'floating_whatsapp' ) && '' !== Settings::whatsapp_url() && ! $this->is_chat_page();
	}

	/**
	 * Whether to show the "Ask AI" button that links to the chat page (the popup replaces it when on).
	 */
	private function show_launcher(): bool {
		$page_id = (int) Settings::get( 'chat_page_id' );
		return ! is_admin() && ! Settings::get( 'chat_popup' ) && Settings::get( 'floating_launcher' ) && $page_id && 'publish' === get_post_status( $page_id ) && ! $this->is_chat_page();
	}

	/**
	 * Whether the chat popup is on for this page. The chat page and pages that already show the chat skip it.
	 */
	private function popup_wanted(): bool {
		if ( is_admin() || ! Settings::get( 'chat_popup' ) || $this->is_chat_page() || is_embed() ) {
			return false;
		}
		if ( $this->page_has_chat() ) {
			return false;
		}
		/**
		 * Filters whether the chat popup shows on the current page.
		 *
		 * @param bool $show Whether to show it.
		 */
		return (bool) apply_filters( 'codevynewp_ai_show_popup', true );
	}

	/**
	 * Whether the current singular page has the chat shortcode or block in its content.
	 */
	private function page_has_chat(): bool {
		$post = get_post();
		if ( ! is_singular() || ! $post ) {
			return false;
		}
		$content = (string) $post->post_content;
		return has_shortcode( $content, self::SHORTCODE ) || has_shortcode( $content, Migration::OLD_SHORTCODE ) || has_block( 'codevynewp-ai/chat', $post ) || has_block( Migration::OLD_BLOCK, $post );
	}

	/**
	 * Floating buttons in the footer.
	 */
	public function floating(): void {
		$popup    = $this->popup_wanted() && ! self::$rendered;
		$whatsapp = $this->show_floating_whatsapp();
		$launcher = $this->show_launcher();
		if ( ! $whatsapp && ! $launcher && ! $popup ) {
			return;
		}
		$side        = 'left' === Settings::get( 'floating_position' ) ? 'left' : 'right';
		$name        = (string) Settings::get( 'assistant_name' );
		$custom_icon = Settings::image_url( 'launcher_image_id' );

		if ( $popup ) {
			echo '<div id="codevynewp-ai-popup" class="codevynewp-ai-popup codevynewp-ai-popup--' . esc_attr( $side . ' ' . self::theme_class() ) . '" role="dialog" aria-label="' . esc_attr( $name ) . '" hidden>';
			echo $this->chat_markup( 'codevynewp-ai-chat codevynewp-ai-chat--popup ' . self::theme_class(), '', 'popup' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in chat_markup().
			echo '</div>';
		}

		echo '<div class="codevynewp-ai-floating codevynewp-ai-floating--' . esc_attr( $side ) . '" aria-label="' . esc_attr__( 'Quick help', 'codevyne-ai-chat-assistant' ) . '">';
		if ( $whatsapp ) {
			printf(
				'<a class="codevynewp-ai-floating__wa" href="%1$s" target="_blank" rel="noopener" aria-label="%2$s">%3$s</a>',
				esc_url( Settings::whatsapp_url() ),
				esc_attr__( 'Chat with us on WhatsApp', 'codevyne-ai-chat-assistant' ),
				self::whatsapp_icon() // phpcs:ignore WordPress.Security.EscapeOutput -- static SVG.
			);
		}
		if ( $launcher ) {
			printf(
				'<a class="codevynewp-ai-floating__ai" href="%1$s">%3$s %2$s</a>',
				esc_url( get_permalink( (int) Settings::get( 'chat_page_id' ) ) ),
				esc_html__( 'Ask AI', 'codevyne-ai-chat-assistant' ),
				'' !== $custom_icon ? '<img class="codevynewp-ai-floating__ai-img" src="' . esc_url( $custom_icon ) . '" alt="" width="24" height="24">' : '<span aria-hidden="true">✨</span>'
			);
		}
		if ( $popup ) {
			$label = trim( (string) Settings::get( 'popup_label' ) );
			printf(
				'<button type="button" id="codevynewp-ai-launcher" class="codevynewp-ai-launcher%1$s%6$s" aria-controls="codevynewp-ai-popup" aria-expanded="false" aria-label="%2$s" title="%2$s">%3$s%4$s%5$s</button>',
				'' !== $label ? ' codevynewp-ai-launcher--label' : '',
				esc_attr( sprintf( /* translators: %s: assistant name */ __( 'Chat with %s', 'codevyne-ai-chat-assistant' ), $name ) ),
				'' !== $custom_icon ? '<img class="codevynewp-ai-launcher__open codevynewp-ai-launcher__img" src="' . esc_url( $custom_icon ) . '" alt="" width="60" height="60">' : '<svg class="codevynewp-ai-launcher__open" viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 3C6.48 3 2 6.94 2 11.8c0 2.47 1.17 4.7 3.05 6.3-.12 1.2-.6 2.5-1.6 3.6-.2.22-.04.58.26.56 2.06-.13 3.73-.9 4.9-1.75 1.05.3 2.18.47 3.39.47 5.52 0 10-3.94 10-8.8S17.52 3 12 3Zm-4.5 10.05a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Zm4.5 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Zm4.5 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5Z"/></svg>',
				'<svg class="codevynewp-ai-launcher__close" viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>',
				'' !== $label ? '<span class="codevynewp-ai-launcher__label">' . esc_html( $label ) . '</span>' : '',
				'' !== $custom_icon ? ' codevynewp-ai-launcher--img' : ''
			);
		}
		echo '</div>';
	}

	/**
	 * WhatsApp logo as inline SVG.
	 */
	public static function whatsapp_icon(): string {
		return '<svg viewBox="0 0 32 32" width="28" height="28" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16.04 3C8.86 3 3.03 8.82 3.03 16c0 2.3.6 4.54 1.75 6.52L3 29l6.65-1.74A12.95 12.95 0 0 0 16.04 29C23.2 29 29 23.18 29 16S23.2 3 16.04 3Zm0 23.64c-1.95 0-3.86-.52-5.53-1.52l-.4-.24-3.95 1.03 1.05-3.85-.26-.4a10.6 10.6 0 0 1-1.63-5.66c0-5.87 4.79-10.65 10.7-10.65 5.88 0 10.66 4.78 10.66 10.65 0 5.87-4.78 10.64-10.64 10.64Zm5.84-7.97c-.32-.16-1.89-.93-2.18-1.04-.3-.1-.5-.16-.72.16-.21.32-.82 1.04-1 1.25-.19.21-.37.24-.69.08-.32-.16-1.35-.5-2.57-1.59-.95-.85-1.59-1.9-1.78-2.22-.18-.32-.02-.49.14-.65.15-.14.32-.37.48-.56.16-.19.21-.32.32-.53.1-.21.05-.4-.03-.56-.08-.16-.72-1.73-.98-2.37-.26-.62-.52-.54-.72-.55h-.61c-.21 0-.56.08-.85.4-.29.32-1.12 1.09-1.12 2.66s1.15 3.09 1.31 3.3c.16.21 2.26 3.45 5.48 4.84.77.33 1.37.53 1.83.68.77.24 1.47.21 2.02.13.62-.09 1.89-.77 2.16-1.52.27-.75.27-1.39.19-1.52-.08-.13-.29-.21-.61-.37Z"/></svg>';
	}
}
