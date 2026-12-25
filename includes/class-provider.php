<?php
/**
 * Shared code for the AI services the chat can use (Claude, ChatGPT, Gemini).
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * One AI service.
 *
 * The chat history is kept in Anthropic's Messages format (text, tool_use and tool_result blocks).
 * Each service turns that history into its own format and its answer back into
 * `array{stop: string, content: array, native?: array, model: string}`, where stop is
 * end_turn, tool_use, max_tokens or refusal. `native` holds the service's own reply items, which
 * it needs back unchanged inside one answer's tool loop; Session drops them when the chat is saved.
 */
abstract class Provider {

	/**
	 * Short ID used in settings: anthropic, openai or gemini.
	 */
	abstract public static function id(): string;

	/**
	 * Name shown to the site owner.
	 */
	abstract public static function name(): string;

	/**
	 * Company that runs the service.
	 */
	abstract public static function company(): string;

	/**
	 * Models offered in settings, with list prices in US dollars per million tokens
	 * (label, input, output, cache_read).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	abstract public static function models(): array;

	/**
	 * Model used when none is chosen.
	 */
	abstract public static function default_model(): string;

	/**
	 * Sends one request and returns the answer in the shared format.
	 *
	 * @param array<int, array<string, mixed>> $system     System prompt blocks.
	 * @param array<int, array<string, mixed>> $tools      Tool definitions (name, description, input_schema).
	 * @param array<int, array<string, mixed>> $messages   Conversation in Anthropic wire format.
	 * @param int                              $max_tokens Output cap.
	 * @return array<string, mixed>
	 * @throws \Throwable When the service fails.
	 */
	abstract public function reply( array $system, array $tools, array $messages, int $max_tokens ): array;

	/**
	 * Settings key prefix for this service's model settings ('' for Claude, which came first).
	 */
	public static function setting_prefix(): string {
		return 'anthropic' === static::id() ? '' : static::id() . '_';
	}

	/**
	 * The model ID to call: the custom model if set, else the chosen one.
	 */
	public static function model(): string {
		$prefix = static::setting_prefix();
		$custom = trim( (string) Settings::get( $prefix . 'custom_model' ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		$model = (string) Settings::get( $prefix . 'model' );
		return array_key_exists( $model, static::models() ) ? $model : static::default_model();
	}

	/**
	 * Short model name for the admin page.
	 */
	public static function model_label(): string {
		$model  = static::model();
		$models = static::models();
		return isset( $models[ $model ] ) ? (string) strtok( (string) $models[ $model ]['label'], ':' ) : $model;
	}

	/**
	 * This service's API key.
	 */
	protected static function key(): string {
		return Settings::provider_key( static::id() );
	}

	/**
	 * The effort setting: low, medium or high.
	 */
	protected static function effort(): string {
		$effort = (string) Settings::get( 'effort' );
		return in_array( $effort, array( 'low', 'medium', 'high' ), true ) ? $effort : 'low';
	}

	/**
	 * The system prompt blocks joined into one text.
	 *
	 * @param array<int, array<string, mixed>> $system System prompt blocks.
	 */
	protected static function system_text( array $system ): string {
		$parts = array();
		foreach ( $system as $block ) {
			if ( '' !== trim( (string) ( $block['text'] ?? '' ) ) ) {
				$parts[] = (string) $block['text'];
			}
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * Text of a tool_result block.
	 *
	 * @param array<string, mixed> $block tool_result block.
	 */
	protected static function result_text( array $block ): string {
		$content = $block['content'] ?? '';
		if ( is_array( $content ) ) {
			$texts = array();
			foreach ( $content as $part ) {
				$texts[] = (string) ( $part['text'] ?? '' );
			}
			$content = implode( "\n", $texts );
		}
		return (string) $content;
	}

	/**
	 * Tool input as a JSON object (an empty input must stay an object, not a list).
	 *
	 * @param mixed $input Tool input.
	 * @return array<string, mixed>|\stdClass
	 */
	protected static function object( $input ) {
		if ( $input instanceof \stdClass ) {
			$input = (array) $input;
		}
		return is_array( $input ) && array() !== $input ? $input : new \stdClass();
	}

	/**
	 * Native reply items this service saved on an assistant message, or null.
	 *
	 * @param array<string, mixed> $message Message.
	 * @return array<int, mixed>|null
	 */
	protected static function native( array $message ): ?array {
		$native = $message['_native'] ?? null;
		if ( ! is_array( $native ) || static::id() !== ( $native['provider'] ?? '' ) || ! is_array( $native['items'] ?? null ) ) {
			return null;
		}
		return $native['items'];
	}

	/**
	 * Messages without the native items that other services saved.
	 *
	 * @param array<int, array<string, mixed>> $messages Messages.
	 * @return array<int, array<string, mixed>>
	 */
	public static function strip_native( array $messages ): array {
		foreach ( $messages as $i => $message ) {
			if ( is_array( $message ) && array_key_exists( '_native', $message ) ) {
				unset( $messages[ $i ]['_native'] );
			}
		}
		return $messages;
	}

	/**
	 * Posts JSON through the WordPress HTTP API and returns the decoded answer.
	 *
	 * @param string                $url     URL.
	 * @param array<string, string> $headers Extra headers.
	 * @param array<string, mixed>  $body    Request body.
	 * @param int                   $timeout Timeout in seconds.
	 * @return array<string, mixed>
	 * @throws Provider_Error When the request fails or the answer is an error.
	 */
	protected static function post_json( string $url, array $headers, array $body, int $timeout = 60 ): array {
		$result = wp_remote_post(
			$url,
			array(
				'headers'     => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
				'body'        => (string) wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'timeout'     => $timeout,
				'redirection' => 0,
			)
		);
		return static::decode( $result );
	}

	/**
	 * Turns a WordPress HTTP API result into the decoded JSON answer.
	 *
	 * @param array<string, mixed>|\WP_Error $result Result of wp_remote_post().
	 * @return array<string, mixed>
	 * @throws Provider_Error When the request failed or the answer is an error.
	 */
	protected static function decode( $result ): array {
		if ( is_wp_error( $result ) ) {
			throw new Provider_Error( static::name() . ': ' . $result->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by the plugin, never printed raw.
		}
		$code = (int) wp_remote_retrieve_response_code( $result );
		$data = json_decode( (string) wp_remote_retrieve_body( $result ), true );
		if ( $code < 200 || $code >= 300 ) {
			$error   = is_array( $data ) && isset( $data[0] ) && is_array( $data[0] ) ? $data[0] : $data; // Gemini can answer with a list.
			$message = is_array( $error ) && is_array( $error['error'] ?? null ) ? (string) ( $error['error']['message'] ?? '' ) : '';
			if ( '' === $message ) {
				$message = (string) wp_remote_retrieve_response_message( $result );
			}
			throw new Provider_Error( sprintf( '%s: HTTP %d %s', static::name(), $code, mb_substr( $message, 0, 300 ) ), $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by the plugin, never printed raw.
		}
		if ( ! is_array( $data ) ) {
			throw new Provider_Error( static::name() . ': the answer was not valid JSON.', $code ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by the plugin, never printed raw.
		}
		return $data;
	}
}
