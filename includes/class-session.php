<?php
/**
 * Signed chat sessions and server-side conversation storage.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Issues signed session tokens and keeps each conversation on the server,
 * so visitors never send (or edit) the chat history themselves.
 */
final class Session {

	/** How long a token stays valid. */
	public const TOKEN_TTL = DAY_IN_SECONDS;

	/** How long an idle conversation is kept. */
	public const HISTORY_TTL = 2 * HOUR_IN_SECONDS;

	/**
	 * Creates a new session token: "<id>.<issued>.<signature>".
	 */
	public static function create_token(): string {
		$id     = bin2hex( random_bytes( 16 ) );
		$issued = (string) time();
		return $id . '.' . $issued . '.' . self::sign( $id . '.' . $issued );
	}

	/**
	 * Verifies a token and returns its session ID, or null.
	 *
	 * @param string $token Token from the browser.
	 */
	public static function verify( string $token ): ?string {
		if ( ! preg_match( '/^([a-f0-9]{32})\.(\d{9,11})\.([a-f0-9]{64})$/', $token, $m ) ) {
			return null;
		}
		if ( ! hash_equals( self::sign( $m[1] . '.' . $m[2] ), $m[3] ) ) {
			return null;
		}
		if ( time() - (int) $m[2] > self::TOKEN_TTL ) {
			return null;
		}
		return $m[1];
	}

	/**
	 * HMAC with a site secret.
	 *
	 * @param string $data Data to sign.
	 */
	private static function sign( string $data ): string {
		return hash_hmac( 'sha256', $data, wp_salt( 'auth' ) . 'codevynewp-ai-session' );
	}

	/**
	 * Loads a conversation.
	 *
	 * @param string $session_id Session ID.
	 * @return array{messages: array<int, array<string, mixed>>, turns: int}
	 */
	public static function load( string $session_id ): array {
		$data = get_transient( 'codevynewp_ai_conv_' . $session_id );
		if ( ! is_array( $data ) || ! isset( $data['messages'] ) ) {
			return array(
				'messages' => array(),
				'turns'    => 0,
			);
		}
		// Chats saved by older versions may still hold thinking blocks; drop them so they can go on.
		$data['messages'] = self::without_thinking( (array) $data['messages'] );
		return $data;
	}

	/**
	 * Saves a conversation.
	 *
	 * @param string                                                     $session_id Session ID.
	 * @param array{messages: array<int, array<string, mixed>>, turns: int} $data       Conversation.
	 */
	public static function save( string $session_id, array $data ): void {
		$data['messages'] = self::without_thinking( Provider::strip_native( (array) ( $data['messages'] ?? array() ) ) );
		set_transient( 'codevynewp_ai_conv_' . $session_id, $data, self::HISTORY_TTL );
	}

	/**
	 * Deletes a conversation.
	 *
	 * @param string $session_id Session ID.
	 */
	public static function clear( string $session_id ): void {
		delete_transient( 'codevynewp_ai_conv_' . $session_id );
	}

	/**
	 * Removes thinking blocks from assistant turns.
	 *
	 * Thinking blocks are only needed inside the tool loop of the answer being written. Sent back on
	 * later turns they are tied to the exact system prompt they were made with, so a changed setting,
	 * date or model would make the API reject the whole chat. Finished turns therefore keep only
	 * their text and tool calls.
	 *
	 * @param array<int, array<string, mixed>> $messages Messages in wire format.
	 * @return array<int, array<string, mixed>>
	 */
	public static function without_thinking( array $messages ): array {
		foreach ( $messages as $i => $message ) {
			if ( 'assistant' !== ( $message['role'] ?? '' ) || ! is_array( $message['content'] ?? null ) ) {
				continue;
			}
			$kept = array_values(
				array_filter(
					$message['content'],
					static fn( $block ) => ! in_array( $block['type'] ?? '', array( 'thinking', 'redacted_thinking' ), true )
				)
			);
			if ( ! $kept ) {
				$kept = array(
					array(
						'type' => 'text',
						'text' => '...',
					),
				);
			}
			$messages[ $i ]['content'] = $kept;
		}
		return $messages;
	}
}
