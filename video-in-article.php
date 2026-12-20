<?php
/**
 * Plugin Name: Video in Article
 * Description: Manage responsive videos below the post editor and place them in your article with shortcodes.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Text Domain: video-in-article
 * Domain Path: /languages
 */

namespace VideoInArticle;

defined( 'ABSPATH' ) || exit;

const VERSION  = '1.0.0';
const META_KEY = '_via_videos';

require_once __DIR__ . '/includes/videos.php';

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'video-in-article', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

		register_post_meta(
			'post',
			META_KEY,
			array(
				'type'              => 'array',
				'single'            => true,
				'revisions_enabled' => true,
			)
		);

		add_shortcode( 'via_video', __NAMESPACE__ . '\\render_video' );
	}
);

if ( is_admin() ) {
	require_once __DIR__ . '/includes/editor.php';
}
