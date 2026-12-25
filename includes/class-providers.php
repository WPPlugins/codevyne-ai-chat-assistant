<?php
/**
 * The AI services in the owner's order, with automatic switching when one fails.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Picks the service for each request and moves on to the next one when a service fails.
 */
final class Providers {

	/** Option that keeps the last switch, for the settings page. */
	public const SWITCH_OPTION = 'codevynewp_ai_last_switch';

	/** How long a failed service goes to the back of the line, in seconds. */
	private const COOL_DOWN = 120;

	/**
	 * Service classes by ID, in the default order.
	 *
	 * @return array<string, class-string<Provider>>
	 */
	public static function classes(): array {
		return array(
			'anthropic' => Claude::class,
			'openai'    => Openai::class,
			'gemini'    => Gemini::class,
		);
	}

	/**
	 * The class for one service ID.
	 *
	 * @param string $id Service ID.
	 * @return class-string<Provider>
	 * @throws \InvalidArgumentException For an unknown ID.
	 */
	public static function get( string $id ): string {
		$classes = self::classes();
		if ( ! isset( $classes[ $id ] ) ) {
			throw new \InvalidArgumentException( 'Unknown AI service.' );
		}
		return $classes[ $id ];
	}

	/**
	 * All service IDs in the owner's order.
	 *
	 * @return array<int, string>
	 */
	public static function order(): array {
		return self::clean_order( Settings::get( 'provider_order' ) );
	}

	/**
	 * A saved order with unknown IDs removed and missing ones added at the end.
	 *
	 * @param mixed $order Raw order.
	 * @return array<int, string>
	 */
	public static function clean_order( $order ): array {
		$ids   = array_keys( self::classes() );
		$order = array_values( array_unique( array_intersect( array_map( 'strval', (array) $order ), $ids ) ) );
		return array_values( array_merge( $order, array_diff( $ids, $order ) ) );
	}

	/**
	 * Services with an API key, in order. With switching off, only the first one.
	 *
	 * @return array<int, string>
	 */
	public static function ready(): array {
		$ready = array_values( array_filter( self::order(), static fn( string $id ): bool => '' !== Settings::provider_key( $id ) ) );
		if ( ! Settings::get( 'failover' ) ) {
			$ready = array_slice( $ready, 0, 1 );
		}
		return $ready;
	}

	/**
	 * Service objects, kept for the whole visitor message.
	 *
	 * @var array<string, Provider>
	 */
	private array $instances;

	/**
	 * The service that answered last in this visitor message; it goes first next time.
	 *
	 * @var string|null
	 */
	private ?string $current = null;

	/**
	 * Constructor.
	 *
	 * @param array<string, Provider> $instances Optional service objects by ID (tests).
	 */
	public function __construct( array $instances = array() ) {
		$this->instances = $instances;
	}

	/**
	 * The service object for an ID.
	 *
	 * @param string $id Service ID.
	 */
	private function instance( string $id ): Provider {
		if ( ! isset( $this->instances[ $id ] ) ) {
			$class                  = self::get( $id );
			$this->instances[ $id ] = new $class();
		}
		return $this->instances[ $id ];
	}

	/**
	 * Order for this request: the service that answered last first, then the owner's order,
	 * with services that failed in the last two minutes moved to the end.
	 *
	 * @return array<int, string>
	 */
	private function plan(): array {
		$ready = self::ready();
		if ( null !== $this->current && in_array( $this->current, $ready, true ) ) {
			return array_values( array_unique( array_merge( array( $this->current ), $ready ) ) );
		}
		$fresh = array();
		$cold  = array();
		foreach ( $ready as $id ) {
			if ( get_transient( 'codevynewp_ai_down_' . $id ) ) {
				$cold[] = $id;
			} else {
				$fresh[] = $id;
			}
		}
		return array_merge( $fresh, $cold );
	}

	/**
	 * Sends one request to the first service that answers.
	 *
	 * @param array<int, array<string, mixed>> $system     System prompt blocks.
	 * @param array<int, array<string, mixed>> $tools      Tool definitions.
	 * @param array<int, array<string, mixed>> $messages   Conversation in Anthropic wire format.
	 * @param int                              $max_tokens Output cap.
	 * @return array<string, mixed> The answer in the shared format, plus provider.
	 * @throws \Throwable When every service fails.
	 * @throws \RuntimeException When no service has a key.
	 */
	public function send( array $system, array $tools, array $messages, int $max_tokens ): array {
		$plan = $this->plan();
		if ( ! $plan ) {
			throw new \RuntimeException( 'No AI service API key is set.' );
		}
		$errors = array();
		$first  = null;
		foreach ( $plan as $id ) {
			try {
				$answer = $this->instance( $id )->reply( $system, $tools, $messages, $max_tokens );
			} catch ( \Throwable $e ) {
				$first         = $first ?? $e;
				$errors[ $id ] = $e;
				set_transient( 'codevynewp_ai_down_' . $id, 1, self::COOL_DOWN );
				continue;
			}
			delete_transient( 'codevynewp_ai_down_' . $id );
			$answer['provider'] = $id;
			$this->current      = $id;
			if ( $errors ) {
				self::note_switch( $errors, $id );
			}
			return $answer;
		}
		if ( 1 === count( $errors ) ) {
			throw $first;
		}
		$lines = array();
		foreach ( $errors as $id => $e ) {
			$lines[] = self::describe( $id, $e );
		}
		throw new \RuntimeException( 'Every AI service failed. ' . implode( ' | ', $lines ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by the plugin, never printed raw.
	}

	/**
	 * Keeps a note that the chat switched service, for the settings page and the usage table.
	 *
	 * @param array<string, \Throwable> $errors Errors by service ID.
	 * @param string                    $used   Service that answered.
	 */
	private static function note_switch( array $errors, string $used ): void {
		$failed = array_key_first( $errors );
		$e      = $errors[ $failed ];
		update_option(
			self::SWITCH_OPTION,
			array(
				'time'    => time(),
				'from'    => $failed,
				'to'      => $used,
				'message' => Rest_Api::mask_keys( mb_substr( self::describe( $failed, $e ), 0, 400 ) ),
			),
			false
		);
		Usage::count_switch();
	}

	/**
	 * One line about a failed service, without PHP class names.
	 *
	 * @param string     $id Service ID.
	 * @param \Throwable $e  Error.
	 */
	private static function describe( string $id, \Throwable $e ): string {
		$name    = self::get( $id )::name();
		$message = $e->getMessage();
		return str_starts_with( $message, $name . ':' ) ? $message : $name . ': ' . $message;
	}
}
