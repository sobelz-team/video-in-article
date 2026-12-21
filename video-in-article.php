<?php
/**
 * Plugin Name: Video in Article
 * Description: Add responsive videos to posts and WooCommerce product descriptions with shortcodes.
 * Version: 1.1.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Text Domain: video-in-article
 * Domain Path: /languages
 */

namespace VideoInArticle;

defined( 'ABSPATH' ) || exit;

const VERSION    = '1.1.0';
const META_KEY   = '_via_videos';
const POST_TYPES = array( 'post', 'product' );

require_once __DIR__ . '/includes/videos.php';

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'video-in-article', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

		foreach ( POST_TYPES as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				continue;
			}

			register_post_meta(
				$post_type,
				META_KEY,
				array(
					'type'              => 'array',
					'single'            => true,
					'revisions_enabled' => post_type_supports( $post_type, 'revisions' ),
				)
			);
		}

		add_shortcode( 'via_video', __NAMESPACE__ . '\\render_video' );
	}
);

if ( is_admin() ) {
	require_once __DIR__ . '/includes/editor.php';
	register_editor_hooks();
}
