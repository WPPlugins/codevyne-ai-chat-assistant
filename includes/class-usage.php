<?php
/**
 * Daily usage counters, so the site owner can see what the assistant costs.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Stores token counts and message counts per day (last 31 days).
 */
final class Usage {

	public const OPTION = 'codevynewp_ai_usage';

	/**
	 * Today's key in the site's time zone.
	 */
	private static function today(): string {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * Reads all stored days.
	 *
	 * @return array<string, array<string, float>>
	 */
	public static function all(): array {
		$data = get_option( self::OPTION, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Adds to today's counters.
	 *
	 * @param array<string, float> $add Values to add.
	 */
	private static function add( array $add ): void {
		$data  = self::all();
		$today = self::today();
		$row   = $data[ $today ] ?? array();
		foreach ( $add as $key => $value ) {
			$row[ $key ] = ( $row[ $key ] ?? 0 ) + $value;
		}
		$data[ $today ] = $row;
		krsort( $data );
		$data = array_slice( $data, 0, 31, true );
		update_option( self::OPTION, $data, false );
	}

	/**
	 * Counts one visitor message.
	 */
	public static function count_message(): void {
		self::add( array( 'messages' => 1 ) );
	}

	/**
	 * Records the tokens of one API response.
	 *
	 * @param array<string, mixed> $message Decoded Messages API response.
	 * @param string               $model   Requested model.
	 */
	public static function record( array $message, string $model ): void {
		$usage  = is_array( $message['usage'] ?? null ) ? $message['usage'] : array();
		$in     = (float) ( $usage['input_tokens'] ?? 0 );
		$out    = (float) ( $usage['output_tokens'] ?? 0 );
		$cread  = (float) ( $usage['cache_read_input_tokens'] ?? 0 );
		$cwrite = (float) ( $usage['cache_creation_input_tokens'] ?? 0 );

		self::record_tokens( Claude::id(), $model, $in, $cread, $cwrite, $out );
	}

	/**
	 * Records the tokens of one API response from any service.
	 *
	 * @param string $provider    Service ID.
	 * @param string $model       Requested model.
	 * @param float  $in          Input tokens not read from the cache.
	 * @param float  $cache_read  Input tokens read from the cache.
	 * @param float  $cache_write Input tokens written to the cache.
	 * @param float  $out         Output tokens (thinking included).
	 */
	public static function record_tokens( string $provider, string $model, float $in, float $cache_read, float $cache_write, float $out ): void {
		$classes = Providers::classes();
		$prices  = isset( $classes[ $provider ] ) ? ( $classes[ $provider ]::models()[ $model ] ?? null ) : null;
		$cost    = 0.0;
		if ( $prices ) {
			$cost = ( $in * $prices['input'] + $cache_write * $prices['input'] * 1.25 + $cache_read * $prices['cache_read'] + $out * $prices['output'] ) / 1000000;
		}
		self::add(
			array(
				'requests'              => 1,
				'requests_' . $provider => 1,
				'input_tokens'          => $in + $cache_read + $cache_write,
				'output_tokens'         => $out,
				'cost_usd'              => $cost,
			)
		);
	}

	/**
	 * Counts one switch to a backup service.
	 */
	public static function count_switch(): void {
		self::add( array( 'switches' => 1 ) );
	}

	/**
	 * Today's visitor message count (used for the site-wide daily cap).
	 */
	public static function messages_today(): int {
		$data = self::all();
		return (int) ( $data[ self::today() ]['messages'] ?? 0 );
	}
}
