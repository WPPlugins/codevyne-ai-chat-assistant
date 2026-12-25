<?php
/**
 * ChatGPT through the OpenAI Responses API.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Sends chats to OpenAI's Responses API (POST /v1/responses) with function tools.
 */
final class Openai extends Provider {

	/** API endpoint. */
	private const URL = 'https://api.openai.com/v1/responses';

	/**
	 * Short ID used in settings.
	 */
	public static function id(): string {
		return 'openai';
	}

	/**
	 * Name shown to the site owner.
	 */
	public static function name(): string {
		return 'ChatGPT';
	}

	/**
	 * Company that runs the service.
	 */
	public static function company(): string {
		return 'OpenAI';
	}

	/**
	 * Models offered in settings, with list prices in US dollars per million tokens.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function models(): array {
		return array(
			'gpt-6.2-sol'   => array(
				'label'      => __( 'GPT-6.2 Sol: best answers (roughly US$60 per 1,000 chats)', 'codevyne-ai-chat-assistant' ),
				'input'      => 2.0,
				'output'     => 10.0,
				'cache_read' => 0.10,
			),
			'gpt-6.1-terra' => array(
				'label'      => __( 'GPT-6.1 Terra: balanced (roughly US$30 per 1,000 chats)', 'codevyne-ai-chat-assistant' ),
				'input'      => 1.0,
				'output'     => 5.0,
				'cache_read' => 0.05,
			),
			'gpt-6-luna'    => array(
				'label'      => __( 'GPT-6 Luna: lowest cost (roughly US$3 per 1,000 chats)', 'codevyne-ai-chat-assistant' ),
				'input'      => 0.10,
				'output'     => 0.50,
				'cache_read' => 0.01,
			),
		);
	}

	/**
	 * Model used when none is chosen.
	 */
	public static function default_model(): string {
		return 'gpt-6.1-terra';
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
			throw new Provider_Error( 'No OpenAI API key is set.' );
		}
		$model = self::model();
		$body  = array(
			'model'             => $model,
			'instructions'      => self::system_text( $system ),
			'input'             => self::input( $messages ),
			'max_output_tokens' => $max_tokens,
			// Visitor chats are not stored at OpenAI; reasoning comes back encrypted for the tool loop.
			'store'             => false,
		);
		if ( preg_match( '/^(gpt-[5-9]|gpt-\d{2}|o\d)/', $model ) ) {
			$body['reasoning'] = array( 'effort' => self::effort() );
			$body['include']   = array( 'reasoning.encrypted_content' );
		}
		if ( $tools ) {
			$body['tools'] = array_map(
				static fn( array $tool ): array => array(
					'type'        => 'function',
					'name'        => (string) $tool['name'],
					'description' => (string) ( $tool['description'] ?? '' ),
					'parameters'  => $tool['input_schema'] ?? array( 'type' => 'object' ),
					'strict'      => false,
				),
				$tools
			);
		}

		$data = self::post_json( self::URL, array( 'Authorization' => 'Bearer ' . $key ), $body );
		if ( 'failed' === ( $data['status'] ?? '' ) ) {
			throw new Provider_Error( 'ChatGPT: ' . (string) ( $data['error']['message'] ?? 'the request failed.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by the plugin, never printed raw.
		}

		$usage = (array) ( $data['usage'] ?? array() );
		$in    = (float) ( $usage['input_tokens'] ?? 0 );
		$cache = (float) ( $usage['input_tokens_details']['cached_tokens'] ?? 0 );
		Usage::record_tokens( self::id(), $model, max( 0.0, $in - $cache ), $cache, 0.0, (float) ( $usage['output_tokens'] ?? 0 ) );

		$content = array();
		$native  = array();
		$refused = false;
		$calls   = 0;
		foreach ( (array) ( $data['output'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$type = (string) ( $item['type'] ?? '' );
			if ( in_array( $type, array( 'reasoning', 'message', 'function_call' ), true ) ) {
				$native[] = $item;
			}
			if ( 'message' === $type ) {
				foreach ( (array) ( $item['content'] ?? array() ) as $part ) {
					if ( 'output_text' === ( $part['type'] ?? '' ) ) {
						$content[] = array(
							'type' => 'text',
							'text' => (string) $part['text'],
						);
					} elseif ( 'refusal' === ( $part['type'] ?? '' ) ) {
						$refused = true;
					}
				}
			} elseif ( 'function_call' === $type ) {
				$args      = json_decode( (string) ( $item['arguments'] ?? '' ), true );
				$content[] = array(
					'type'  => 'tool_use',
					'id'    => (string) ( $item['call_id'] ?? '' ),
					'name'  => (string) ( $item['name'] ?? '' ),
					'input' => self::object( $args ),
				);
				++$calls;
			}
		}

		$reason = (string) ( $data['incomplete_details']['reason'] ?? '' );
		if ( $refused || 'content_filter' === $reason ) {
			$stop = 'refusal';
		} elseif ( 'max_output_tokens' === $reason ) {
			$stop = 'max_tokens';
		} elseif ( $calls ) {
			$stop = 'tool_use';
		} else {
			$stop = 'end_turn';
		}

		return array(
			'stop'    => $stop,
			'content' => $content,
			'native'  => array(
				'provider' => self::id(),
				'items'    => $native,
			),
			'model'   => (string) ( $data['model'] ?? $model ),
		);
	}

	/**
	 * Turns the stored chat into Responses API input items.
	 *
	 * @param array<int, array<string, mixed>> $messages Conversation in Anthropic wire format.
	 * @return array<int, array<string, mixed>>
	 */
	private static function input( array $messages ): array {
		$input = array();
		foreach ( $messages as $message ) {
			$role    = (string) ( $message['role'] ?? 'user' );
			$content = $message['content'] ?? '';
			if ( 'assistant' === $role ) {
				$items = self::native( $message );
				if ( null !== $items ) {
					// Items from ChatGPT's own reply go back unchanged (reasoning included).
					foreach ( $items as $item ) {
						$input[] = $item;
					}
					continue;
				}
			}
			if ( ! is_array( $content ) ) {
				$input[] = array(
					'role'    => 'assistant' === $role ? 'assistant' : 'user',
					'content' => (string) $content,
				);
				continue;
			}
			foreach ( $content as $block ) {
				$type = (string) ( $block['type'] ?? '' );
				if ( 'text' === $type && '' !== trim( (string) $block['text'] ) ) {
					$input[] = array(
						'role'    => 'assistant' === $role ? 'assistant' : 'user',
						'content' => (string) $block['text'],
					);
				} elseif ( 'tool_use' === $type ) {
					$input[] = array(
						'type'      => 'function_call',
						'call_id'   => (string) $block['id'],
						'name'      => (string) $block['name'],
						'arguments' => (string) wp_json_encode( self::object( $block['input'] ?? array() ) ),
					);
				} elseif ( 'tool_result' === $type ) {
					$text    = self::result_text( $block );
					$input[] = array(
						'type'    => 'function_call_output',
						'call_id' => (string) $block['tool_use_id'],
						'output'  => ! empty( $block['is_error'] ) ? 'Error: ' . $text : $text,
					);
				}
				// Thinking blocks from Claude are left out: other services can't read them.
			}
		}
		return $input;
	}
}
