<?php
/**
 * Searches and reads the site's published content (posts, pages and other public types) for the assistant.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Site content search and reading tools.
 */
final class Content {

	/**
	 * Tool definitions for the Messages API.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function tool_definitions(): array {
		return array(
			array(
				'name'         => 'search_site',
				'description'  => 'Searches the published pages and posts on this website (services, FAQs, policies, blog posts and so on). Use 1 to 4 short keywords, e.g. "opening hours", "refund policy", "wedding photography". Returns up to 5 results with post_id, title, url, type, date and excerpt. Only link to URLs returned by this tool or read_page.',
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'query'       => array(
							'type'        => 'string',
							'description' => 'Search keywords, in the language the website is written in.',
						),
						'max_results' => array(
							'type'        => 'integer',
							'description' => 'How many results to return, 1 to 5. Default 5.',
							'minimum'     => 1,
							'maximum'     => 5,
						),
					),
					'required'             => array( 'query' ),
					'additionalProperties' => false,
				),
			),
			array(
				'name'         => 'read_page',
				'description'  => 'Reads the text of one page or post on this website (up to about 1,500 words) by its post_id from search_site, so you can answer from it accurately.',
				'input_schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => array(
							'type'        => 'integer',
							'description' => 'The post_id returned by search_site.',
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
			),
		);
	}

	/**
	 * Searches published posts. Retries with single keywords when the full phrase finds little.
	 *
	 * @param string $query Search keywords.
	 * @param int    $limit Maximum results.
	 * @return array<int, array<string, mixed>>
	 */
	public function search( string $query, int $limit = 5 ): array {
		$query = trim( wp_strip_all_tags( $query ) );
		$limit = max( 1, min( 5, $limit ) );
		if ( '' === $query ) {
			return array();
		}
		$query = mb_substr( $query, 0, 100 );

		$ids = $this->query_ids( $query, $limit );
		if ( count( $ids ) < $limit ) {
			$words = array_filter(
				preg_split( '/\s+/', $query ),
				static fn( $w ) => mb_strlen( $w ) >= 4
			);
			usort( $words, static fn( $a, $b ) => mb_strlen( $b ) <=> mb_strlen( $a ) );
			foreach ( array_slice( $words, 0, 3 ) as $word ) {
				foreach ( $this->query_ids( $word, $limit ) as $id ) {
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
			$results[] = $this->summary( (int) $id );
		}
		return $results;
	}

	/**
	 * Runs one WP search and returns post IDs.
	 *
	 * @param string $search Search string.
	 * @param int    $limit  Maximum results.
	 * @return array<int, int>
	 */
	private function query_ids( string $search, int $limit ): array {
		$types = Settings::search_post_types();
		if ( ! $types ) {
			return array();
		}
		$q = new \WP_Query(
			array(
				's'                   => $search,
				'post_type'           => $types,
				'post_status'         => 'publish',
				'has_password'        => false,
				'posts_per_page'      => $limit,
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
	 * Short summary of one post, used for tool results and link cards.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 */
	public function summary( int $post_id ): array {
		$post    = get_post( $post_id );
		$excerpt = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ), 40, '...' );
		$image   = get_the_post_thumbnail_url( $post_id, 'medium' );
		$type    = get_post_type_object( $post->post_type );

		return array(
			'post_id' => $post_id,
			'title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			'url'     => get_permalink( $post ),
			'type'    => $type ? (string) $type->labels->singular_name : $post->post_type,
			'date'    => 'post' === $post->post_type ? get_the_date( '', $post ) : '',
			'excerpt' => html_entity_decode( wp_strip_all_tags( $excerpt ), ENT_QUOTES, 'UTF-8' ),
			'image'   => $image ? $image : '',
		);
	}

	/**
	 * Reads a page's text.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException When the post is not public searchable content.
	 */
	public function read( int $post_id ): array {
		$post  = get_post( $post_id );
		$types = Settings::search_post_types();
		if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, $types, true ) || '' !== $post->post_password ) {
			throw new \InvalidArgumentException( 'No published page with that post_id.' );
		}
		$html = strip_shortcodes( (string) $post->post_content );
		$html = preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', ' ', $html );
		$html = preg_replace( '#</(p|h[1-6]|li|tr|div)>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+/", ' ', $text );
		$text = trim( preg_replace( "/\n\s*\n+/", "\n\n", $text ) );

		$truncated = mb_strlen( $text ) > 10000;
		if ( $truncated ) {
			$text = mb_substr( $text, 0, 10000 ) . ' [...]';
		}

		$summary              = $this->summary( $post_id );
		$summary['text']      = $text;
		$summary['truncated'] = $truncated;
		unset( $summary['excerpt'] );
		return $summary;
	}
}
