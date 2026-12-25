<?php
/**
 * The "AI Chat" block.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

namespace Codevynewp\AIChat;

defined( 'ABSPATH' ) || exit;

/**
 * Registers a server-rendered block that shows the chat, like the shortcode.
 */
final class Block {

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
		add_filter( 'render_block', array( $this, 'render_old_block' ), 10, 2 );
	}

	/**
	 * Registers the block from blocks/chat/block.json.
	 */
	public function register_block(): void {
		register_block_type(
			CODEVYNEWP_AI_DIR . 'blocks/chat',
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
		wp_set_script_translations( 'codevynewp-ai-chat-editor-script', 'codevyne-ai-chat-assistant' );
	}

	/**
	 * Shows blocks saved by early test builds, which used the block name pmwp-ai/chat.
	 *
	 * @param string               $content Block HTML.
	 * @param array<string, mixed> $block   Parsed block.
	 */
	public function render_old_block( string $content, array $block ): string {
		if ( Migration::OLD_BLOCK !== ( $block['blockName'] ?? '' ) ) {
			return $content;
		}
		return $this->render( (array) ( $block['attrs'] ?? array() ) );
	}

	/**
	 * Renders the block on the front end.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function render( array $attributes ): string {
		$height = (string) ( $attributes['height'] ?? '640px' );
		$height = preg_match( '/^\d{2,4}(px|vh|rem)$/', $height ) ? $height : '640px';
		$theme  = (string) ( $attributes['theme'] ?? '' );
		return '<div ' . get_block_wrapper_attributes() . '>' . ( new Frontend() )->render( false, $height, $theme ) . '</div>';
	}
}
