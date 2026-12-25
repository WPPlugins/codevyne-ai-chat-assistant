<?php
/**
 * Gemini through the Google Gemini API (generateContent).
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Sends chats to Gemini's generateContent endpoint with function declarations.
 */
final class Gemini extends Provider {

	/** API base URL. */
	private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

	/** Placeholder signature for a function call that Gemini did not write (for example one from Claude). */
	private const NO_SIGNATURE = 'skip_thought_signature_validator';

	/**
	 * Short ID used in settings.
	 */
	public static function id(): string {
		return 'gemini';
	}

	/**
	 * Name shown to the site owner.
	 */
	public static function name(): string {
		return 'Gemini';
	}

	/**
	 * Company that runs the service.
	 */
	public static function company(): string {
		return 'Google';
	}

	/**
	 * Models offered in settings, with list prices in US dollars per million tokens.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function models(): array {
		return array(
			'gemini-3.8-flash'      => array(
				'label'      => __( 'Gemini 3.8 Flash: best answers (roughly US$45 per 1,000 chats)', 'codevyne-ai-chat-assistant' ),
				'input'      => 1.50,
				'output'     => 7.50,
				'cache_read' => 0.15,
			),
			'gemini-3.5-flash-lite' => array(
				'label'      => __( 'Gemini 3.5 Flash-Lite: balanced (roughly US$10 per 1,000 chats)', 'codevyne-ai-chat-assistant' ),
				'input'      => 0.30,
				'output'     => 2.50,
				'cache_read' => 0.03,
			),
			'gemini-3.1-flash-lite' => array(
				'label'      => __( 'Gemini 3.1 Flash-Lite: lowest cost (roughly US$7 per 1,000 chats)', 'codevyne-ai-chat-assistant' ),
				'input'      => 0.25,
				'output'     => 1.50,
				'cache_read' => 0.025,
			),
		);
	}

	/**
	 * Model used when none is chosen.
	 */
	public static function default_model(): string {
		return 'gemini-3.8-flash';
	}

