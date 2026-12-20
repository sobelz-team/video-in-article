<?php
namespace VideoInArticle;

defined( 'ABSPATH' ) || exit;

add_action( 'add_meta_boxes_post', __NAMESPACE__ . '\\add_video_panel' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\editor_assets' );
add_action( 'save_post_post', __NAMESPACE__ . '\\save_videos' );

function add_video_panel() {
	add_meta_box(
		'via-videos',
		__( 'Article videos', 'video-in-article' ),
		__NAMESPACE__ . '\\render_panel',
		'post',
		'normal',
		'high'
	);
}

function editor_assets( $page ) {
	if ( ! in_array( $page, array( 'post.php', 'post-new.php' ), true ) || 'post' !== get_current_screen()->post_type ) {
		return;
	}

	$base = plugins_url( 'assets/', dirname( __DIR__ ) . '/video-in-article.php' );
	wp_enqueue_media( array( 'post' => get_post() ) );
	wp_enqueue_style( 'via-editor', $base . 'admin.css', array( 'dashicons' ), VERSION );
	wp_enqueue_script( 'via-editor', $base . 'admin.js', array( 'media-editor' ), VERSION, true );
	wp_localize_script(
		'via-editor',
		'viaEditor',
		array(
			'choose'     => __( 'Choose videos', 'video-in-article' ),
			'add'        => __( 'Add to article videos', 'video-in-article' ),
			'replace'    => __( 'Replace video', 'video-in-article' ),
			'confirm'    => __( 'Remove this video from the article? Its shortcode will stop working. The file will stay in the Media Library.', 'video-in-article' ),
			'copied'     => __( 'Shortcode copied.', 'video-in-article' ),
			'copyManual' => __( 'Select and copy the shortcode manually.', 'video-in-article' ),
			'inserted'   => __( 'Shortcode inserted.', 'video-in-article' ),
			'cannotAdd'  => __( 'Cannot insert here. Copy the shortcode and paste it into the article.', 'video-in-article' ),
			'noPreview'  => __( 'The browser could not play this file. Check the URL and video format.', 'video-in-article' ),
			'missing'    => __( 'Video unavailable. Replace the file to keep this shortcode.', 'video-in-article' ),
		)
	);
}

function render_panel( $post ) {
	$items = array();
	foreach ( videos_for_post( $post->ID ) as $key => $settings ) {
		if ( ! valid_key( $key ) || ! is_array( $settings ) ) {
			continue;
		}

		$video         = normalize_video( $settings );
		$file          = video_attachment( $video['attachment'] );
		$meta          = $file ? wp_get_attachment_metadata( $file->ID ) : array();
		$items[ $key ] = array(
			'video' => $video,
			'media' => array(
				'url'      => $file ? esc_url_raw( wp_get_attachment_url( $file->ID ), array( 'https', 'http' ) ) : '',
				'filename' => $file ? wp_basename( get_attached_file( $file->ID ) ) : '',
				'width'    => (int) ( $meta['width'] ?? 0 ),
				'height'   => (int) ( $meta['height'] ?? 0 ),
			),
		);
	}

	require __DIR__ . '/panel.php';
}

function save_videos( $post_id ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ||
		! isset( $_POST['via_nonce'], $_POST['via_videos'] ) ||
		! is_string( $_POST['via_nonce'] ) || ! is_string( $_POST['via_videos'] ) ||
		! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['via_nonce'] ) ), 'via_save_' . $post_id ) ||
		! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// A single JSON field avoids PHP's form field limit on longer articles.
	$input = json_decode( wp_unslash( $_POST['via_videos'] ), true );
	if ( ! is_array( $input ) ) {
		return;
	}

	$previous = videos_for_post( $post_id );
	$videos   = array();
	foreach ( $input as $key => $settings ) {
		if ( ! valid_key( $key ) || ! is_array( $settings ) ) {
			return; // A malformed submission must not clear existing entries.
		}

		$video = normalize_video( $settings );
		$id    = $video['attachment'];
		// A failed replacement should leave the last saved shortcode intact.
		if ( $id !== ( $previous[ $key ]['attachment'] ?? null ) &&
			( ! video_attachment( $id ) || ! current_user_can( 'read_post', $id ) ) ) {
			if ( isset( $previous[ $key ] ) ) {
				$videos[ $key ] = $previous[ $key ];
			}
			continue;
		}
		$videos[ $key ] = $video;
	}

	if ( $videos ) {
		update_post_meta( $post_id, META_KEY, $videos );
	} else {
		delete_post_meta( $post_id, META_KEY );
	}
}
