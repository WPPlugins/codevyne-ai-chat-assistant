<?php
/**
 * WooCommerce product search for the assistant.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Finds published, visible WooCommerce products and describes them for the assistant.
 */
final class Products {

	/**
	 * Whether WooCommerce is active.
	 */
	public static function available(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Tool definitions for the Messages API.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function tool_definitions(): array {
		return array(
			array(
				'name'         => 'search_products',
				'description'  => 'Searches the products in this website\'s shop. Use 1 to 4 short keywords, e.g. "red running shoes", "gift card". Returns up to 6 products with product_id, name, url, price, stock status, categories and a short description. Prices and stock come from the shop and are current. Only quote prices and links that this tool returned.',
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'query'       => array(
							'type'        => 'string',
							'description' => 'Search keywords.',
						),
						'max_results' => array(
							'type'        => 'integer',
							'description' => 'How many products to return, 1 to 6. Default 4.',
							'minimum'     => 1,
							'maximum'     => 6,
						),
					),
					'required'             => array( 'query' ),
					'additionalProperties' => false,
				),
			),
		);
	}

	/**
	 * Searches products.
	 *
	 * @param string $query Keywords.
	 * @param int    $limit Maximum results.
	 * @return array<int, array<string, mixed>>
	 */
	public function search( string $query, int $limit = 4 ): array {
		if ( ! self::available() ) {
			return array();
		}
		$query = mb_substr( trim( wp_strip_all_tags( $query ) ), 0, 100 );
		$limit = max( 1, min( 6, $limit ) );
		if ( '' === $query ) {
			return array();
		}

		$ids = $this->query_ids( $query, $limit );
		if ( count( $ids ) < $limit ) {
			$words = array_filter(
				(array) preg_split( '/\s+/', $query ),
				static fn( $w ) => mb_strlen( (string) $w ) >= 3
			);
			foreach ( array_slice( $words, 0, 3 ) as $word ) {
				foreach ( $this->query_ids( (string) $word, $limit ) as $id ) {
					if ( ! in_array( $id, $ids, true ) ) {
						$ids[] = $id;
					}
				}
				if ( count( $ids ) >= $limit ) {
					break;
				}
			}
		}

		$results = array();
		foreach ( array_slice( $ids, 0, $limit ) as $id ) {
			$summary = $this->summary( $id );
			if ( $summary ) {
				$results[] = $summary;
			}
		}
		return $results;
	}

	/**
	 * Runs one product search and returns IDs.
	 *
	 * @param string $search Search text.
	 * @param int    $limit  Maximum results.
	 * @return array<int, int>
	 */
	private function query_ids( string $search, int $limit ): array {
		$q = new \WP_Query(
			array(
				's'                   => $search,
				'post_type'           => 'product',
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => $limit * 2,
				'orderby'             => 'relevance',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
				'fields'              => 'ids',
				'suppress_filters'    => false,
			)
		);
		return array_map( 'intval', $q->posts );
	}

	/**
	 * Describes one product, or returns null when it should not be shown.
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>|null
	 */
	public function summary( int $product_id ): ?array {
		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return null;
		}
		if ( method_exists( $product, 'is_visible' ) && ! $product->is_visible() ) {
			return null;
		}

		$price      = (string) $product->get_price();
		$price_text = '' !== $price && function_exists( 'wc_price' )
			? html_entity_decode( wp_strip_all_tags( wc_price( (float) wc_get_price_to_display( $product ) ) ), ENT_QUOTES, 'UTF-8' )
			: '';
		$regular    = (string) $product->get_regular_price();
		$on_sale    = method_exists( $product, 'is_on_sale' ) && $product->is_on_sale();
		$short      = (string) $product->get_short_description();
		if ( '' === trim( wp_strip_all_tags( $short ) ) ) {
			$short = wp_trim_words( wp_strip_all_tags( strip_shortcodes( (string) $product->get_description() ) ), 40, '...' );
		}
		$image_id = (int) $product->get_image_id();
		$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : '';
		$cats     = function_exists( 'wc_get_product_category_list' ) ? wp_strip_all_tags( (string) wc_get_product_category_list( $product_id, ', ' ) ) : '';

		return array(
			'product_id'  => $product_id,
			'name'        => html_entity_decode( (string) $product->get_name(), ENT_QUOTES, 'UTF-8' ),
			'url'         => (string) $product->get_permalink(),
			'price'       => $price_text,
			'on_sale'     => $on_sale && '' !== $regular,
			'in_stock'    => (bool) $product->is_in_stock(),
			'categories'  => $cats,
			'description' => html_entity_decode( wp_strip_all_tags( $short ), ENT_QUOTES, 'UTF-8' ),
			'image'       => $image ? (string) $image : '',
		);
	}
}
