<?php
/**
 * Simple fixed-window rate limits stored in transients.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Limits how many requests one visitor (by hashed IP) can make.
 */
final class Rate_Limiter {

	/**
	 * Counts a hit and returns false when the limit is already reached.
	 *
	 * @param string $bucket Bucket name, e.g. "chat_hour".
	 * @param string $who    Hashed visitor ID.
	 * @param int    $limit  Allowed hits per window.
	 * @param int    $window Window length in seconds.
	 */
	public static function hit( string $bucket, string $who, int $limit, int $window ): bool {
		$slot  = (int) floor( time() / $window );
		$key   = 'codevynewp_ai_rl_' . substr( md5( $bucket . '|' . $who . '|' . $slot ), 0, 24 );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, $window );
		return true;
	}

	/**
	 * The visitor's IP address, using a proxy header only when the admin trusts it.
	 */
	public static function client_ip(): string {
		$header = (string) Settings::get( 'trust_proxy_header' );
		$ip     = '';
		if ( '' !== $header && ! empty( $_SERVER[ $header ] ) ) {
			$value = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
			$ip    = trim( explode( ',', $value )[0] );
		}
		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
		}
		return $ip;
	}

	/**
	 * A salted hash of the visitor's IP, so raw IPs are never stored.
	 */
	public static function visitor_hash(): string {
		return hash_hmac( 'sha256', self::client_ip(), wp_salt( 'nonce' ) . 'codevynewp-ai-ip' );
	}
}