	/**
	 * Sends one request and returns the answer in the shared format.
	 *
	 * @param array<int, array<string, mixed>> $system     System prompt blocks.
	 * @param array<int, array<string, mixed>> $tools      Tool definitions.
	 * @param array<int, array<string, mixed>> $messages   Conversation in Anthropic wire format.
	 * @param int                              $max_tokens Output cap.
	 * @return array<string, mixed>
	 * @throws Provider_Error When the service fails.
	 */
	public function reply( array $system, array $tools, array $messages, int $max_tokens ): array {
		$key = self::key();
		if ( '' === $key ) {
			throw new Provider_Error( 'No Gemini API key is set.' );
		}
		$model  = self::model();
		$config = array( 'maxOutputTokens' => $max_tokens );
		if ( preg_match( '/^gemini-([3-9]|\d{2})/', $model ) && 'medium' !== self::effort() ) {
			$config['thinkingConfig'] = array( 'thinkingLevel' => self::effort() );
		}
		$body = array(
			'systemInstruction' => array( 'parts' => array( array( 'text' => self::system_text( $system ) ) ) ),
			'contents'          => self::contents( $messages ),
			'generationConfig'  => $config,
		);
		if ( $tools ) {
			$body['tools'] = array(
				array(
					'functionDeclarations' => array_map(
						static fn( array $tool ): array => array(
							'name'                 => (string) $tool['name'],
							'description'          => (string) ( $tool['description'] ?? '' ),
							'parametersJsonSchema' => $tool['input_schema'] ?? array( 'type' => 'object' ),
						),
						$tools
					),
				),
			);
		}

		$data = self::post_json( self::URL . rawurlencode( $model ) . ':generateContent', array( 'x-goog-api-key' => $key ), $body );

		$usage = (array) ( $data['usageMetadata'] ?? array() );
		$cache = (float) ( $usage['cachedContentTokenCount'] ?? 0 );
		$in    = max( 0.0, (float) ( $usage['promptTokenCount'] ?? 0 ) - $cache );
		$out   = (float) ( $usage['candidatesTokenCount'] ?? 0 ) + (float) ( $usage['thoughtsTokenCount'] ?? 0 );
		Usage::record_tokens( self::id(), $model, $in, $cache, 0.0, $out );

		$candidate = $data['candidates'][0] ?? null;
		if ( ! is_array( $candidate ) ) {
			if ( ! empty( $data['promptFeedback']['blockReason'] ) ) {
				return array(
					'stop'    => 'refusal',
					'content' => array(),
					'model'   => $model,
				);
			}
			throw new Provider_Error( 'Gemini: the answer had no content.' );
		}
		$finish = (string) ( $candidate['finishReason'] ?? '' );
		if ( in_array( $finish, array( 'MALFORMED_FUNCTION_CALL', 'UNEXPECTED_TOOL_CALL', 'OTHER' ), true ) ) {
			throw new Provider_Error( 'Gemini: the answer stopped early (' . $finish . ').' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by the plugin, never printed raw.
		}

		$parts   = array_values( array_filter( (array) ( $candidate['content']['parts'] ?? array() ), 'is_array' ) );
		$content = array();
		$calls   = 0;
		foreach ( $parts as $i => $part ) {
			if ( isset( $part['functionCall'] ) && is_array( $part['functionCall'] ) ) {
				$id = (string) ( $part['functionCall']['id'] ?? '' );
				if ( '' === $id ) {
					$id                                = 'gem_' . wp_generate_password( 16, false );
					$parts[ $i ]['functionCall']['id'] = $id;
				}
				$parts[ $i ]['functionCall']['args'] = self::object( $part['functionCall']['args'] ?? array() );
				$content[]                           = array(
					'type'  => 'tool_use',
					'id'    => $id,
					'name'  => (string) ( $part['functionCall']['name'] ?? '' ),
					'input' => self::object( $part['functionCall']['args'] ?? array() ),
				);
				++$calls;
			} elseif ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
				$content[] = array(
					'type' => 'text',
					'text' => (string) $part['text'],
				);
			}
		}

		if ( in_array( $finish, array( 'SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'RECITATION', 'IMAGE_SAFETY' ), true ) ) {
			$stop = 'refusal';
		} elseif ( $calls ) {
			$stop = 'tool_use';
		} elseif ( 'MAX_TOKENS' === $finish ) {
			$stop = 'max_tokens';
		} else {
			$stop = 'end_turn';
		}

		return array(
			'stop'    => $stop,
			'content' => $content,
			'native'  => array(
				'provider' => self::id(),
				'items'    => $parts,
			),
			'model'   => (string) ( $data['modelVersion'] ?? $model ),
		);
	}

	/**
	 * Turns the stored chat into Gemini contents.
	 *
	 * @param array<int, array<string, mixed>> $messages Conversation in Anthropic wire format.
	 * @return array<int, array<string, mixed>>
	 */
	private static function contents( array $messages ): array {
		$names = array();
		foreach ( $messages as $message ) {
			foreach ( is_array( $message['content'] ?? null ) ? $message['content'] : array() as $block ) {
				if ( 'tool_use' === ( $block['type'] ?? '' ) ) {
					$names[ (string) $block['id'] ] = (string) $block['name'];
				}
			}
		}

		$contents = array();
		foreach ( $messages as $message ) {
			$role    = 'assistant' === ( $message['role'] ?? '' ) ? 'model' : 'user';
			$content = $message['content'] ?? '';
			$parts   = null;
			if ( 'model' === $role ) {
				$parts = self::native( $message );
				if ( null !== $parts ) {
					// Gemini's own parts go back unchanged, with their thought signatures. Our own ID stays out.
					foreach ( $parts as $i => $part ) {
						if ( isset( $part['functionCall']['id'] ) && str_starts_with( (string) $part['functionCall']['id'], 'gem_' ) ) {
							unset( $parts[ $i ]['functionCall']['id'] );
						}
					}
				}
			}
			if ( null === $parts ) {
				$parts  = array();
				$signed = false;
				foreach ( is_array( $content ) ? $content : array(
					array(
						'type' => 'text',
						'text' => (string) $content,
					),
				) as $block ) {
					$type = (string) ( $block['type'] ?? '' );
					if ( 'text' === $type && '' !== trim( (string) $block['text'] ) ) {
						$parts[] = array( 'text' => (string) $block['text'] );
					} elseif ( 'tool_use' === $type ) {
						$part = array(
							'functionCall' => array(
								'name' => (string) $block['name'],
								'args' => self::object( $block['input'] ?? array() ),
							),
						);
						if ( ! $signed ) {
							// Gemini checks a signature on the first call of each step; this call came from another service.
							$part['thoughtSignature'] = self::NO_SIGNATURE;
							$signed                   = true;
						}
						$parts[] = $part;
					} elseif ( 'tool_result' === $type ) {
						$text     = self::result_text( $block );
						$decoded  = json_decode( $text, true );
						$response = is_array( $decoded ) && array() !== $decoded && array_keys( $decoded ) !== range( 0, count( $decoded ) - 1 ) ? $decoded : array( 'result' => $text );
						if ( ! empty( $block['is_error'] ) ) {
							$response = array( 'error' => $text );
						}
						$parts[] = array(
							'functionResponse' => array(
								'name'     => $names[ (string) $block['tool_use_id'] ] ?? 'tool',
								'response' => $response,
							),
						);
					}
				}
			}
			if ( ! $parts ) {
				$parts = array( array( 'text' => '...' ) );
			}
			$contents[] = array(
				'role'  => $role,
				'parts' => array_values( $parts ),
			);
		}
		return $contents;
	}
}
