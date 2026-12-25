<?php
/**
 * Full-screen chat page.
 *
 * Used by Page Attributes > Template > "AI chat (full page)", and by the
 * chosen chat page while Settings > Full-screen chat page is on.
 *
 * It skips the theme's header and footer but keeps wp_head() and wp_footer(), so the
 * site's styles, SEO tags, analytics and cache plugins still run. The chat fills the
 * screen; only the answers scroll.
 *
 * @package Codevynewp_AI_Chat_Assistant
 */

defined( 'ABSPATH' ) || exit;

$codevynewp_ai_chat = ( new Codevynewp\AIChat\Frontend() )->render( true );
?><!DOCTYPE html>
<html <?php language_attributes(); ?> class="codevynewp-ai-app-html">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="codevynewp-ai-app">
	<h1 class="codevynewp-ai-sr-only"><?php echo esc_html( get_the_title( get_queried_object_id() ) ); ?></h1>
	<?php echo $codevynewp_ai_chat; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
