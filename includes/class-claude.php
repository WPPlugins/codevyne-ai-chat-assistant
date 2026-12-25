<?php
/**
 * Claude (Anthropic Messages API), called through the WordPress HTTP API.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Sends Messages API requests to Claude.
 */
final class Claude extends Provider {

	/**
	 * Short ID used in settings.
	 */
	public static function id(): string {
		return 'anthropic';
	}

	/**
	 * Name shown to the site owner.
	 */
	public static function name(): string {
		return 'Claude';
	}

	/**
	 * Company that runs the service.
	 */
	public static function company(): string {
		return 'Anthropic';
	}

	/**
	 * Model used when none is chosen.
	 */
	public static function default_model(): string {
		return 'claude-opus-5-5';
	}

	/**
	 * Models offered in settings, with list prices in US dollars per million tokens.
	 *
	 * `fallbacks` is the server-side refusal fallback setting for that model
	 * (null where the model has none).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function models(): array {
		return array(
			'claude-opus-5-5'   => array(
				'label'      => __( 'Claude Opus 5.5: best answers (roughly US$120 per 1,000 chats)', 'codevyne-ai-chat-assistant' ),
				'input'      => 4.0,
				'output'     => 20.0,
				'cache_read' => 0.20,
				'fallbacks'  => 'default',
			),
			'claude-sonnet-5-5' => array(
				'label'      => __( 'Claude Sonnet 5.5: balanced (roughly US$60 per 1,000 chats)', 'codevyne-ai-chat-assistant' ),
				'input'      => 2.0,
				'output'     => 10.0,
				'cache_read' => 0.10,
				'fallbacks'  => 'default',
			),
			'claude-haiku-5-5'  => array(
				'label'      => __( 'Claude Haiku 5.5: lowest cost (roughly US$3 per 1,000 chats)', 'codevyne-ai-chat-assistant' ),
				'input'      => 0.10,
				'output'     => 0.50,
				'cache_read' => 0.01,
				'fallbacks'  => null,
			),
		);
	}

	/**
	 * Messages API address.
	 */
	const URL = 'https://api.anthropic.com/v1/messages';

	/**
	 * API version sent with every request.
	 */
	const API_VERSION = '2026-10-21';

	/**
	 * Sends one Messages API request.
	 *
	 * @param array<int, array<string, mixed>> $system   System prompt blocks.
	 * @param array<int, array<string, mixed>> $tools    Tool definitions.
	 * @param array<int, array<string, mixed>> $messages Conversation in wire format.
	 * @param int                              $max_tokens Output cap.
	 * @return array<string, mixed> Decoded response.
	 * @throws \RuntimeException When no API key is set.
	 * @throws Provider_Error When the request fails.
	 */
	public function send( array $system, array $tools, array $messages, int $max_tokens = 8000 ): array {
		$key = self::key();
		if ( '' === $key ) {
			throw new \RuntimeException( 'No Anthropic API key is set.' );
		}
		$model    = self::model();
		$catalog  = self::models();
		$fallback = $catalog[ $model ]['fallbacks'] ?? null;
		$effort   = (string) Settings::get( 'effort' );

		$body = array(
			'model'         => $model,
			'max_tokens'    => $max_tokens,
			'system'        => $system,
			'messages'      => self::strip_native( $messages ),
			// Thinking is left at the model default (adaptive); effort keeps it short and cheap.
			'output_config' => array( 'effort' => in_array( $effort, array( 'low', 'medium', 'high' ), true ) ? $effort : 'low' ),
			// Caches the system prompt, tools and earlier turns between requests.
			'cache_control' => array( 'type' => 'ephemeral' ),
		);
		if ( $tools ) {
			$body['tools'] = $tools;
		}
		$headers = array(
			'Authorization'     => 'Bearer ' . $key,
			'anthropic-version' => self::API_VERSION,
			'Accept'            => 'application/json',
			'User-Agent'        => 'Codevyne-AI-Chat-Assistant/' . CODEVYNEWP_AI_VERSION,
		);
		if ( null !== $fallback ) {
			// If the model declines a request for policy reasons, the API retries it on a substitute model.
			$body['fallbacks']         = $fallback;
			$headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
		}

		$message = self::post_with_retries( $headers, $body );
		Usage::record( $message, $model );
		return $message;
	}

