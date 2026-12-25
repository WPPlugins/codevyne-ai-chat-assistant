<?php
/**
 * Error from an AI service (HTTP error, timeout or an answer that can't be used).
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Carries the HTTP status (0 when no response arrived).
 */
final class Provider_Error extends \RuntimeException {

	/**
	 * HTTP status code, or 0.
	 *
	 * @var int
	 */
	private int $status;

	/**
	 * Constructor.
	 *
	 * @param string $message Error message.
	 * @param int    $status  HTTP status code, or 0.
	 */
	public function __construct( string $message, int $status = 0 ) {
		parent::__construct( $message );
		$this->status = $status;
	}

	/**
	 * HTTP status code, or 0.
	 */
	public function status(): int {
		return $this->status;
	}
}
