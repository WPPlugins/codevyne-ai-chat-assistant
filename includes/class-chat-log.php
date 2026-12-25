<?php
/**
 * Optional chat history: keeps visitor questions and the assistant's replies.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Stores one row per conversation when "Keep chat history" is on, and deletes
 * conversations older than the chosen number of days.
 */
final class Chat_Log {

	/**
	 * Full table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'codevynewp_ai_chats';
	}

	/**
	 * Creates or updates the table.
	 */
	public static function create_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_id varchar(64) NOT NULL DEFAULT '',
			started_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			turns int(10) unsigned NOT NULL DEFAULT 0,
			first_question varchar(255) NOT NULL DEFAULT '',
			page_url varchar(255) NOT NULL DEFAULT '',
			transcript longtext NULL,
			PRIMARY KEY  (id),
			KEY session_id (session_id),
			KEY updated_at (updated_at)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * Whether chat history is on.
	 */
	public static function enabled(): bool {
		return (bool) Settings::get( 'log_chats' );
	}

	/**
	 * Adds one question and reply to the session's conversation.
	 *
	 * @param string $session_id Session ID.
	 * @param string $question   Visitor message.
	 * @param string $reply      Assistant reply.
	 * @param string $page_url   Page the chat ran on.
	 */
	public static function add_turn( string $session_id, string $question, string $reply, string $page_url ): void {
		if ( ! self::enabled() || '' === $session_id ) {
			return;
		}
		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );
		$entry = array(
			array(
				'role' => 'visitor',
				'text' => mb_substr( $question, 0, 2000 ),
				'time' => time(),
			),
			array(
				'role' => 'assistant',
				'text' => mb_substr( $reply, 0, 6000 ),
				'time' => time(),
			),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, transcript, turns FROM %i WHERE session_id = %s ORDER BY id DESC LIMIT 1', $table, $session_id ), ARRAY_A );
		if ( $row ) {
			$transcript = json_decode( (string) $row['transcript'], true );
			$transcript = is_array( $transcript ) ? array_merge( $transcript, $entry ) : $entry;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$table,
				array(
					'updated_at' => $now,
					'turns'      => (int) $row['turns'] + 1,
					'transcript' => wp_json_encode( $transcript, JSON_UNESCAPED_UNICODE ),
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%d', '%s' ),
				array( '%d' )
			);
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$table,
			array(
				'session_id'     => substr( $session_id, 0, 64 ),
				'started_at'     => $now,
				'updated_at'     => $now,
				'turns'          => 1,
				'first_question' => mb_substr( $question, 0, 250 ),
				'page_url'       => substr( esc_url_raw( $page_url ), 0, 255 ),
				'transcript'     => wp_json_encode( $entry, JSON_UNESCAPED_UNICODE ),
			)
		);
	}

	/**
	 * Lists conversations for the admin screen.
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
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE transcript LIKE %s', $table, $like ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, started_at, updated_at, turns, first_question, page_url FROM %i WHERE transcript LIKE %s ORDER BY updated_at DESC LIMIT %d OFFSET %d', $table, $like, $per_page, $offset ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id, started_at, updated_at, turns, first_question, page_url FROM %i ORDER BY updated_at DESC LIMIT %d OFFSET %d', $table, $per_page, $offset ), ARRAY_A );
		}
		// phpcs:enable
		return array(
			'rows'  => $rows ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Number of stored conversations.
	 */
	public static function count(): int {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table name from $wpdb->prefix.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	/**
	 * One conversation with its decoded transcript.
	 *
	 * @param int $id Row ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$transcript        = json_decode( (string) $row['transcript'], true );
		$row['transcript'] = is_array( $transcript ) ? $transcript : array();
		return $row;
	}

	/**
	 * Deletes conversations.
	 *
	 * @param array<int, int> $ids Row IDs.
	 */
	public static function delete( array $ids ): void {
		global $wpdb;
		foreach ( array_map( 'absint', $ids ) as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
		}
	}

	/**
	 * Deletes every stored conversation.
	 */
	public static function delete_all(): void {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table ) );
	}

	/**
	 * Deletes conversations older than the chosen number of days (runs daily).
	 */
	public static function delete_expired(): void {
		global $wpdb;
		$table  = self::table();
		$days   = max( 1, (int) Settings::get( 'log_days' ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE updated_at < %s', $table, $cutoff ) );
	}
}
