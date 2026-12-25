<?php
/**
 * Leads table on the admin screen.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists saved leads with search, status changes and delete.
 */
final class Leads_List_Table extends \WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'lead',
				'plural'   => 'leads',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns(): array {
		return array(
			'cb'         => '<input type="checkbox" />',
			'name'       => __( 'Name', 'codevyne-ai-chat-assistant' ),
			'phone'      => __( 'Phone', 'codevyne-ai-chat-assistant' ),
			'topic'      => __( 'Topic', 'codevyne-ai-chat-assistant' ),
			'message'    => __( 'Message', 'codevyne-ai-chat-assistant' ),
			'source'     => __( 'From', 'codevyne-ai-chat-assistant' ),
			'status'     => __( 'Status', 'codevyne-ai-chat-assistant' ),
			'created_at' => __( 'Date', 'codevyne-ai-chat-assistant' ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array<string, string>
	 */
	protected function get_bulk_actions(): array {
		return array(
			'contacted' => __( 'Mark as contacted', 'codevyne-ai-chat-assistant' ),
			'closed'    => __( 'Mark as closed', 'codevyne-ai-chat-assistant' ),
			'new'       => __( 'Mark as new', 'codevyne-ai-chat-assistant' ),
			'delete'    => __( 'Delete', 'codevyne-ai-chat-assistant' ),
		);
	}

	/**
	 * Loads rows.
	 */
	public function prepare_items(): void {
		$per_page = 20;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$page   = $this->get_pagenum();
		$data   = Leads::query( $per_page, $page, $search );

		$this->items           = $data['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => $data['total'],
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $data['total'] / $per_page ),
			)
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param array<string, mixed> $item Row.
	 */
	protected function column_cb( $item ): string {
		return '<input type="checkbox" name="lead[]" value="' . absint( $item['id'] ) . '" />';
	}

	/**
	 * Name column with row actions.
	 *
	 * @param array<string, mixed> $item Row.
	 */
	protected function column_name( $item ): string {
		$id      = absint( $item['id'] );
		$actions = array();
		foreach ( array(
			'contacted' => __( 'Contacted', 'codevyne-ai-chat-assistant' ),
			'closed'    => __( 'Close', 'codevyne-ai-chat-assistant' ),
			'delete'    => __( 'Delete', 'codevyne-ai-chat-assistant' ),
		) as $action => $label ) {
			if ( $action === $item['status'] ) {
				continue;
			}
			$url                = wp_nonce_url(
				add_query_arg(
					array(
						'page'   => 'codevynewp-ai-leads',
						'action' => $action,
						'lead'   => $id,
					),
					admin_url( 'admin.php' )
				),
				'bulk-leads'
			);
			$attrs              = 'delete' === $action ? ' onclick="return confirm(\'' . esc_js( __( 'Delete this lead?', 'codevyne-ai-chat-assistant' ) ) . '\');"' : '';
			$actions[ $action ] = '<a href="' . esc_url( $url ) . '"' . $attrs . '>' . esc_html( $label ) . '</a>';
		}
		$extra = array();
		if ( '' !== $item['email'] ) {
			$extra[] = '<a href="mailto:' . esc_attr( $item['email'] ) . '">' . esc_html( $item['email'] ) . '</a>';
		}
		if ( '' !== $item['city'] ) {
			$extra[] = esc_html( $item['city'] );
		}
		return '<strong>' . esc_html( $item['name'] ) . '</strong>'
			. ( $extra ? '<br><span class="description">' . implode( ' · ', $extra ) . '</span>' : '' )
			. $this->row_actions( $actions );
	}

	/**
	 * Phone column with call and WhatsApp links.
	 *
	 * @param array<string, mixed> $item Row.
	 */
	protected function column_phone( $item ): string {
		$phone  = (string) $item['phone'];
		$digits = (string) preg_replace( '/\D/', '', $phone );
		if ( '' === $digits ) {
			return '&mdash;';
		}
		return '<a href="tel:' . esc_attr( $phone ) . '">' . esc_html( $phone ) . '</a>'
			. '<br><a href="' . esc_url( 'https://wa.me/' . $digits ) . '" target="_blank" rel="noopener">' . esc_html__( 'WhatsApp', 'codevyne-ai-chat-assistant' ) . '</a>';
	}

	/**
	 * Other columns.
	 *
	 * @param array<string, mixed> $item        Row.
	 * @param string               $column_name Column.
	 */
	protected function column_default( $item, $column_name ): string {
		switch ( $column_name ) {
			case 'message':
				return esc_html( wp_trim_words( (string) $item['message'], 30, '...' ) );
			case 'source':
				$label = 'form' === $item['source'] ? __( 'Contact form', 'codevyne-ai-chat-assistant' ) : __( 'Chat', 'codevyne-ai-chat-assistant' );
				if ( '' !== $item['page_url'] ) {
					return '<a href="' . esc_url( $item['page_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a>';
				}
				return esc_html( $label );
			case 'status':
				$labels = array(
					'new'       => __( 'New', 'codevyne-ai-chat-assistant' ),
					'contacted' => __( 'Contacted', 'codevyne-ai-chat-assistant' ),
					'closed'    => __( 'Closed', 'codevyne-ai-chat-assistant' ),
				);
				return '<span class="codevynewp-ai-status codevynewp-ai-status--' . esc_attr( $item['status'] ) . '">' . esc_html( $labels[ $item['status'] ] ?? $item['status'] ) . '</span>';
			case 'created_at':
				$time = strtotime( $item['created_at'] . ' UTC' );
				return esc_html( wp_date( 'j M Y, g:i a', $time ? $time : time() ) );
			default:
				return esc_html( (string) ( $item[ $column_name ] ?? '' ) );
		}
	}

	/**
	 * Message when empty.
	 */
	public function no_items(): void {
		esc_html_e( 'No leads yet. They appear here when a visitor leaves contact details in the chat.', 'codevyne-ai-chat-assistant' );
	}
}
