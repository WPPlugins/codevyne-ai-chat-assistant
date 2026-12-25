<?php
/**
 * REST endpoints used by the chat widget.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wp-json/codevynewp-ai/v1/.
 */
final class Rest_Api {

	public const NAMESPACE    = 'codevynewp-ai/v1';
	public const NONCE_ACTION = 'codevynewp_ai_chat';
	public const NONCE_HEADER = 'X-CODEVYNEWP-AI-Nonce';

	/** Longest visitor message, in characters. */
	public const MAX_MESSAGE = 1000;

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/session',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'session' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/chat',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'chat' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'args'                => array(
					'token'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'message'  => array(
						'type'     => 'string',
						'required' => true,
					),
					'page_url' => array(
						'type'    => 'string',
						'default' => '',
					),
					'reset'    => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/reset',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reset' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'args'                => array(
					'token' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/lead',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'lead' ),
				'permission_callback' => array( $this, 'check_nonce' ),
			)
		);
	}

	/**
	 * Checks the chat nonce. A custom header is used instead of X-WP-Nonce so that
	 * logged-in and logged-out visitors are treated the same way.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function check_nonce( \WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'x_codevynewp_ai_nonce' );
		if ( '' !== $nonce && wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return true;
		}
		return new \WP_Error( 'codevynewp_ai_bad_nonce', __( 'Your chat session expired. Please reload the page.', 'codevyne-ai-chat-assistant' ), array( 'status' => 403 ) );
	}

	/**
	 * GET /session: a fresh session token and nonce. Never cached, so it works
	 * behind page caching (NitroPack and similar).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function session( \WP_REST_Request $request ) {
		$who = Rate_Limiter::visitor_hash();
		if ( ! Rate_Limiter::hit( 'session', $who, 60, HOUR_IN_SECONDS ) ) {
			return $this->limited();
		}
		$token    = (string) $request->get_param( 'token' );
		$existing = '' !== $token ? Session::verify( $token ) : null;
		$response = new \WP_REST_Response(
			array(
				'token' => $existing ? $token : Session::create_token(),
				'nonce' => wp_create_nonce( self::NONCE_ACTION ),
				'ready' => Settings::has_any_key(),
			)
		);
		$this->no_cache( $response );
		return $response;
	}

	/**
	 * POST /chat: one visitor message.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function chat( \WP_REST_Request $request ) {
		$session_id = Session::verify( (string) $request->get_param( 'token' ) );
		if ( null === $session_id ) {
			return new \WP_Error( 'codevynewp_ai_bad_token', __( 'Your chat session expired. Please start a new chat.', 'codevyne-ai-chat-assistant' ), array( 'status' => 401 ) );
		}

		$message = trim( sanitize_textarea_field( (string) $request->get_param( 'message' ) ) );
		if ( '' === $message ) {
			return new \WP_Error( 'codevynewp_ai_empty', __( 'Please type a question.', 'codevyne-ai-chat-assistant' ), array( 'status' => 400 ) );
		}
		if ( mb_strlen( $message ) > self::MAX_MESSAGE ) {
			return new \WP_Error( 'codevynewp_ai_too_long', __( 'Please keep your question under 1,000 characters.', 'codevyne-ai-chat-assistant' ), array( 'status' => 400 ) );
		}

		if ( ! Settings::has_any_key() ) {
			return new \WP_Error( 'codevynewp_ai_not_ready', __( 'The assistant is not set up yet. Please try again later or contact us directly.', 'codevyne-ai-chat-assistant' ), array( 'status' => 503 ) );
		}

		$who = Rate_Limiter::visitor_hash();
		if ( ! Rate_Limiter::hit( 'chat_h', $who, (int) Settings::get( 'limit_ip_hour' ), HOUR_IN_SECONDS )
			|| ! Rate_Limiter::hit( 'chat_d', $who, (int) Settings::get( 'limit_ip_day' ), DAY_IN_SECONDS ) ) {
			return $this->limited();
		}
		if ( Usage::messages_today() >= (int) Settings::get( 'limit_global_day' ) ) {
			return new \WP_Error( 'codevynewp_ai_busy', __( 'The assistant has answered a lot of questions today. Please try again tomorrow, or contact us directly.', 'codevyne-ai-chat-assistant' ), array( 'status' => 429 ) );
		}
		Usage::count_message();

		if ( $request->get_param( 'reset' ) ) {
			Session::clear( $session_id );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 150 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		try {
			$result = ( new Assistant() )->handle( $session_id, $message, $this->page_url( (string) $request->get_param( 'page_url' ) ) );
		} catch ( \Throwable $e ) {
			self::log_error( $e );
			return new \WP_Error( 'codevynewp_ai_error', __( 'Sorry, something went wrong on our side. Please try again in a minute, or contact us directly.', 'codevyne-ai-chat-assistant' ), array( 'status' => 502 ) );
		}

		// A chat that works means any stored error is out of date.
		self::clear_error();

		$response = new \WP_REST_Response( $result );
		$this->no_cache( $response );
		return $response;
	}

	/**
	 * POST /reset: clears the conversation.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reset( \WP_REST_Request $request ) {
		$session_id = Session::verify( (string) $request->get_param( 'token' ) );
		if ( null !== $session_id ) {
			Session::clear( $session_id );
		}
		$response = new \WP_REST_Response(
			array(
				'token' => Session::create_token(),
			)
		);
		$this->no_cache( $response );
		return $response;
	}

	/**
	 * POST /lead: the call-back form in the chat.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lead( \WP_REST_Request $request ) {
		if ( ! Settings::get( 'lead_capture' ) ) {
			return new \WP_Error( 'codevynewp_ai_off', __( 'The contact form is switched off.', 'codevyne-ai-chat-assistant' ), array( 'status' => 404 ) );
		}
		// Honeypot: real visitors never fill this hidden field.
		if ( '' !== trim( (string) $request->get_param( 'website' ) ) ) {
			return new \WP_REST_Response( array( 'saved' => true ) );
		}
		if ( ! Rate_Limiter::hit( 'lead', Rate_Limiter::visitor_hash(), 5, HOUR_IN_SECONDS ) ) {
			return $this->limited();
		}
		$session_id = Session::verify( (string) $request->get_param( 'token' ) );
		try {
			$lead = Leads::validate(
				array(
					'name'    => $request->get_param( 'name' ),
					'phone'   => $request->get_param( 'phone' ),
					'email'   => $request->get_param( 'email' ),
					'city'    => $request->get_param( 'city' ),
					'topic'   => $request->get_param( 'topic' ),
					'message' => $request->get_param( 'message' ),
					'consent' => $request->get_param( 'consent' ),
				)
			);
		} catch ( \InvalidArgumentException $e ) {
			$messages = array(
				'consent' => __( 'Please tick the box to agree that we can contact you.', 'codevyne-ai-chat-assistant' ),
				'name'    => __( 'Please enter your name.', 'codevyne-ai-chat-assistant' ),
				'phone'   => __( 'Please enter a valid phone number, with the country code.', 'codevyne-ai-chat-assistant' ),
				'email'   => __( 'Please check your email address.', 'codevyne-ai-chat-assistant' ),
				'contact' => __( 'Please enter a phone number or an email address.', 'codevyne-ai-chat-assistant' ),
			);
			$field    = strtok( $e->getMessage(), ':' );
			$text     = $messages[ $field ] ?? $messages['contact'];
			return new \WP_Error( 'codevynewp_ai_invalid', $text, array( 'status' => 400 ) );
		}
		$id = Leads::insert( $lead, 'form', (string) $session_id, $this->page_url( (string) $request->get_param( 'page_url' ) ) );
		if ( ! $id ) {
			return new \WP_Error( 'codevynewp_ai_error', __( 'Sorry, we could not save your details. Please contact us directly.', 'codevyne-ai-chat-assistant' ), array( 'status' => 500 ) );
		}
		$response = new \WP_REST_Response( array( 'saved' => true ) );
		$this->no_cache( $response );
		return $response;
	}

	/**
	 * Keeps only page URLs on this site.
	 *
	 * @param string $url URL from the browser.
	 */
	private function page_url( string $url ): string {
		$url = esc_url_raw( $url );
		if ( '' === $url ) {
			return '';
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return wp_parse_url( $url, PHP_URL_HOST ) === $host ? $url : '';
	}

	/**
	 * The rate-limit error.
	 */
	private function limited(): \WP_Error {
		return new \WP_Error( 'codevynewp_ai_rate_limited', __( 'You have sent a lot of messages. Please wait a while and try again, or contact us directly.', 'codevyne-ai-chat-assistant' ), array( 'status' => 429 ) );
	}

	/**
	 * Tells browsers and caches not to store a response.
	 *
	 * @param \WP_REST_Response $response Response.
	 */
	private function no_cache( \WP_REST_Response $response ): void {
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			if ( $value ) {
				$response->header( $name, $value );
			}
		}
		$response->header( 'X-Robots-Tag', 'noindex' );
	}

	/**
	 * Removes the stored "Last chat error" shown on the settings page.
	 */
	public static function clear_error(): void {
		if ( false !== get_option( 'codevynewp_ai_last_error', false ) ) {
			delete_option( 'codevynewp_ai_last_error' );
		}
	}

	/**
	 * Replaces every saved API key in a text with [key].
	 *
	 * @param string $text Text.
	 */
	public static function mask_keys( string $text ): string {
		foreach ( Settings::all_keys() as $key ) {
			$text = str_replace( $key, '[key]', $text );
		}
		return $text;
	}

	/**
	 * Logs an API error (without the key) when WP_DEBUG_LOG is on, and keeps the last one for the admin page.
	 *
	 * @param \Throwable $e Error.
	 */
	public static function log_error( \Throwable $e ): void {
		// Service errors speak for themselves; for anything else the PHP class helps with debugging.
		$text = $e instanceof \RuntimeException ? $e->getMessage() : get_class( $e ) . ': ' . $e->getMessage();
		$text = mb_substr( self::mask_keys( $text ), 0, 700 );
		update_option(
			'codevynewp_ai_last_error',
			array(
				'time'    => time(),
				'message' => $text,
			),
			false
		);
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( '[Codevyne AI Chat Assistant] ' . $text ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
	}
}