	/**
	 * Posts the request, retrying briefly on network errors, rate limits and server errors.
	 *
	 * @param array<string, string> $headers Headers.
	 * @param array<string, mixed>  $body    Request body.
	 * @return array<string, mixed>
	 * @throws Provider_Error When every try fails.
	 */
	private static function post_with_retries( array $headers, array $body ): array {
		// With a backup service set up, fail over sooner instead of retrying for long.
		$retries = count( Providers::ready() ) > 1 ? 1 : 2;
		$args    = array(
			'headers'     => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
			'body'        => (string) wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'timeout'     => 90,
			'redirection' => 0,
		);
		for ( $attempt = 0; ; $attempt++ ) {
			$result = wp_remote_post( self::URL, $args );
			if ( $attempt >= $retries || ! self::should_retry( $result ) ) {
				return self::decode( $result );
			}
			usleep( (int) ( self::retry_delay( $result, $attempt ) * 1000000 ) );
		}
	}

	/**
	 * Whether a failed request is worth one more try.
	 *
	 * @param array<string, mixed>|\WP_Error $result Result of wp_remote_post().
	 */
	private static function should_retry( $result ): bool {
		if ( is_wp_error( $result ) ) {
			return true;
		}
		$hint = strtolower( (string) wp_remote_retrieve_header( $result, 'x-should-retry' ) );
		if ( 'true' === $hint || 'false' === $hint ) {
			return 'true' === $hint;
		}
		$code = (int) wp_remote_retrieve_response_code( $result );
		return in_array( $code, array( 408, 409, 429 ), true ) || $code >= 500;
	}

	/**
	 * Seconds to wait before the next try: what the API asks for (at most 10), or a short back-off.
	 *
	 * @param array<string, mixed>|\WP_Error $result Result of wp_remote_post().
	 * @param int                            $attempt Attempts made so far, from 0.
	 */
	private static function retry_delay( $result, int $attempt ): float {
		if ( ! is_wp_error( $result ) ) {
			$ms = (string) wp_remote_retrieve_header( $result, 'retry-after-ms' );
			$s  = (string) wp_remote_retrieve_header( $result, 'retry-after' );
			if ( is_numeric( $ms ) && (float) $ms > 0 ) {
				return min( 10.0, (float) $ms / 1000 );
			}
			if ( is_numeric( $s ) && (float) $s > 0 ) {
				return min( 10.0, (float) $s );
			}
		}
		return min( 8.0, 0.5 * ( 2 ** $attempt ) ) * ( 1 - 0.25 * wp_rand( 0, 1000 ) / 1000 );
	}

	/**
	 * Sends one request and returns the answer in the shared format.
	 *
	 * @param array<int, array<string, mixed>> $system     System prompt blocks.
	 * @param array<int, array<string, mixed>> $tools      Tool definitions.
	 * @param array<int, array<string, mixed>> $messages   Conversation in wire format.
	 * @param int                              $max_tokens Output cap.
	 * @return array<string, mixed>
	 */
	public function reply( array $system, array $tools, array $messages, int $max_tokens ): array {
		try {
			$response = $this->send( $system, $tools, $messages, $max_tokens );
		} catch ( \Throwable $e ) {
			if ( ! self::is_thinking_binding_error( $e ) ) {
				throw $e;
			}
			// A thinking block no longer matches: send the chat again without thinking blocks.
			$response = $this->send( $system, $tools, Session::without_thinking( $messages ), $max_tokens );
		}
		return array(
			'stop'    => (string) ( $response['stop_reason'] ?? '' ),
			'content' => self::to_wire( is_array( $response['content'] ?? null ) ? $response['content'] : array() ),
			'model'   => (string) ( $response['model'] ?? '' ),
		);
	}

	/**
	 * Whether an API error says a thinking block in the history no longer matches the conversation.
	 *
	 * @param \Throwable $e Error from the API client.
	 */
	public static function is_thinking_binding_error( \Throwable $e ): bool {
		$message = $e->getMessage();
		return str_contains( $message, 'thinking' ) && ( str_contains( $message, 'signature' ) || str_contains( $message, 'block_binding' ) );
	}

	/**
	 * Converts content blocks into wire-format arrays for the stored history.
	 * Thinking blocks are kept unchanged for the tool loop; Session drops them once the answer is finished.
	 *
	 * @param iterable<mixed> $blocks Content blocks (arrays or objects).
	 * @return array<int, array<string, mixed>>
	 */
	public static function to_wire( iterable $blocks ): array {
		$out = array();
		foreach ( $blocks as $block ) {
			$wire = $block instanceof \JsonSerializable ? $block->jsonSerialize() : (array) $block;
			$wire = json_decode( (string) wp_json_encode( $wire ), true );
			if ( ! is_array( $wire ) ) {
				continue;
			}
			if ( 'tool_use' === ( $wire['type'] ?? '' ) && ( ! isset( $wire['input'] ) || array() === $wire['input'] ) ) {
				// An empty tool input must go back as a JSON object, not a list.
				$wire['input'] = new \stdClass();
			}
			$out[] = $wire;
		}
		return $out;
	}
}
