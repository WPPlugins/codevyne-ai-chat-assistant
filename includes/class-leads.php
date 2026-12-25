<?php
/**
 * Lead storage in a custom table.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, validates, saves and lists leads.
 */
final class Leads {

	/**
	 * Full table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'codevynewp_ai_leads';
	}

	/**
	 * Creates or updates the leads table.
	 */
	public static function create_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			name varchar(100) NOT NULL DEFAULT '',
			phone varchar(32) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			city varchar(100) NOT NULL DEFAULT '',
			topic varchar(190) NOT NULL DEFAULT '',
			message text NULL,
			source varchar(20) NOT NULL DEFAULT 'chat',
			status varchar(20) NOT NULL DEFAULT 'new',
			session_id varchar(64) NOT NULL DEFAULT '',
			page_url varchar(255) NOT NULL DEFAULT '',
			ip_hash varchar(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY phone (phone),
			KEY email (email),
			KEY status (status)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * Tool definition for the Messages API, built from the lead settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function tool_definition(): array {
		$contact  = (string) Settings::get( 'lead_contact' );
		$required = array( 'name', 'topic', 'consent' );
		if ( in_array( $contact, array( 'phone', 'both' ), true ) ) {
			$required[] = 'phone';
		}
		if ( in_array( $contact, array( 'email', 'both' ), true ) ) {
			$required[] = 'email';
		}
		$properties = array(
			'name'  => array(
				'type'        => 'string',
				'description' => 'Visitor\'s name as they typed it.',
			),
			'phone' => array(
				'type'        => 'string',
				'description' => 'Phone number as the visitor typed it, with country code if they gave one. Leave out if not given.',
			),
			'email' => array(
				'type'        => 'string',
				'description' => 'Email address as the visitor typed it. Leave out if not given.',
			),
		);
		if ( Settings::get( 'lead_ask_city' ) ) {
			$properties['city'] = array(
				'type'        => 'string',
				'description' => 'City or area, only if the visitor gave one.',
			);
		}
		$properties['topic']   = array(
			'type'        => 'string',
			'description' => 'What they want help with, in a few words (e.g. "quote for a kitchen remodel").',
		);
		$properties['message'] = array(
			'type'        => 'string',
			'description' => 'Short summary of their request for the team, under 300 characters. No passwords, card or bank numbers, or ID numbers.',
		);
		$properties['consent'] = array(
			'type'        => 'boolean',
			'description' => 'True only if the visitor explicitly agreed to be contacted.',
		);

		return array(
			'name'         => 'save_lead',
			'description'  => 'Saves the visitor\'s contact details so the business can get back to them. Call ONLY after the visitor has typed their details in this chat and clearly agreed to be contacted (consent = true). Never guess or fill in details they did not give.',
			'input_schema' => array(
				'type'                 => 'object',
				'properties'           => $properties,
				'required'             => $required,
				'additionalProperties' => false,
			),
		);
	}

	/**
	 * Validates and normalises lead fields.
	 *
	 * @param array<string, mixed> $input Raw fields.
	 * @return array<string, string>
	 * @throws \InvalidArgumentException On invalid input.
	 */
	public static function validate( array $input ): array {
		if ( empty( $input['consent'] ) || true !== filter_var( $input['consent'], FILTER_VALIDATE_BOOLEAN ) ) {
			throw new \InvalidArgumentException( 'consent: The visitor has not agreed to be contacted. Ask them first; do not save.' );
		}
		$name = self::clean( $input['name'] ?? '', 100 );
		if ( mb_strlen( $name ) < 2 ) {
			throw new \InvalidArgumentException( 'name: Please give a name.' );
		}

		$phone = trim( (string) ( $input['phone'] ?? '' ) );
		if ( '' !== $phone ) {
			$digits = (string) preg_replace( '/\D/', '', $phone );
			if ( strlen( $digits ) < 7 || strlen( $digits ) > 15 || preg_match( '/[a-z]/i', $phone ) ) {
				throw new \InvalidArgumentException( 'phone: That phone number does not look valid. Ask for the number with its country code.' );
			}
			if ( str_starts_with( $phone, '+' ) ) {
				$phone = '+' . $digits;
			} elseif ( str_starts_with( $digits, '00' ) ) {
				$phone = '+' . substr( $digits, 2 );
			} else {
				$phone = $digits;
			}
		}

		$email = trim( (string) ( $input['email'] ?? '' ) );
		if ( '' !== $email ) {
			$email = sanitize_email( $email );
			if ( ! is_email( $email ) ) {
				throw new \InvalidArgumentException( 'email: That email address does not look valid. Ask again.' );
			}
		}

		$contact = (string) Settings::get( 'lead_contact' );
		if ( 'phone' === $contact && '' === $phone ) {
			throw new \InvalidArgumentException( 'phone: A phone number is needed. Ask the visitor for it.' );
		}
		if ( 'email' === $contact && '' === $email ) {
			throw new \InvalidArgumentException( 'email: An email address is needed. Ask the visitor for it.' );
		}
		if ( 'both' === $contact && ( '' === $phone || '' === $email ) ) {
			throw new \InvalidArgumentException( ( '' === $phone ? 'phone' : 'email' ) . ': Both a phone number and an email address are needed. Ask for the missing one.' );
		}
		if ( '' === $phone && '' === $email ) {
			throw new \InvalidArgumentException( 'contact: A phone number or an email address is needed. Ask the visitor for one.' );
		}

		return array(
			'name'    => $name,
			'phone'   => $phone,
			'email'   => $email,
			'city'    => self::clean( $input['city'] ?? '', 100 ),
			'topic'   => self::clean( $input['topic'] ?? '', 190 ),
			'message' => self::clean( $input['message'] ?? '', 1000 ),
		);
	}

	/**
	 * Saves a lead. Returns the new ID, or the existing ID when the same phone
	 * or email was saved in the last 30 minutes.
	 *
	 * @param array<string, string> $lead       Validated fields.
	 * @param string                $source     "chat" or "form".
	 * @param string                $session_id Chat session ID.
	 * @param string                $page_url   Page the chat ran on.
	 */
	public static function insert( array $lead, string $source, string $session_id, string $page_url ): int {
		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS );
		$key   = '' !== $lead['phone'] ? 'phone' : 'email';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$existing = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE %i = %s AND created_at >= %s ORDER BY id DESC LIMIT 1', $table, $key, $lead[ $key ], $since ) );
		if ( $existing ) {
			return $existing;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$table,
			array(
				'created_at' => current_time( 'mysql', true ),
				'name'       => $lead['name'],
				'phone'      => $lead['phone'],
				'email'      => $lead['email'],
				'city'       => $lead['city'],
				'topic'      => $lead['topic'],
				'message'    => $lead['message'],
				'source'     => 'form' === $source ? 'form' : 'chat',
				'status'     => 'new',
				'session_id' => substr( $session_id, 0, 64 ),
				'page_url'   => substr( esc_url_raw( $page_url ), 0, 255 ),
				'ip_hash'    => Rate_Limiter::visitor_hash(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $id ) {
			self::notify( $lead );
		}
		return $id;
	}

	/**
	 * Emails the site owner about a new lead.
	 *
	 * @param array<string, string> $lead Fields.
	 */
	private static function notify( array $lead ): void {
		$to = (string) Settings::get( 'lead_notify_email' );
		if ( '' === $to ) {
			$to = (string) get_option( 'admin_email' );
		}
		if ( ! is_email( $to ) ) {
			return;
		}
		/* translators: 1: site name, 2: visitor name. */
		$subject = sprintf( __( '[%1$s] New lead from the AI chat: %2$s', 'codevyne-ai-chat-assistant' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), $lead['name'] );
		$lines   = array( __( 'A visitor asked to be contacted.', 'codevyne-ai-chat-assistant' ), '' );
		$fields  = array(
			'name'  => __( 'Name', 'codevyne-ai-chat-assistant' ),
			'phone' => __( 'Phone', 'codevyne-ai-chat-assistant' ),
			'email' => __( 'Email', 'codevyne-ai-chat-assistant' ),
			'city'  => __( 'City', 'codevyne-ai-chat-assistant' ),
			'topic' => __( 'Topic', 'codevyne-ai-chat-assistant' ),
		);
		foreach ( $fields as $key => $label ) {
			if ( '' !== $lead[ $key ] ) {
				$lines[] = $label . ': ' . $lead[ $key ];
			}
		}
		if ( '' !== $lead['message'] ) {
			$lines[] = '';
			$lines[] = __( 'Message:', 'codevyne-ai-chat-assistant' );
			$lines[] = $lead['message'];
		}
		$lines[] = '';
		$lines[] = __( 'All leads:', 'codevyne-ai-chat-assistant' ) . ' ' . admin_url( 'admin.php?page=codevynewp-ai-leads' );
		$body    = implode( "\n", $lines ) . "\n";
		wp_mail( $to, $subject, $body );
	}

	/**
	 * Lists leads for the admin screen.
	 *
	 * @param int    $per_page Rows per page.
	 * @param int    $page     Page number (1-based).
	 * @param string $search   Search text.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public static function query( int $per_page, int $page, string $search = '' ): array {
		global $wpdb;
		$table  = self::table();
		$offset = max( 0, ( $page - 1 ) * $per_page );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table name from $wpdb->prefix; values use placeholders.
		if ( '' !== $search ) {
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE name LIKE %s OR phone LIKE %s OR email LIKE %s OR topic LIKE %s OR city LIKE %s', $table, $like, $like, $like, $like, $like ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE name LIKE %s OR phone LIKE %s OR email LIKE %s OR topic LIKE %s OR city LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $like, $like, $like, $like, $like, $per_page, $offset ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $per_page, $offset ), ARRAY_A );
		}
		// phpcs:enable
		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * All leads, newest first (for CSV export).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', $table ), ARRAY_A );
		return $rows ? $rows : array();
	}

	/**
	 * Deletes leads.
	 *
	 * @param array<int, int> $ids Lead IDs.
	 */
	public static function delete( array $ids ): void {
		global $wpdb;
		foreach ( array_map( 'absint', $ids ) as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
		}
	}

	/**
	 * Sets the status of leads.
	 *
	 * @param array<int, int> $ids    Lead IDs.
	 * @param string          $status new|contacted|closed.
	 */
	public static function set_status( array $ids, string $status ): void {
		global $wpdb;
		if ( ! in_array( $status, array( 'new', 'contacted', 'closed' ), true ) ) {
			return;
		}
		foreach ( array_map( 'absint', $ids ) as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( self::table(), array( 'status' => $status ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		}
	}

	/**
	 * Strips tags and limits length.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Maximum characters.
	 */
	private static function clean( $value, int $max ): string {
		$value = sanitize_textarea_field( (string) $value );
		return mb_substr( trim( $value ), 0, $max );
	}
}
